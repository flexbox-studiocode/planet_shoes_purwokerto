<?php

namespace App\Http\Controllers;

use App\Rules\StrongPassword;
use App\Services\Account\CustomerAccountDeletionService;
use App\Services\AssetManifest;
use App\Services\Auth\CustomerEmailVerificationService;
use App\Services\SeoManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class CustomerProfileController extends Controller
{
    /**
     * Server-side confirmation cooldown for account deletion. The frontend
     * 5-second countdown is UX only; this is the actual protection.
     */
    public function confirmDeletion(Request $request): \Illuminate\Http\JsonResponse
    {
        $customer = $request->user('customer');

        $request->session()->put('account_delete_confirmed_until', now()->addSeconds(5)->timestamp);

        return response()->json([
            'confirmed' => true,
            'expires_at' => now()->addSeconds(5)->timestamp,
            'name' => $customer->name,
            'email' => $customer->email,
        ]);
    }

    public function destroy(Request $request, CustomerAccountDeletionService $deletion): RedirectResponse
    {
        $customer = $request->user('customer');

        // Server-side check of the 5-second confirmation window.
        $confirmedUntil = (int) $request->session()->pull('account_delete_confirmed_until', 0);
        if ($confirmedUntil === 0 || now()->timestamp < $confirmedUntil) {
            return back()->withErrors(['delete_account' => 'Tunggu 5 detik konfirmasi sebelum menghapus akun.']);
        }

        $data = $request->validate(
            ['password' => ['required', 'string']],
            ['password.required' => 'Kata sandi wajib diisi untuk konfirmasi.']
        );

        $key = 'account-delete:'.$customer->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'password' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.',
            ]);
        }

        try {
            $deletion->delete($customer, $data['password']);
        } catch (\DomainException $exception) {
            RateLimiter::hit($key, 300);
            throw ValidationException::withMessages(['password' => $exception->getMessage()]);
        }

        RateLimiter::clear($key);

        // Revoke sessions and tokens.
        Auth::guard('customer')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('logout_success', true);
    }

    public function show(Request $request, SeoManager $seo): Response
    {
        $customer = $request->user('customer')->load('orders');
        $benefitService = app(\App\Services\Member\MemberBenefitService::class);

        $response = response()->view('customer.profile', [
            'availableAssets' => (object) app(AssetManifest::class)->all(),
            'seoHead' => $seo->resolveForRequest('profile', $request)['headHtml'],
            'customer' => $customer,
            'activeDiscountProgram' => $benefitService->activeDiscountProgram(),
            'giftClaims' => \App\Models\MemberBenefitClaim::query()
                ->with(['program'])
                ->where('customer_id', $customer->id)
                ->latest('id')
                ->limit(10)
                ->get(),
        ]);

        return $response
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    public function registerMember(Request $request): RedirectResponse
    {
        $customer = $request->user('customer');
        if ($customer->isMember()) {
            return back()->with('success', 'Akunmu sudah terdaftar sebagai member.');
        }

        $customer->update([
            'membership_status' => 'active',
            'membership_starts_at' => now(),
            'membership_ends_at' => null,
            'membership_points' => 0,
        ]);

        return back()->with('success', 'Pendaftaran member berhasil.');
    }

    public function update(Request $request, CustomerEmailVerificationService $verification): RedirectResponse
    {
        $customer = $request->user('customer');
        if ($request->has('email')) {
            $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['required', 'email', 'max:254', 'unique:customers,email,'.$customer->id],
        ]);
        if ($data['email'] !== $customer->email) {
            $request->validate(['current_password' => ['nullable', 'string', 'max:255']]);
            $verification->changeEmail($customer, $data, $request->input('current_password'));

            return redirect()->route('customer.verify.show')
                ->with('status', 'Kode verifikasi sudah dikirim ke email baru Anda.');
        }

        unset($data['email']);
        $customer->update($data);

        return back()->with('success', 'Profil diperbarui.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $customer = $request->user('customer');
        $data = $request->validate([
            'current_password' => ['required', 'current_password:customer'],
            'password' => ['required', 'confirmed', 'string', new StrongPassword()],
        ]);
        $customer->update(['password' => Hash::make($data['password'])]);
        $request->session()->regenerate();

        return back()->with('success', 'Kata sandi diperbarui.');
    }
}
