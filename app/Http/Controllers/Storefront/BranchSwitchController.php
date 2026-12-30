<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Branch\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Storefront branch switcher.
 *
 * The branch is validated server-side against the active branches table. An
 * unknown or inactive branch is rejected — the browser never decides.
 */
class BranchSwitchController extends Controller
{
    public function __construct(private readonly BranchContext $branches) {}

    public function __invoke(Request $request): RedirectResponse|JsonResponse
    {
        $slug = $request->input('branch', $request->query('cabang'));

        $branch = is_string($slug) && $slug !== '' ? $this->branches->findActive($slug) : null;

        if (! $branch) {
            $message = 'Cabang tidak ditemukan atau sedang tidak aktif.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 422);
            }

            return back()->withErrors(['branch' => $message]);
        }

        $this->branches->set($request, $branch);

        if ($request->expectsJson()) {
            return response()->json([
                'branch' => [
                    'slug' => $branch->slug,
                    'code' => $branch->code(),
                    'name' => $branch->name,
                ],
                'message' => 'Cabang aktif: '.$branch->name,
            ])->withCookie(cookie(BranchContext::COOKIE_NAME, $branch->slug, 60 * 24 * 30));
        }

        return redirect()->to($this->safeRedirect($request, $branch))
            ->withCookie(cookie(BranchContext::COOKIE_NAME, $branch->slug, 60 * 24 * 30));
    }

    /**
     * Redirect back to the page the customer was on, preserving the branch
     * query parameter so the destination also renders the chosen branch.
     */
    private function safeRedirect(Request $request, $branch): string
    {
        $intended = $request->input('redirect_to');
        $intended = is_string($intended) && $intended !== '' ? $intended : url()->previous();

        $path = parse_url($intended, PHP_URL_PATH) ?: '/';
        $query = parse_url($intended, PHP_URL_QUERY);

        parse_str((string) $query, $params);
        $params['cabang'] = $branch->slug;

        return $path.'?'.http_build_query($params);
    }
}
