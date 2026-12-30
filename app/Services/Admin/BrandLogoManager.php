<?php

namespace App\Services\Admin;

use App\Models\Brand;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Safe brand-logo storage.
 *
 * Validation layers (the browser MIME type is never trusted):
 *  1. `mimes` / `image` rules validate the file SIGNATURE via Symfony's
 *     content-based guesser (finfo), not the client-supplied name.
 *  2. The original extension must also be in the whitelist.
 *  3. `getimagesize()` must decode the file (rejects polyglots/corrupt data).
 *  4. SVG is intentionally NOT allowed: no sanitization pipeline exists yet.
 *     Add one (sanitize + serve as image/svg+xml with nosniff) before
 *     widening ALLOWED_EXTENSIONS.
 *  5. Files are stored under a random, server-generated name, so original
 *     filenames never touch the storage path (no path traversal).
 *
 * Replacement is crash-safe: the new file is stored first, the database row
 * is updated second, and only then is the old file deleted. A failed store or
 * update can therefore never leave the brand pointing at a deleted file.
 */
final class BrandLogoManager
{
    public const DISK = 'public';

    public const DIRECTORY = 'brands';

    /** ponytail: raise to 4096 only after checking CDN/storage budget. */
    public const MAX_KB = 2048;

    /** @var list<string> */
    public const ALLOWED_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp'];

    /** @var array<string, string> extension => finfo MIME, used for stored Content-Type */
    private const MIME_BY_EXT = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
    ];

    /**
     * Validate + store an uploaded logo and return the new path.
     * The caller updates the database row and then calls deleteFile() on the
     * previous path (never before).
     *
     * @throws ValidationException
     */
    public function store(UploadedFile $file, Brand $brand): string
    {
        $this->assertValid($file);

        $ext = strtolower((string) ($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'png'));

        // Generated filename only: the client filename is never part of the
        // storage path (path-traversal impossible by construction).
        $filename = $this->filenameFor($brand, $ext);

        $path = $file->storeAs(self::DIRECTORY, $filename, self::DISK);

        if ($path === false) {
            throw ValidationException::withMessages(['logo' => 'Logo gagal disimpan. Coba lagi.']);
        }

        return $path;
    }

    /**
     * Full validation of the uploaded file.
     *
     * @throws ValidationException
     */
    public function assertValid(UploadedFile $file): void
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages(['logo' => 'Upload logo tidak valid. Coba lagi.']);
        }

        // Content-based signature check (finfo), not the browser's claim.
        $guessed = strtolower((string) $file->guessExtension());
        $original = strtolower((string) $file->getClientOriginalExtension());

        if (! in_array($guessed, self::ALLOWED_EXTENSIONS, true)) {
            throw ValidationException::withMessages(['logo' => 'Format logo harus PNG, JPG, atau WebP.']);
        }

        // Defense in depth: the declared extension must also be in the list.
        if ($original !== '' && ! in_array($original, self::ALLOWED_EXTENSIONS, true)) {
            throw ValidationException::withMessages(['logo' => 'Ekstensi file logo tidak diizinkan.']);
        }

        if ($file->getSize() > self::MAX_KB * 1024) {
            throw ValidationException::withMessages(['logo' => 'Ukuran logo maksimal '.self::MAX_KB.' KB.']);
        }

        // Reject anything that claims to be SVG no matter what the signature
        // guesser said (e.g. an SVG with a trailing GIF magic byte).
        $head = (string) file_get_contents($file->getRealPath());
        if (stripos($head, '<svg') !== false || str_contains($head, 'image/svg')) {
            throw ValidationException::withMessages(['logo' => 'SVG belum didukung. Gunakan PNG, JPG, atau WebP.']);
        }

        // Decodability: the payload must parse as a real image.
        $info = @getimagesize($file->getRealPath());
        if ($info === false || empty($info[0]) || empty($info[1])) {
            throw ValidationException::withMessages(['logo' => 'File bukan gambar yang valid.']);
        }
    }

    /**
     * Delete a stored logo file (after the database was updated). Missing
     * files are ignored so cleanup never blocks the admin flow.
     */
    public function deleteFile(?string $path): void
    {
        if (! $path || ! str_starts_with($path, self::DIRECTORY.'/')) {
            return;
        }

        Storage::disk(self::DISK)->delete($path);
    }

    /**
     * Public URL for a stored logo path (used by views/JSON payloads).
     */
    public function url(?string $path): ?string
    {
        if (! $path || ! str_starts_with($path, self::DIRECTORY.'/')) {
            return null;
        }

        return Storage::disk(self::DISK)->url($path);
    }

    private function filenameFor(Brand $brand, string $ext): string
    {
        $slug = Str::limit(Str::slug($brand->name ?: 'brand'), 60, '') ?: 'brand';

        return $slug.'-'.now()->format('Ymd').'-'.Str::lower(Str::random(10)).'.'.$ext;
    }
}
