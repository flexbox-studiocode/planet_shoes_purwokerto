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
            $model->sort_slot = $model->isSlotActive() ? (int) $model->sort_order : null;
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
