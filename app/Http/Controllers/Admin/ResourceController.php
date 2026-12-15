<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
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

    protected function fields(): array
    {
        return [];
    }

    public function index(): View
    {
        $records = ($this->model())::query()->orderByDesc('id')->paginate(20);

        return view('admin.resource.index', [
            'title' => $this->title(), 'records' => $records, 'columns' => $this->columns(), 'routeName' => $this->routeName(),
        ]);
    }

    public function create(): View
    {
        return view('admin.resource.form', ['title' => $this->title(), 'record' => new ($this->model()), 'fields' => $this->fields(), 'routeName' => $this->routeName()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules($request));
        if (isset($data['name']) && empty($data['slug'])) {
            $data['slug'] = Str::slug($data['name']);
        }
        ($this->model())::query()->create($data);

        return redirect()->route($this->routeName().'.index')->with('success', $this->title().' berhasil ditambahkan.');
    }

    public function edit($id): View
    {
        $record = ($this->model())::query()->findOrFail($id);

        return view('admin.resource.form', ['title' => $this->title(), 'record' => $record, 'fields' => $this->fields(), 'routeName' => $this->routeName()]);
    }

    public function update(Request $request, $id): RedirectResponse
    {
        $record = ($this->model())::query()->findOrFail($id);
        $data = $request->validate($this->rules($request, $record));
        if (isset($data['name']) && empty($data['slug'])) {
            $data['slug'] = Str::slug($data['name']);
        }
        $record->update($data);

        return redirect()->route($this->routeName().'.index')->with('success', $this->title().' berhasil diperbarui.');
    }

    public function destroy($id): RedirectResponse
    {
        $record = ($this->model())::query()->findOrFail($id);
        $record->delete();

        return redirect()->route($this->routeName().'.index')->with('success', $this->title().' berhasil dihapus.');
    }
}
