<?php

namespace App\Services\Branch;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Server-side active-branch resolution for the storefront.
 *
 * The active branch is NEVER read from a browser-supplied value without
 * validation: every candidate (query string, session, route default) is
 * resolved against the branches table and must be an active branch. When
 * nothing resolves we fall back to the configured default branch.
 *
 * Admin-side branch scope lives in BranchScope (see BranchScope::forUser()).
 */
class BranchContext
{
    public const SESSION_KEY = 'active_branch_slug';

    /** Cookie the storefront keeps as a validated branch hint (never trusted raw). */
    public const COOKIE_NAME = 'active_branch_slug';

    /** @var Collection<int, Branch>|null */
    private ?Collection $cache = null;

    /** In-memory resolved branch for this request (after resolve()). */
    private ?Branch $resolved = null;

    /**
     * @return Collection<int, Branch>
     */
    public function all(): Collection
    {
        return $this->cache ??= Branch::query()->active()->ordered()->get();
    }

    public function forgetCache(): void
    {
        $this->cache = null;
        $this->resolved = null;
    }

    public function defaultBranch(): ?Branch
    {
        $defaultSlug = (string) config('branches.default', Branch::PURWOKERTO);

        $branch = $this->all()->firstWhere('slug', $defaultSlug)
            ?? $this->all()->first();

        return $branch;
    }

    /**
     * Resolve the branch for the current request. A `?cabang=` query value is
     * validated and, when valid, persisted to the session so the choice
     * survives navigation and refresh.
     */
    /**
     * Branch continuity without trusting the browser:
     *
     * The active branch lives in the session, and the browser also keeps a
     * plain cookie naming the last branch it was browsing. The cookie is a
     * HINT only — it is always re-validated against the active branches table
     * before use. When it names a different branch than the current session,
     * BranchContext adopts it and re-resolves the active branch server-side.
     */
    public function resolve(Request $request): ?Branch
    {
        // 1. Explicit query parameter (?cabang= / ?branch=) validated against active branches.
        $query = $request->query('cabang') ?? $request->query('branch');
        if (is_string($query) && $query !== '') {
            $branch = $this->findActive($query);

            if ($branch) {
                if ($request->session()->get(self::SESSION_KEY) !== $branch->slug) {
                    $request->session()->put(self::SESSION_KEY, $branch->slug);
                }

                return $this->resolved = $branch;
            }
        }

        // 2. Authoritative server session (never overridden by a stale browser cookie).
        $slug = $request->session()->get(self::SESSION_KEY);
        if (is_string($slug) && $slug !== '') {
            $branch = $this->findActive($slug);

            if ($branch) {
                return $this->resolved = $branch;
            }

            // The stored branch was deactivated/removed: drop it.
            $request->session()->forget(self::SESSION_KEY);
        }

        // 3. Cookie hint ONLY when the session has no active branch yet (still re-validated).
        $cookie = $request->cookie(self::COOKIE_NAME);
        if (is_string($cookie) && $cookie !== '') {
            $branch = $this->findActive($cookie);

            if ($branch) {
                $request->session()->put(self::SESSION_KEY, $branch->slug);

                return $this->resolved = $branch;
            }
        }

        // 4. Default active branch.
        return $this->resolved = $this->defaultBranch();
    }

    public function set(Request $request, Branch $branch): void
    {
        $request->session()->put(self::SESSION_KEY, $branch->slug);
        $this->resolved = $branch;
    }

    /**
     * The branch slug to pin in a response cookie (a validated hint for
     * subsequent requests when the session is lost).
     */
    public function cookieValue(): ?string
    {
        return $this->resolved?->slug;
    }

    /**
     * The branch resolved for the current request, or the default branch.
     * Controllers/services should prefer the branch passed explicitly and
     * only fall back to this when a branch is genuinely implicit.
     */
    public function current(): ?Branch
    {
        return $this->resolved ?? $this->defaultBranch();
    }

    public function currentOrFail(): Branch
    {
        $branch = $this->current();

        if (! $branch) {
            throw new \RuntimeException('No active branch is configured.');
        }

        return $branch;
    }

    /**
     * Find an ACTIVE branch by slug or code (case-insensitive).
     */
    public function findActive(string $slugOrCode): ?Branch
    {
        $needle = mb_strtolower(trim($slugOrCode));

        return $this->all()->first(function (Branch $branch) use ($needle) {
            return mb_strtolower((string) $branch->slug) === $needle
                || mb_strtolower((string) $branch->code) === $needle;
        });
    }

    /**
     * Find any branch by slug or id (including inactive) for admin scope.
     */
    public function find(string|int $identifier): ?Branch
    {
        if (is_numeric($identifier)) {
            return Branch::query()->find((int) $identifier);
        }

        $needle = mb_strtolower(trim((string) $identifier));

        return Branch::query()->get()->first(function (Branch $branch) use ($needle) {
            return mb_strtolower((string) $branch->slug) === $needle
                || mb_strtolower((string) $branch->code) === $needle;
        });
    }

    /**
     * Branch scope for a console user: the assigned branch for a branch admin,
     * or null for a super admin (all branches).
     */
    public function scopeForUser(?User $user): ?int
    {
        if (! $user) {
            return null;
        }

        if ($user->isSuperAdmin()) {
            return null;
        }

        return $user->branch_id ? (int) $user->branch_id : null;
    }
}
