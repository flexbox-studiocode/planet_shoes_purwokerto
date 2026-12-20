<?php

namespace App\Http\Controllers\Admin\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Shared admin CRUD actions that are triggered from the generic resource
 * index (preview, restore, force destroy). Each consumer supplies the
 * resource specific behaviour by overriding the hook methods.
 */
trait ManagesResourceActions
{
    /**
     * Restore an archived record back to active. The sort slot is re-claimed
     * by the model boot hook (HasSortSlots) and the DB unique index catches
     * concurrent restores.
     */
    public function restore($id): RedirectResponse
    {
        $record = ($this->model())::query()->findOrFail($id);

        if (! array_key_exists('is_active', $record->getAttributes()) || $record->is_active) {
            return back()->with('error', 'Data tidak berada dalam arsip.');
        }

        $record->is_active = true;
        $record->save();

        return redirect()->route($this->routeName().'.index')->with('success', 'Data berhasil dipulihkan.');
    }

    /**
     * Permanently delete a record that has no children/references. Modules
     * override canForceDestroy() to add relation checks.
     */
    public function forceDestroy($id): RedirectResponse
    {
        $record = ($this->model())::query()->findOrFail($id);

        if (! $this->canForceDestroy($record)) {
            return redirect()->route($this->routeName().'.index')->with('error', $this->forceDestroyBlockedMessage());
        }

        $this->beforeForceDestroy($record);
        $record->delete();
        $this->afterForceDestroy($record);

        return redirect()->route($this->routeName().'.index')->with('success', $this->title().' berhasil dihapus permanen.');
    }

    protected function canForceDestroy(Model $record): bool
    {
        return true;
    }

    protected function forceDestroyBlockedMessage(): string
    {
        return 'Data tidak dapat dihapus permanen.';
    }

    protected function beforeForceDestroy(Model $record): void
    {
    }

    protected function afterForceDestroy(Model $record): void
    {
    }

    /**
     * Storefront URL for the preview action. Null hides the button.
     */
    public function previewUrl($record): ?string
    {
        return null;
    }

    /**
     * Preview opens the public storefront route in a new tab. Draft and
     * archived items are only reachable through this admin authenticated
     * preview so the public listing stays clean.
     */
    public function preview($id): RedirectResponse
    {
        $record = ($this->model())::query()->findOrFail($id);
        $url = $this->previewUrl($record);

        if ($url === null) {
            return back()->with('error', 'Pratinjau belum tersedia untuk data ini.');
        }

        return redirect()->away($url);
    }
}
