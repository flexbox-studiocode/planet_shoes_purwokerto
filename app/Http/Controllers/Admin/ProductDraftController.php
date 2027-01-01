<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Branch\BranchScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductDraftController extends Controller
{
    public function __construct(private readonly BranchScope $scope) {}

    private function identity(Request $request, ?Product $product): array
    {
        $user = $request->user();
        $branch = $product ? $product->branch_id : $this->scope->activeBranchId($request, $user);
        if ($product) {
            $this->scope->authorize($user, $branch);
        }

        return [
            'user_id' => $user->id,
            'branch_id' => $branch,
            'product_id' => $product?->id,
            'scope_key' => $user->id.':'.($branch ?? 'all').':'.($product?->id ?? 'new'),
        ];
    }

    public function show(Request $request, ?Product $product = null): JsonResponse
    {
        $identity = $this->identity($request, $product);
        $draft = DB::table('product_editor_drafts')->where($identity)->first();

        return response()->json([
            'key' => $identity['scope_key'],
            'version' => $draft?->version,
            'draft' => $draft ? json_decode($draft->payload, true) : null,
            'fileUrl' => route('admin.products.draft.file', ['key' => str_repeat('0', 32), 'product' => $product], false),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function file(Request $request, string $key, ?Product $product = null): Response
    {
        $id = DB::table('product_editor_drafts')->where($this->identity($request, $product))->value('id');
        $file = DB::table('product_editor_draft_files')->where('draft_id', $id)->where('file_key', $key)->first();
        abort_unless($file, 404);

        return response(base64_decode($file->contents), 200, [
            'Content-Type' => $file->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request, ?Product $product = null): JsonResponse
    {
        $identity = $this->identity($request, $product);
        $data = $request->validate([
            'key' => ['required', 'string', 'max:80'],
            'version' => ['nullable', 'uuid'],
            'payload' => ['required', 'string', 'json', 'max:250000'],
            'files' => ['sometimes', 'array', 'max:18'],
            'files.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);
        abort_unless($identity['scope_key'] === $data['key'], 409);
        $payload = json_decode($data['payload'], true);
        Validator::make(['draft' => $payload], [
            'draft' => ['required', 'array:initial,fields,gallery'],
            'draft.initial' => ['required', 'string', 'max:100000'],
            'draft.fields' => ['present', 'array', 'max:650'],
            'draft.fields.*' => ['nullable', 'string', 'max:20000'],
            'draft.gallery' => ['required', 'array:main,photos'],
            'draft.gallery.main' => ['required', 'integer', 'min:-1', 'max:8'],
            'draft.gallery.photos' => ['present', 'array', 'list', 'max:9'],
            'draft.gallery.photos.*' => ['array:id,hash,savedHash,file,color,original'],
            'draft.gallery.photos.*.color' => ['nullable', 'string', 'max:32'],
            'draft.gallery.photos.*.original' => ['nullable', 'array:id,hash,savedHash,file'],
        ])->validate();
        $photos = $payload['gallery']['photos'];
        $main = $payload['gallery']['main'];
        abort_unless($photos ? isset($photos[$main]) : $main === -1, 422);
        $keys = [];
        $saved = $product?->activeImages()->pluck('id')->map(fn ($id) => (string) $id)->all() ?? [];
        foreach ($photos as $photo) {
            foreach (array_filter([$photo, $photo['original'] ?? null]) as $entry) {
                $key = $entry['file'] ?? null;
                if (is_string($key) && preg_match('/^[0-9a-f]{32}$/D', $key)) {
                    $keys[] = $key;
                } elseif (! is_string($entry['id'] ?? null) || ! in_array($entry['id'], $saved, true)) {
                    throw ValidationException::withMessages(['photos' => 'Foto draf tidak tersedia.']);
                }
            }
        }
        $keys = array_unique($keys);
        $files = $request->file('files', []);
        abort_if(array_diff(array_keys($files), $keys), 422);
        $version = (string) Str::uuid();
        DB::transaction(function () use ($identity, $data, $version, $keys, $files) {
            $table = DB::table('product_editor_drafts');
            $draft = (clone $table)->where($identity)->lockForUpdate()->first();
            abort_unless($draft?->version === ($data['version'] ?? null), 409);
            $values = ['payload' => $data['payload'], 'version' => $version, 'updated_at' => now()];
            if ($draft) {
                $table->where('id', $draft->id)->update($values);
                $id = $draft->id;
            } else {
                $inserted = $table->insertOrIgnore($identity + $values + ['created_at' => now()]);
                abort_unless($inserted, 409);
                $id = DB::table('product_editor_drafts')->where($identity)->value('id');
            }
            $stored = DB::table('product_editor_draft_files')->where('draft_id', $id);
            (clone $stored)->whereNotIn('file_key', $keys)->delete();
            $existing = $stored->pluck('file_key')->all();
            foreach (array_diff($keys, $existing) as $key) {
                if (! isset($files[$key])) {
                    throw ValidationException::withMessages(['photos' => 'Foto draf belum diterima.']);
                }
                $file = $files[$key];
                DB::table('product_editor_draft_files')->insert([
                    'draft_id' => $id,
                    'file_key' => $key,
                    'mime' => $file->getMimeType(),
                    'contents' => base64_encode($file->get()),
                ]);
            }
        });

        return response()->json(['version' => $version]);
    }

    public function destroy(Request $request, ?Product $product = null): JsonResponse
    {
        $data = $request->validate(['key' => ['required', 'string'], 'version' => ['required', 'uuid']]);
        $identity = $this->identity($request, $product);
        abort_unless($identity['scope_key'] === $data['key'], 409);
        $deleted = DB::table('product_editor_drafts')->where($identity)->where('version', $data['version'])->delete();
        abort_unless($deleted, 409);

        return response()->json(['version' => null]);
    }
}
