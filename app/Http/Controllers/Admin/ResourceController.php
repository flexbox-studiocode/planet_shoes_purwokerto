<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\View\View;

abstract class ResourceController extends Controller
{
    abstract protected function model(): string;

    abstract protected function title(): string;

    abstract protected function routeName(): string;

    abstract protected function rules(Request $request, ?Model $record = null): array;

    abstract protected function columns(): array;

    protected function fields(): array
    {
        return [];
    }

    protected function indexQuery(): Builder
    {
        return ($this->model())::query();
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
        $data = $this->validated($request, $record);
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
        $record->update(['is_active' => false]);

        return redirect()->route($this->routeName().'.index')->with('success', $this->title().' berhasil dinonaktifkan (arsip).');
    }

    private function validated(Request $request, ?Model $record = null): array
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
