<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Services\Admin\BulkArchiveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Shared response shaping for admin bulk archive endpoints.
 *
 * Both AJAX (Accept: application/json) and classic form submissions are
 * supported so the admin UI works with or without JavaScript.
 */
trait HandlesBulkArchive
{
    protected function bulkError(Request $request, string $message): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'archived' => 0], 422);
        }

        return back()->with('error', $message);
    }

    /**
     * @param  array{archived: int, failed: array<int, string>, missing: array<int, int>, total: int}  $result
     */
    protected function bulkSuccess(Request $request, BulkArchiveService $archiver, array $result, string $singular, string $plural): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            $payload = $archiver->payload($result, $singular, $plural);
            $payload['message'] = sprintf('%d %s diarsipkan.', $result['archived'], $result['archived'] === 1 ? $singular : $plural);
            if ($result['failed'] !== []) {
                $payload['message'] .= ' '.collect($result['failed'])->unique()->implode(' ');
            }
            if ($result['missing'] !== []) {
                $payload['message'] .= ' '.count($result['missing']).' item tidak ditemukan.';
            }

            return response()->json($payload, $result['archived'] === 0 && $result['failed'] !== [] ? 422 : 200);
        }

        return $archiver->flash($result, $singular, $plural);
    }
}
