<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesBulkArchive;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventImage;
use App\Services\Admin\BulkArchiveService;
use App\Services\Branch\BranchScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class EventController extends Controller
{
    use HandlesBulkArchive;

    public function __construct(private readonly BranchScope $scope) {}

    public function index(Request $request): View
    {
        $branchId = $this->scope->activeBranchId($request, $request->user());
        $scoped = fn () => Event::query()->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId));

        $events = $scoped()
            ->with('branch')
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q')->trim().'%';
                $query->where(fn ($q) => $q->where('title_id', 'like', $term)->orWhere('slug', 'like', $term)->orWhere('location', 'like', $term));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->orderBy('sort_order')
            ->orderByDesc('starts_at')
            ->paginate(20)
            ->withQueryString();

        return view('admin.operations.events', [
            'events' => $events,
            'counts' => $scoped()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function create(): View
    {
        return view('admin.operations.event-editor', ['event' => new Event(['status' => Event::STATUS_DRAFT, 'is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['branch_id'] = $this->scope->activeBranchId($request, $request->user());
        if ($request->hasFile('banner')) {
            $data['banner_path'] = $this->storeNamedEventImage($request->file('banner'), $data['slug'] ?? $data['title_id']);
        }
        $event = Event::create($data);

        return redirect()->route('admin.events.index')->with('success', 'Event berhasil disimpan.');
    }

    public function show(Event $event): View
    {
        $this->scope->authorize(request()->user(), $event->branch_id);

        if (request()->user()->canManage('manage-content')) {
            return $this->edit($event);
        }

        return view('admin.operations.event', ['event' => $event]);
    }

    public function edit(Event $event): View
    {
        $this->scope->authorize(request()->user(), $event->branch_id);

        return view('admin.operations.event-editor', ['event' => $event]);
    }

    public function update(Request $request, Event $event): RedirectResponse
    {
        $this->scope->authorize($request->user(), $event->branch_id);

        $oldSlug = $event->slug;
        $data = $this->validated($request, $event);
        if ($request->hasFile('banner')) {
            $newPath = $this->storeNamedEventImage($request->file('banner'), $data['slug'] ?? $event->slug);
            if ($newPath) {
                $data['banner_path'] = $newPath;
                if ($event->banner_path) {
                    Storage::disk('public')->delete($event->banner_path);
                }
            }
        }
        $event->update($data);

        // When a published event's slug changes, remember the old slug so the
        // storefront can 301-redirect the legacy URL to the current one.
        if ($oldSlug !== '' && $oldSlug !== $event->slug) {
            DB::table('event_slug_histories')->updateOrInsert(
                ['slug' => $oldSlug],
                ['event_id' => $event->id, 'updated_at' => now(), 'created_at' => now()],
            );
        }

        return redirect()->route('admin.events.index')->with('success', 'Event berhasil diperbarui.');
    }

    public function destroy(Event $event): RedirectResponse
    {
        $this->scope->authorize(request()->user(), $event->branch_id);

        return $this->archive($event);
    }

    /**
     * Archive event: set status to archived and is_active false.
     */
    public function archive(Event $event): RedirectResponse
    {
        $this->scope->authorize(request()->user(), $event->branch_id);

        $event->update(['is_active' => false, 'is_published' => false, 'status' => Event::STATUS_ARCHIVED]);

        return redirect()->route('admin.events.index')->with('success', 'Event diarsipkan.');
    }

    /**
     * Restore event: set status back to draft/published and is_active true.
     * Picks the next available sort slot if the previous one is occupied.
     */
    public function restore(Event $event): RedirectResponse
    {
        $this->scope->authorize(request()->user(), $event->branch_id);

        $event->is_active = true;
        $event->is_published = true;
        $event->status = Event::STATUS_PUBLISHED;
        // Re-assign sort_slot via model boot on save; just set status and let saving handle sort_slot.
        $event->save();

        return redirect()->route('admin.events.index')->with('success', 'Event berhasil dipulihkan.');
    }

    /**
     * Force destroy event: removes the event, its gallery images and every
     * stored file (banner + gallery). Wrapped in a transaction so a failure
     * leaves no half-deleted record; files are removed after the DB commit.
     */
    public function forceDestroy(Event $event): RedirectResponse
    {
        $this->scope->authorize(request()->user(), $event->branch_id);

        $paths = $event->images()->pluck('path')->all();
        if ($event->banner_path) {
            $paths[] = $event->banner_path;
        }

        DB::transaction(function () use ($event) {
            $event->images()->delete();
            $event->delete();
        });

        foreach (array_unique(array_filter($paths)) as $path) {
            Storage::disk('public')->delete($path);
        }

        return redirect()->route('admin.events.index')->with('success', 'Event berhasil dihapus permanen.');
    }

    /**
     * Preview event on storefront. Draft/archived events are visible
     * through this admin-only redirect (storefront public scope hides them).
     */
    public function preview(Event $event): RedirectResponse
    {
        return redirect()->away(url('/kegiatan/'.$event->slug));
    }

    public function storeImage(Request $request, Event $event): RedirectResponse
    {
        $this->scope->authorize($request->user(), $event->branch_id);

        $request->validate([
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'alt' => ['nullable', 'string', 'max:255'],
        ]);

        $path = $this->storeNamedEventImage($request->file('image'), $event->slug ?: $event->title_id);
        abort_unless($path, 500, 'Gagal menyimpan gambar event.');

        $customAlt = trim((string) $request->input('alt', ''));
        $event->images()->create([
            'path' => $path,
            'alt' => $customAlt !== '' ? $customAlt : $event->title_id.' — Planet Shoes Purwokerto',
            'sort_order' => (int) $event->images()->max('sort_order') + 1,
        ]);

        return redirect()->route('admin.events.edit', $event)->with('success', 'Gambar event ditambahkan.');
    }

    public function destroyImage(Event $event, EventImage $image): RedirectResponse
    {
        $this->scope->authorize(request()->user(), $event->branch_id);

        abort_unless($image->event_id === $event->id, 404);
        Storage::disk('public')->delete($image->path);
        $image->delete();

        return redirect()->route('admin.events.edit', $event)->with('success', 'Gambar event dihapus.');
    }

    public function bulkArchive(Request $request, BulkArchiveService $archiver): RedirectResponse|JsonResponse
    {
        $parsed = $archiver->parseIds($request);
        if ($parsed['ids'] === []) {
            return $this->bulkError($request, 'Pilih minimal satu event untuk diarsipkan.');
        }
        if (count($parsed['ids']) > BulkArchiveService::MAX_IDS) {
            return $this->bulkError($request, 'Maksimal '.BulkArchiveService::MAX_IDS.' event per permintaan.');
        }

        $user = $request->user();
        $result = $archiver->archive(Event::class, $parsed['ids'], function (Event $event) use ($user) {
            if (! $user?->belongsToBranch($event->branch_id)) {
                return $event->title_id.' bukan milik cabang Anda.';
            }
            if (! $event->is_active) {
                return $event->title_id.' sudah diarsipkan.';
            }
            $event->update(['is_active' => false, 'is_published' => false, 'status' => Event::STATUS_ARCHIVED]);

            return null;
        });

        return $this->bulkSuccess($request, $archiver, $result, 'event', 'event');
    }

    private function storeNamedEventImage(UploadedFile $file, string $baseName): string|false
    {
        $slug = Str::limit(Str::slug($baseName) ?: 'event-planet-shoes', 80, '');
        $ext = strtolower((string) ($file->extension() ?: $file->getClientOriginalExtension() ?: 'jpg'));
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $ext = 'jpg';
        }

        return $file->storeAs('events', $slug.'-'.Str::lower(Str::random(8)).'.'.$ext, 'public');
    }

    /**
     * Normalise a slug: lowercase, ASCII-safe, hyphen separated and never empty.
     * Titles made only of symbols/emoji/non-Latin script fall back to a random slug.
     */
    private function normaliseSlug(?string $slug): string
    {
        $normalised = Str::slug((string) $slug);

        return $normalised !== '' ? $normalised : 'event-'.Str::lower(Str::random(6));
    }

    private function validated(Request $request, ?Event $event = null): array
    {
        // If slug is explicitly provided, normalise it; otherwise preserve existing slug on update
        // or auto-generate from title_id on create.
        if ($request->filled('slug')) {
            $request->merge(['slug' => $this->normaliseSlug($request->string('slug'))]);
        } elseif (! $event) {
            // Create: auto-generate from title_id
            if ($request->filled('title_id')) {
                $request->merge(['slug' => $this->normaliseSlug(Str::slug($request->string('title_id')))]);
            }
        } else {
            // Update without explicit slug: keep existing slug to avoid orphaning published URLs
            $request->merge(['slug' => $event->slug ?: $this->normaliseSlug($request->string('title_id'))]);
        }

        $data = $request->validate([
            'slug' => ['required', 'string', 'max:255', 'unique:events,slug,'.($event?->id ?? 'NULL')],
            'title_id' => ['required', 'string', 'max:255'],
            'title_en' => ['nullable', 'string', 'max:255'],
            'description_id' => ['nullable', 'string', 'max:5000'],
            'description_en' => ['nullable', 'string', 'max:5000'],
            'location' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'status' => ['required', 'in:draft,published,archived'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'banner' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        // Ensure slug is never empty (the rule above guarantees it, but be explicit)
        $data['slug'] = $data['slug'] ?? 'event-'.Str::random(6);
        $data['is_published'] = $data['status'] === Event::STATUS_PUBLISHED;
        $data['is_active'] = $request->boolean('is_active', true);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }
}
