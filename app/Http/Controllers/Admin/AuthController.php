<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogService;
use App\Services\Branch\BranchContext;
use App\Services\Branch\BranchScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function __construct(private readonly BranchContext $context) {}

    public function showLogin(): View
    {
        return view('admin.login', [
            'availableAssets' => (object) [],
            'seoHead' => '',
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:255'],
            'branch' => ['nullable', 'string', 'max:64'],
        ]);

        $key = 'admin-login:'.strtolower($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.',
            ]);
        }

        $remember = (bool) $request->boolean('remember');

        // The `branch` field is a UI selector (a branch slug), never a users
        // column. It must not be passed to Auth::attempt(), otherwise Eloquent
        // would build `where branch is null` against a non-existent column.
        // Branch assignment is validated below against users.branch_id.
        $selectedBranch = is_string($credentials['branch'] ?? null) ? $credentials['branch'] : null;

        $attempt = [
            'email' => $credentials['email'],
            'password' => $credentials['password'],
            'is_active' => true,
        ];

        if (! Auth::attempt($attempt, $remember)) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                'email' => 'Email atau kata sandi tidak sesuai.',
            ]);
        }

        if (! $request->user()->canManage('dashboard')) {
            Auth::logout();
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'Akun ini tidak memiliki akses admin.']);
        }

        // Branch identity comes strictly from the authenticated account. Reject
        // any tampered branch parameter that does not match a branch admin's
        // assigned branch, and never leave stale admin switcher session keys.
        $request->session()->forget(BranchScope::ADMIN_SESSION_KEY);

        if ($selectedBranch !== null && $selectedBranch !== '' && ! $request->user()->isSuperAdmin()) {
            $branch = $this->context->find($selectedBranch);

            if (! $branch || (int) $branch->id !== (int) $request->user()->branch_id) {
                Auth::logout();
                RateLimiter::hit($key, 60);
                throw ValidationException::withMessages(['branch' => 'Akun ini terdaftar untuk cabang lain.']);
            }
        }

        if ($selectedBranch !== null && $selectedBranch !== '' && $request->user()->isSuperAdmin()) {
            $branch = $this->context->find($selectedBranch);

            if ($branch) {
                $request->session()->put(BranchScope::ADMIN_SESSION_KEY, $branch->slug);
            }
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        app(AuditLogService::class)->record(
            action: 'admin.login',
            auditable: $request->user(),
            actor: $request->user(),
            branchId: $request->user()->branch_id ? (int) $request->user()->branch_id : null,
            source: 'admin',
            metadata: ['selected_branch' => $selectedBranch],
        );

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            app(AuditLogService::class)->record(
                action: 'admin.logout',
                auditable: $user,
                actor: $user,
                branchId: $user->branch_id ? (int) $user->branch_id : null,
                source: 'admin',
            );
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
