<?php

namespace App\Services\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Shared "archive instead of delete" machinery for the admin console.
 *
 * Every destructive admin action in this project is an archive (status flip or
 * is_active = false) so order history, inventory movements and foreign keys are
 * never lost. This class centralises the ID validation, transaction handling and
 * success/failure reporting for both single and bulk operations.
 */
class BulkArchiveService
{
    /** Hard ceiling for a single bulk request to keep payloads predictable. */
    public const MAX_IDS = 200;

    /**
     * Validate the submitted ids array.
     *
     * @return array{ids: array<int, int>, rejected: array<int, mixed>}
     */
    public function parseIds(Request $request, string $field = 'ids'): array
    {
        $raw = $request->input($field);

        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }

        if (! is_array($raw)) {
            return ['ids' => [], 'rejected' => []];
        }

        $ids = [];
        $rejected = [];

        foreach ($raw as $value) {
            if (is_int($value) || (is_string($value) && ctype_digit(trim($value)))) {
                $id = (int) $value;
                if ($id > 0) {
                    $ids[] = $id;

                    continue;
                }
            }
            $rejected[] = $value;
        }

        return [
            'ids' => array_values(array_unique($ids)),
            'rejected' => $rejected,
        ];
    }

    /**
     * Run the archive callback for every requested id inside one transaction.
     *
     * The callback receives a single model and must return either:
     *   - null / true  → archived successfully
     *   - string       → failure reason (item is skipped, not archived)
     *
     * @param  class-string<Model>  $modelClass
     * @param  callable(Model): (string|null)  $archive
     * @return array{archived: int, failed: array<int, string>, missing: array<int, int>, total: int}
     */
    public function archive(string $modelClass, array $ids, callable $archive): array
    {
        /** @var Builder $query */
        $query = $modelClass::query();
        /** @var Collection<int, Model> $found */
        $found = $query->whereIn('id', $ids)->get()->keyBy('id');

        $missing = array_values(array_diff($ids, $found->keys()->all()));
        $archived = 0;
        $failed = [];

        DB::transaction(function () use ($ids, $found, $archive, &$archived, &$failed) {
            foreach ($ids as $id) {
                $model = $found->get($id);
                if (! $model) {
                    continue;
                }

                $reason = $archive($model);

                if (is_string($reason) && $reason !== '') {
                    $failed[$id] = $reason;

                    continue;
                }

                $archived++;
            }
        });

        return [
            'archived' => $archived,
            'failed' => $failed,
            'missing' => $missing,
            'total' => count($ids),
        ];
    }

    /**
     * Build the redirect response payload for an archive run.
     *
     * @param  array{archived: int, failed: array<int, string>, missing: array<int, int>, total: int}  $result
     */
    public function flash(array $result, string $singular, string $plural): RedirectResponse
    {
        $message = sprintf('%d %s berhasil diarsipkan.', $result['archived'], $result['archived'] === 1 ? $singular : $plural);

        if ($result['failed'] !== []) {
            $details = collect($result['failed'])->map(fn (string $reason) => $reason)->unique()->implode(' ');
            $message .= ' '.$details;
        }

        if ($result['missing'] !== []) {
            $message .= ' '.count($result['missing']).' item tidak ditemukan dan dilewati.';
        }

        if ($result['archived'] === 0 && $result['failed'] !== []) {
            return back()->with('error', $message);
        }

        return back()->with('success', $message);
    }

    /**
     * Return a JSON payload for AJAX callers.
     *
     * @param  array{archived: int, failed: array<int, string>, missing: array<int, int>, total: int}  $result
     * @return array<string, mixed>
     */
    public function payload(array $result, string $singular, string $plural): array
    {
        return [
            'archived' => $result['archived'],
            'failed' => $result['failed'],
            'missing' => $result['missing'],
            'total' => $result['total'],
            'message' => sprintf(
                '%d %s diarsipkan.',
                $result['archived'],
                $result['archived'] === 1 ? $singular : $plural
            ),
        ];
    }
}
