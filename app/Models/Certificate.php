<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class Certificate extends Model
{
    protected $fillable = [
        'slug',
        'name',
        'issuer',
        'year',
        'type',
        'description',
        'image_path',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Return published certificates from the database when available,
     * falling back to canonical store records in resources/data/certificates.json
     * so fresh environments and previews render valid items without fake data.
     *
     * @return Collection<int, self>
     */
    public static function publishedRecords(): Collection
    {
        try {
            if (Schema::hasTable('certificates')) {
                $records = self::query()->active()->get();
                if ($records->isNotEmpty()) {
                    return $records;
                }
            }
        } catch (\Throwable) {
            // Fall through to canonical static JSON definitions when DB is unavailable.
        }

        $path = resource_path('data/certificates.json');
        if (! is_file($path)) {
            return collect();
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded)) {
            return collect();
        }

        return collect($decoded)
            ->filter(fn ($row) => is_array($row) && ($row['is_active'] ?? true))
            ->sortBy('sort_order')
            ->values()
            ->map(function (array $row): self {
                $certificate = new self;
                $certificate->forceFill([
                    'slug' => (string) ($row['slug'] ?? ''),
                    'name' => (string) ($row['name'] ?? ''),
                    'issuer' => (string) ($row['issuer'] ?? ''),
                    'year' => (string) ($row['year'] ?? ''),
                    'type' => (string) ($row['type'] ?? 'Sertifikat'),
                    'description' => (string) ($row['description'] ?? ''),
                    'image_path' => $row['image_path'] ?? null,
                    'sort_order' => (int) ($row['sort_order'] ?? 0),
                    'is_active' => (bool) ($row['is_active'] ?? true),
                ]);

                return $certificate;
            });
    }

    public static function findPublishedBySlug(string $slug): ?self
    {
        try {
            if (Schema::hasTable('certificates')) {
                $record = self::query()->where('slug', $slug)->first();
                if ($record !== null) {
                    return $record->is_active ? $record : null;
                }
            }
        } catch (\Throwable) {
            // Fall through to canonical JSON records when DB is unavailable.
        }

        return self::publishedRecords()->firstWhere('slug', $slug);
    }

    public function imageUrl(): ?string
    {
        $path = trim((string) ($this->image_path ?? ''));
        if ($path === '') {
            return null;
        }
        if (str_starts_with($path, 'https://') || str_starts_with($path, 'http://') || str_starts_with($path, '/')) {
            return $path;
        }

        return '/storage/'.ltrim($path, '/');
    }
}
