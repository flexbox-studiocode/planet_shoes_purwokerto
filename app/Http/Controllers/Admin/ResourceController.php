<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Branch\BranchScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

abstract class ResourceController extends Controller
{
    abstract protected function model(): string;

    abstract protected function title(): string;

    abstract protected function routeName(): string;

    abstract protected function rules(Request $request, ?Model $record = null): array;

    abstract protected function columns(): array;

    /**
     * Whether records of this resource are owned by a single branch.
     * Brands and categories are global (false); promos, events, banners and
     * complaints are branch-owned (true).
     */
    protected function branchOwned(): bool
    {
        return false;
    }

    protected function branchScope(): BranchScope
    {
        return app(BranchScope::class);
    }

    /**
     * The branch id limiting this admin's view: the user's pinned branch, or
     * the branch picked in the CMS switcher, or null (all branches / global).
     */
    protected function activeBranchId(): ?int
    {
        return $this->branchScope()->activeBranchId(request(), request()->user());
    }

    protected function fields(): array
    {
        return [];
    }

    protected function indexQuery(): Builder
    {
        $query = ($this->model())::query();

        if ($this->branchOwned()) {
            $branchId = $this->activeBranchId();
            if ($branchId !== null) {
                $query->where('branch_id', $branchId);
            }
        }

        return $query;
    }

    /**
     * Abort 403 unless the current admin may touch this branch-owned record.
     */
    protected function authorizeRecord(Model $record): void
    {
        if (! $this->branchOwned()) {
            return;
        }

        $this->branchScope()->authorize(request()->user(), $record->branch_id ?? null);
    }

    public function index(): View
    {
        $query = $this->indexQuery();
        if (request()->filled('q')) {
            $term = '%'.request()->string('q')->trim().'%';
            $query->where(function ($query) use ($term) {
                $query->where('name', 'like', $term);
                if ($this->routeName() === 'admin.promotions') {
                    $query->orWhere('code', 'like', $term);
                }
            });
        }
        if (in_array(request('active'), ['0', '1'], true)) {
            $query->where('is_active', (bool) request('active'));
        }
        $records = $query->orderByDesc('id')->paginate(20)->withQueryString();

        return view('admin.resource.index', [
            'title' => $this->title(), 'records' => $records, 'columns' => $this->columns(), 'routeName' => $this->routeName(), 'fields' => $this->fields(),
        ]);
    }

    public function create(): View
    {
        $model = $this->model();
        $record = new $model;

        return view('admin.resource.form', [
            'title' => $this->title(),
            'record' => $record,
            'fields' => $this->fields(),
            'routeName' => $this->routeName(),
            'sortSlots' => method_exists($model, 'sortSlotOverview') ? $model::sortSlotOverview() : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        if ($this->branchOwned()) {
            // Branch-pinned admins can never forge branch_id via request body.
            if (! $request->user()?->isSuperAdmin() || ! array_key_exists('branch_id', $data)) {
                $data['branch_id'] = $this->activeBranchId();
            }
        }

        try {
            ($this->model())::query()->create($data);
        } catch (QueryException $exception) {
            return back()->withInput()->withErrors(['sort_order' => 'Slot urutan baru saja dipakai admin lain. Pilih slot lain.']);
        }

        return redirect()->route($this->routeName().'.index')->with('success', $this->title().' berhasil ditambahkan.');
    }

    public function edit($id): View
    {
        $record = ($this->model())::query()->findOrFail($id);
        $this->authorizeRecord($record);

        $model = $this->model();

        return view('admin.resource.form', [
            'title' => $this->title(),
            'record' => $record,
            'fields' => $this->fields(),
            'routeName' => $this->routeName(),
            'sortSlots' => method_exists($model, 'sortSlotOverview') ? $model::sortSlotOverview($record->id) : [],
        ]);
    }

    public function update(Request $request, $id): RedirectResponse
    {
        $record = ($this->model())::query()->findOrFail($id);
        $this->authorizeRecord($record);
        $data = $this->validated($request, $record);
        if ($this->branchOwned() && ! $request->user()?->isSuperAdmin()) {
            unset($data['branch_id']);
        }
        try {
            $record->update($data);
        } catch (QueryException $exception) {
            return back()->withInput()->withErrors(['sort_order' => 'Slot urutan baru saja dipakai admin lain. Pilih slot lain.']);
        }

        return redirect()->route($this->routeName().'.index')->with('success', $this->title().' berhasil diperbarui.');
    }

    public function destroy($id): RedirectResponse
    {
        $record = ($this->model())::query()->findOrFail($id);
        $this->authorizeRecord($record);
        $record->update(['is_active' => false]);

        return redirect()->route($this->routeName().'.index')->with('success', $this->title().' berhasil dinonaktifkan (arsip).');
    }

    protected function validated(Request $request, ?Model $record = null): array
    {
        $rules = $this->rules($request, $record);
        if (isset($rules['slug']) && $request->filled('name') && ! $request->filled('slug')) {
            $request->merge(['slug' => Str::slug($request->string('name'))]);
        }

        $data = $request->validate($rules);
        if (array_key_exists('sort_order', $data)) {
            $model = $this->model();
            $data['sort_order'] = method_exists($model, 'resolveSortOrder')
                ? $model::resolveSortOrder($data['sort_order'], $record?->id)
                : (int) ($data['sort_order'] ?? 0);
        }
        foreach (['minimum_purchase'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] === null) {
                $data[$field] = 0;
            }
        }

        return $data;
    }
}
