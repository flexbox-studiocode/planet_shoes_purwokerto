<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Branch\BranchScope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the admin console's active branch and shares it with every view.
 *
 * Branch admins are hard-pinned to their branch. Super Admins may pick a
 * branch via the CMS switcher (?cabang=) or stay on "all branches".
 *
 * This middleware does NOT by itself authorise record access — that is done
 * by BranchScope::authorize() / query scoping in every controller.
 */
class ResolveAdminBranch
{
    public function __construct(private readonly BranchScope $scope) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');

        if ($user instanceof User) {
            $requested = $request->query('cabang');

            if (is_string($requested) && $requested !== '') {
                $this->scope->switchBranch($request, $user, $requested);
            }

            $activeBranchId = $this->scope->activeBranchId($request, $user);
            $activeBranch = $this->scope->activeBranch($request, $user);

            view()->share('adminActiveBranchId', $activeBranchId);
            view()->share('adminActiveBranch', $activeBranch);
            view()->share('adminAllowedBranches', $this->scope->allowedBranches($user));
            view()->share('adminIsSuperAdmin', $user->isSuperAdmin());
        }

        return $next($request);
    }
}
