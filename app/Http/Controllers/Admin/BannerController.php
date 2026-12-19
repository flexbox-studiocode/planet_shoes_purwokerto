<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Admin\Concerns\HandlesBulkArchive;
use App\Models\Banner;
use App\Services\Admin\BulkArchiveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class BannerController extends Controller
{
    use HandlesBulkArchive;

    public function index(): View
    {
        return view('admin.banners.index', ['banners' => Banner::orderBy('sort_order')->latest()->paginate(20)]);
    }

    public function create(): View
    {
        return view('admin.banners.form', ['banner' => new Banner(['is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['image_path'] = $request->file('image')->store('banners', 'public');
        abort_unless($data['image_path'], 500, 'Gagal menyimpan gambar banner.');
        Banner::create($data);

        return redirect()->route('admin.banners.index')->with('success', 'Banner ditambahkan.');
    }

    public function edit(Banner $banner): View
    {
        return view('admin.banners.form', ['banner' => $banner]);
    }

    public function update(Request $request, Banner $banner): RedirectResponse
    {
        $data = $this->validated($request, false);
        $previousPath = $banner->image_path;
        if ($request->hasFile('image')) {
            $data['image_path'] = $request->file('image')->store('banners', 'public');
            abort_unless($data['image_path'], 500, 'Gagal menyimpan gambar banner.');
        }
        $banner->update($data);
        if (isset($data['image_path']) && $previousPath !== $data['image_path']) {
            Storage::disk('public')->delete($previousPath);
        }

        return redirect()->route('admin.banners.index')->with('success', 'Banner diperbarui.');
    }

    public function destroy(Banner $banner): RedirectResponse
    {
        $banner->update(['is_active' => false]);

        return redirect()->route('admin.banners.index')->with('success', 'Banner dinonaktifkan (arsip).');
    }

    public function bulkArchive(Request $request, BulkArchiveService $archiver): RedirectResponse|JsonResponse
    {
        $parsed = $archiver->parseIds($request);
        if ($parsed['ids'] === []) {
            return $this->bulkError($request, 'Pilih minimal satu banner untuk diarsipkan.');
        }
        if (count($parsed['ids']) > BulkArchiveService::MAX_IDS) {
            return $this->bulkError($request, 'Maksimal '.BulkArchiveService::MAX_IDS.' banner per permintaan.');
        }

        $result = $archiver->archive(Banner::class, $parsed['ids'], function (Banner $banner) {
            if (! $banner->is_active) {
                return $banner->title.' sudah nonaktif.';
            }
            $banner->update(['is_active' => false]);

            return null;
        });

        return $this->bulkSuccess($request, $archiver, $result, 'banner', 'banner');
    }

    private function validated(Request $request, bool $imageRequired = true): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'link_url' => ['nullable', 'string', 'max:2048'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
            'image' => [$imageRequired ? 'required' : 'nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);
        if (array_key_exists('sort_order', $data) && $data['sort_order'] === null) {
            $data['sort_order'] = 0;
        }
        $data['is_active'] = $request->boolean('is_active');
        unset($data['image']);

        return $data;
    }
}
