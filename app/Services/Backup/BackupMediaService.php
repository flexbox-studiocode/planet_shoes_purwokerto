<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Hardened media collector and restorer for Planet Shoes backups.
 *
 * Guarantees:
 * - Only allowlisted Laravel storage disks ('public', 'local').
 * - Strict path traversal rejection (no '..', null bytes, backslashes, leading '/').
 * - realpath() jail check + symlink rejection so files outside storage are never read or written.
 * - MIME & extension allowlists verified from actual file content (finfo).
 * - Per-file size limit & SHA-256 checksum recorded for every archived file.
 * - Private files always stay under 'private/' inside the ZIP and restore exclusively to disk 'local'.
 */
class BackupMediaService
{
    public const ALLOWED_DISKS = ['public', 'local'];

    /** @var array<string, array{size: int, modified: int, metadata: array<string, mixed>}> */
    private array $exportInspectionCache = [];

    private ?\Closure $progressCallback = null;

    private int $checksumDurationMs = 0;

    private int $checksumBytes = 0;

    public function setProgressCallback(?\Closure $callback): void
    {
        $this->progressCallback = $callback;
    }

    public function resetExportInspectionCache(): void
    {
        $this->exportInspectionCache = [];
        $this->progressCallback = null;
        $this->checksumDurationMs = 0;
        $this->checksumBytes = 0;
    }

    public function checksumMetrics(): array
    {
        return [
            'duration_ms' => $this->checksumDurationMs,
            'bytes' => $this->checksumBytes,
        ];
    }

    /**
     * Validate a relative storage path and return its canonical absolute path
     * if it safely resides within the disk root without traversing symlinks.
     *
     * @return array{real_path: string, relative_path: string, disk: string, size: int, mime: string, sha256: ?string}|null
     */
    public function inspectStorageFile(string $disk, ?string $rawPath, bool $withChecksum = true, bool $verifyMime = true): ?array
    {
        if (! in_array($disk, self::ALLOWED_DISKS, true)) {
            return null;
        }

        $relativePath = $this->normalizeRelativePath($rawPath);
        if ($relativePath === null) {
            return null;
        }

        $storage = Storage::disk($disk);
        $rootPath = realpath($storage->path(''));
        if ($rootPath === false || ! is_dir($rootPath)) {
            return null;
        }

        $candidatePath = $rootPath.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativePath);

        // Reject symlinks explicitly before resolving realpath.
        if (is_link($candidatePath)) {
            return null;
        }

        $realPath = realpath($candidatePath);
        if ($realPath === false || ! is_file($realPath)) {
            return null;
        }

        if (! str_starts_with($realPath, $rootPath.DIRECTORY_SEPARATOR)) {
            return null;
        }

        // Verify no parent directory segment inside disk root is a symlink escaping root.
        $current = dirname($candidatePath);
        while ($current !== $rootPath && str_starts_with($current, $rootPath)) {
            if (is_link($current)) {
                return null;
            }
            $parent = dirname($current);
            if ($parent === $current) {
                break;
            }
            $current = $parent;
        }

        $size = filesize($realPath);
        $maxBytes = (int) config('backup.max_single_file_bytes', 25 * 1024 * 1024);
        if ($size === false || $size <= 0 || $size > $maxBytes) {
            return null;
        }

        $extension = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));
        $allowedExtensions = config('backup.allowed_media_extensions', []);
        if ($extension === '' || ! in_array($extension, $allowedExtensions, true)) {
            return null;
        }

        $mime = 'application/octet-stream';
        if ($verifyMime || $withChecksum) {
            $mime = $this->detectMime($realPath);
            $allowedMimes = config('backup.allowed_media_mimes', []);
            if (! in_array($mime, $allowedMimes, true)) {
                return null;
            }
        }

        $sha256 = null;
        if ($withChecksum) {
            $checksumStarted = microtime(true);
            $sha256 = hash_file('sha256', $realPath);
            $this->checksumDurationMs += (int) round((microtime(true) - $checksumStarted) * 1000);
            if ($sha256 === false) {
                return null;
            }
            $this->checksumBytes += (int) $size;
        }

        return [
            'real_path' => $realPath,
            'relative_path' => $relativePath,
            'disk' => $disk,
            'size' => (int) $size,
            'mime' => $mime,
            'sha256' => $sha256,
        ];
    }

    /**
     * Normalize and validate a relative storage path. Returns null on any unsafe pattern.
     */
    public function normalizeRelativePath(?string $rawPath): ?string
    {
        if ($rawPath === null) {
            return null;
        }

        $path = trim($rawPath);
        if ($path === '' || str_contains($path, "\0")) {
            return null;
        }

        // Reject absolute URLs, scheme wrappers, backslashes, and Windows drive paths.
        if (preg_match('#^(https?://|phar://|file://|ftp://|data:|/[a-zA-Z]|\\\\|[a-zA-Z]:)#', $path)) {
            return null;
        }

        $path = str_replace('\\', '/', $path);
        $path = ltrim($path, '/');

        if ($path === '' || str_contains($path, '..') || str_contains($path, '//')) {
            return null;
        }

        $segments = explode('/', $path);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
            if (preg_match('/[\x00-\x1f\x7f]/', $segment)) {
                return null;
            }
        }

        return implode('/', $segments);
    }

    /**
     * Build the safe relative entry path inside the backup ZIP archive.
     */
    public function archiveEntryPath(string $moduleFolder, string $visibility, string $disk, string $relativePath): string
    {
        $safeFolder = preg_replace('/[^a-z0-9_-]/', '', strtolower($moduleFolder)) ?: 'general';
        $safeVisibility = $visibility === 'private' ? 'private' : 'public';
        $safeDisk = $disk === 'local' ? 'local' : 'public';

        return "backup/media/{$safeVisibility}/{$safeDisk}/{$safeFolder}/{$relativePath}";
    }

    /**
     * Add a validated storage file to the open ZIP archive.
     *
     * @return array<string, mixed>|null Metadata record for manifest, or null if skipped/missing
     */
    public function addToArchive(
        ZipArchive $zip,
        string $module,
        string $moduleFolder,
        string $disk,
        ?string $rawPath,
        string $visibility = 'public',
        array &$seenEntries = [],
    ): ?array {
        // Force private visibility for disk 'local'.
        $effectiveVisibility = ($disk === 'local' || $visibility === 'private') ? 'private' : 'public';
        $effectiveDisk = $effectiveVisibility === 'private' ? 'local' : $disk;

        $relativePath = $this->normalizeRelativePath($rawPath);
        if ($relativePath === null || ! in_array($effectiveDisk, self::ALLOWED_DISKS, true)) {
            return null;
        }

        $cacheKey = $effectiveDisk.':'.$relativePath;
        $storage = Storage::disk($effectiveDisk);
        $candidate = $storage->path($relativePath);
        if (is_link($candidate)) {
            return null;
        }
        $stat = @stat($candidate);
        $modified = is_array($stat) ? (int) $stat['mtime'] : 0;
        $size = is_array($stat) ? (int) $stat['size'] : 0;
        $cached = $this->exportInspectionCache[$cacheKey] ?? null;
        $cachedPathStillSafe = $cached
            && $this->isSafeCachedPath($storage->path(''), $candidate, $cached['metadata']['real_path']);
        $inspected = $cachedPathStillSafe && $cached['modified'] === $modified && $cached['size'] === $size
            ? $cached['metadata']
            : $this->inspectStorageFile($effectiveDisk, $relativePath);
        if ($inspected === null) {
            return null;
        }

        $this->exportInspectionCache[$cacheKey] = [
            'size' => $size,
            'modified' => $modified,
            'metadata' => $inspected,
        ];
        $zipPath = $this->archiveEntryPath($moduleFolder, $effectiveVisibility, $effectiveDisk, $inspected['relative_path']);

        if (! isset($seenEntries[$zipPath])) {
            if (! $zip->addFile($inspected['real_path'], $zipPath)) {
                return null;
            }
            $zip->setCompressionName($zipPath, ZipArchive::CM_STORE);
            $seenEntries[$zipPath] = true;
            ($this->progressCallback)?->__invoke((int) $inspected['size']);
        }

        return [
            'module' => $module,
            'disk' => $effectiveDisk,
            'visibility' => $effectiveVisibility,
            'relative_path' => $inspected['relative_path'],
            'zip_path' => $zipPath,
            'mime' => $inspected['mime'],
            'size' => $inspected['size'],
            'sha256' => $inspected['sha256'],
        ];
    }

    /**
     * Safely restore a single media file from a validated ZIP archive into Laravel storage.
     *
     * @param  array<string, mixed>  $entry
     */
    public function restoreFromArchive(ZipArchive $zip, array $entry, bool $overwrite = false): bool
    {
        $disk = (string) ($entry['disk'] ?? '');
        $visibility = (string) ($entry['visibility'] ?? 'public');
        $zipPath = (string) ($entry['zip_path'] ?? '');
        $expectedSha = (string) ($entry['sha256'] ?? '');
        $relativePath = $this->normalizeRelativePath($entry['relative_path'] ?? null);

        if ($relativePath === null || ! in_array($disk, self::ALLOWED_DISKS, true)) {
            throw new RuntimeException('Path media di dalam arsip tidak valid.');
        }

        // Security invariant: private media can NEVER be restored to public disk.
        $targetDisk = ($visibility === 'private' || $disk === 'local') ? 'local' : 'public';
        if ($targetDisk === 'public' && str_starts_with($zipPath, 'backup/media/private/')) {
            $targetDisk = 'local';
        }

        if (! str_starts_with($zipPath, 'backup/media/') || str_contains($zipPath, '..') || str_contains($zipPath, '\\')) {
            throw new RuntimeException('Lokasi entry media di dalam arsip tidak diizinkan.');
        }

        $extension = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));
        if (! in_array($extension, config('backup.allowed_media_extensions', []), true)) {
            throw new RuntimeException('Ekstensi file media tidak diizinkan: '.$extension);
        }

        $storage = Storage::disk($targetDisk);
        if (! $overwrite && $storage->exists($relativePath)) {
            return false;
        }

        $contents = $zip->getFromName($zipPath);
        if ($contents === false) {
            return false;
        }

        $maxBytes = (int) config('backup.max_single_file_bytes', 25 * 1024 * 1024);
        if (strlen($contents) > $maxBytes) {
            throw new RuntimeException('Ukuran file media melebihi batas yang diizinkan.');
        }

        if ($expectedSha !== '' && ! hash_equals(strtolower($expectedSha), hash('sha256', $contents))) {
            throw new RuntimeException('Checksum file media tidak cocok: '.$relativePath);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->buffer($contents);
        if (! in_array($detectedMime, config('backup.allowed_media_mimes', []), true)) {
            throw new RuntimeException('Tipe MIME file media tidak diizinkan: '.$detectedMime);
        }

        // Reject symlink target paths before writing.
        $rootPath = realpath($storage->path(''));
        if ($rootPath !== false) {
            $targetFullPath = $rootPath.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
            if (is_link($targetFullPath)) {
                throw new RuntimeException('Target penyimpanan merupakan symlink dan ditolak.');
            }
        }

        $storage->put($relativePath, $contents);

        return true;
    }

    public function detectMime(string $realPath): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($realPath);

        return is_string($mime) ? $mime : 'application/octet-stream';
    }

    private function isSafeCachedPath(string $diskRoot, string $candidate, string $expectedRealPath): bool
    {
        $root = realpath($diskRoot);
        $real = realpath($candidate);
        if ($root === false || $real === false || is_link($candidate) || $real !== $expectedRealPath
            || ! str_starts_with($real, $root.DIRECTORY_SEPARATOR)) {
            return false;
        }

        $parent = dirname($candidate);
        while ($parent !== $root && str_starts_with($parent, $root.DIRECTORY_SEPARATOR)) {
            if (is_link($parent)) {
                return false;
            }
            $parent = dirname($parent);
        }

        return true;
    }
}
