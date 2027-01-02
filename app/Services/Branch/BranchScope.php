<?php

namespace App\Services\Branch;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Admin-side branch authorization and scope.
 *
 * Branch users are pinned to their assigned branch. Super Admins (role admin
 * with branch_id = null) can switch branches via the CMS branch switcher.
 *
 * Every branch-owned query must go through apply() / the scopeForBranch trait
 * so a branch admin can never see or mutate another branch's rows — hiding
 * menus is not enough.
 */
class BranchScope
{
    public const ADMIN_SESSION_KEY = 'admin_active_branch_slug';

    public function __construct(private readonly BranchContext $context) {}

    /**
     * All branches this user is allowed to see.
     *
     * @return Collection<int, Branch>
     */
    public function allowedBranches(?User $user): Collection
    {
        if (! $user) {
            return collect();
        }

        if ($user->isSuperAdmin()) {
            return Branch::query()->ordered()->get();
        }

        if ($user->branch_id === null) {
            return collect();
        }

        return Branch::query()->whereKey($user->branch_id)->get();
    }

    /**
     * The branch id that scopes this user's view for the request.
     *   - Branch user  → their assigned branch (forced).
     *   - Super Admin  → the branch chosen in the CMS switcher, or null for
     *                    "all branches".
     */
    public function activeBranchId(Request $request, ?User $user): ?int
    {
        if (! $user) {
            return null;
        }

        if (! $user->isSuperAdmin()) {
            // Keep unassigned operational users on a non-existent branch scope.
            return $user->branch_id !== null ? (int) $user->branch_id : 0;
        }

        $requested = trim((string) $request->query('cabang', $request->query('branch', '')));
        if ($requested !== '') {
            if (in_array(strtolower($requested), ['all', 'semua', 'all-branches'], true)) {
                $request->session()->forget(self::ADMIN_SESSION_KEY);

                return null;
            }

            $branch = $this->context->find($requested);
            if ($branch) {
                $request->session()->put(self::ADMIN_SESSION_KEY, $branch->slug);

                return (int) $branch->id;
            }
        }

        $slug = $request->session()->get(self::ADMIN_SESSION_KEY);

        if (is_string($slug) && $slug !== '') {
            $branch = $this->context->find($slug);

            if ($branch) {
                return (int) $branch->id;
            }
        }

        return null;
    }

    /**
     * Branch object for the active scope (null = all branches).
     */
    public function activeBranch(Request $request, ?User $user): ?Branch
    {
        $id = $this->activeBranchId($request, $user);

        return $id ? Branch::query()->find($id) : null;
    }

    /**
     * Persist a super admin's branch switcher choice. Validated against the
     * allowed branches (a branch admin cannot switch away from their branch).
     */
    public function switchBranch(Request $request, User $user, string $slug): bool
    {
        $branch = $this->allowedBranches($user)->firstWhere('slug', $slug);

        if (! $branch) {
            return false;
        }

        if (! $user->isSuperAdmin()) {
            return (int) $branch->id === (int) $user->branch_id;
        }

        $request->session()->put(self::ADMIN_SESSION_KEY, $branch->slug);

        return true;
    }

    /**
     * Apply the branch scope to a query. A null branch means no restriction
     * (Super Admin viewing all branches).
     */
    public function apply(Builder $query, ?int $branchId, string $column = 'branch_id'): Builder
    {
        if ($branchId === null) {
            return $query;
        }

        return $query->where($column, $branchId);
    }

    /**
     * Hard guard for a single record: throws 403 unless the user may touch it.
     */
    public function authorize(?User $user, Branch|int|null $branch): void
    {
        if (! $user || ! $user->belongsToBranch($branch)) {
            abort(403, 'Anda tidak memiliki akses ke data cabang ini.');
        }
    }
}
