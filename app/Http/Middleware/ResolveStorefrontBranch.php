<?php

namespace App\Http\Middleware;

use App\Services\Branch\BranchContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the active storefront branch from a server-validated source
 * (?cabang= / session / validated cookie hint / default) and shares it with
 * every view.
 *
 * The browser value is never trusted blindly: BranchContext validates the
 * slug against the active branches table and falls back to the default.
 */
class ResolveStorefrontBranch
{
    public function __construct(private readonly BranchContext $branches) {}

    public function handle(Request $request, Closure $next): Response
    {
        // The session is read inside resolve() via $request->session() — make
        // sure it reflects values injected through the container (tests use
        // withSession() which writes to the session store before the request).
        $branch = $this->branches->resolve($request);

        view()->share('activeBranch', $branch);
        view()->share('storeBranches', $this->branches->all());

        $response = $next($request);

        // Keep the branch hint cookie in sync with the server-resolved branch.
        if ($branch && $response instanceof Response) {
            $response->headers->setCookie(
                cookie(BranchContext::COOKIE_NAME, $branch->slug, 60 * 24 * 30)
            );
        }

        return $response;
    }
}
