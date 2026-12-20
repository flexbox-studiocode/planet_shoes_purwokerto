<?php

namespace App\Models\Concerns;

use App\Enums\ProductStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * Unique sort slots per module.
 *
 * Active items mirror their sort_order into sort_slot (unique, nullable).
 * Archived items set sort_slot to NULL, freeing the slot for reuse. Multiple
 * NULLs are allowed by the unique index in MySQL and SQLite, and the database
 * constraint protects against concurrent saves.
 */
trait HasSortSlots
{
    protected static function bootHasSortSlots(): void
    {
        static::saving(function ($model) {
            if (! $model->isSlotActive()) {
                $model->sort_slot = null;

                return;
            }

            $slot = (int) ($model->sort_order ?? 0);

            // Auto-resolve duplicates created outside the admin form (seeders,
            // tests, imports) by moving to the next free slot instead of
            // violating the unique index.
            $duplicate = static::slotActiveQuery()
                ->where('sort_slot', $slot)
                ->when($model->exists, fn (Builder $query) => $query->where('id', '!=', $model->getKey()))
                ->exists();

            if ($duplicate) {
                $slot = static::nextSortSlot($model->exists ? (int) $model->getKey() : null);
                $model->sort_order = $slot;
            }

            $model->sort_slot = $slot;
        });
    }

    public function isSlotActive(): bool
    {
        if (array_key_exists('is_active', $this->getAttributes())) {
            return (bool) $this->is_active;
        }

        return $this->status === ProductStatus::Active;
    }

    public static function slotActiveQuery(): Builder
    {
        $query = static::query();

        if (Schema::hasColumn((new static)->getTable(), 'is_active')) {
            return $query->where('is_active', true);
        }

        return $query->where('status', ProductStatus::Active->value);
    }

    public function sortSlotLabel(): string
    {
        return (string) ($this->name ?? $this->title ?? $this->title_id ?? $this->id);
    }

    /**
     * @return array<int, string> slot number => label of the item using it
     */
    public function isSortOrderUnique($sortOrder, $excludeId = null): bool
    {
        return ! static::slotActiveQuery()
            ->where('sort_order', $sortOrder)
            ->when($excludeId, fn (Builder $query) => $query->where('id', '!=', $excludeId))
            ->exists();
    }

    public static function usedSortSlots(?int $excludeId = null): array
    {
        return static::slotActiveQuery()
            ->when($excludeId, fn (Builder $query) => $query->where('id', '!=', $excludeId))
            ->orderBy('sort_order')
            ->get()
            ->mapWithKeys(fn ($item) => [(int) $item->sort_order => $item->sortSlotLabel()])
            ->all();
    }

    /**
     * @return array<int, int> free slot numbers (1..max+5)
     */
    public static function availableSortSlots(?int $excludeId = null): array
    {
        $used = static::usedSortSlots($excludeId);
        $max = max(array_keys($used) ?: [0]);
        $slots = [];
        for ($slot = 1; $slot <= max($max + 5, 5); $slot++) {
            if (! array_key_exists($slot, $used)) {
                $slots[] = $slot;
            }
        }

        return $slots;
    }

    public static function nextSortSlot(?int $excludeId = null): int
    {
        return static::availableSortSlots($excludeId)[0] ?? 1;
    }

    /**
     * Resolve a blank/duplicate sort_order to a usable value: keep 0 when the
     * schema default slot is still free, otherwise take the next free slot.
     */
    public static function resolveSortOrder(?int $requested, ?int $excludeId = null): int
    {
        $requested = (int) ($requested ?? 0);
        $used = static::usedSortSlots($excludeId);

        return array_key_exists($requested, $used) ? static::nextSortSlot($excludeId) : $requested;
    }

    /**
     * @return array<int, array{slot: int, used: bool, label: ?string}>
     */
    public static function sortSlotOverview(?int $excludeId = null): array
    {
        $used = static::usedSortSlots($excludeId);
        $max = max(array_keys($used) ?: [0]);
        $overview = [];
        for ($slot = 1; $slot <= max($max + 3, 5); $slot++) {
            $overview[] = [
                'slot' => $slot,
                'used' => array_key_exists($slot, $used),
                'label' => $used[$slot] ?? null,
            ];
        }

        return $overview;
    }
}
