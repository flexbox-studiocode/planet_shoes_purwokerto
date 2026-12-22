<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\AssetManifest;
use App\Services\SeoManager;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class CustomerAuthController extends Controller
{
    private function viewData(SeoManager $seo, string $page): array
    {
        return [
            'availableAssets' => (object) app(AssetManifest::class)->all(),
            'seoHead' => $seo->resolveForRequest($page, request())['headHtml'],
        ];
    }

    public function showLogin(SeoManager $seo): Response
    {
        return response()->view('customer.login', $this->viewData($seo, 'login'))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function showCheckoutLogin(Request $request, SeoManager $seo): Response
    {
        $request->session()->put('url.intended', route('checkout.show'));

        return response()->view('customer.checkout-login', $this->viewData($seo, 'checkout-login'))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function showRegister(SeoManager $seo): Response
    {
        return response()->view('customer.register', $this->viewData($seo, 'register'))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function showForgot(SeoManager $seo): Response
    {
        return response()->view('customer.forgot-password', $this->viewData($seo, 'forgot-password'))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function register(Request $request): RedirectResponse
    {
        // Normalise the email before validation so uniqueness and storage are
        // always compared against a trimmed, lowercased address.
        if ($request->has('email')) {
            $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:254', 'unique:customers,email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
            'terms' => ['required', 'accepted'],
        ], [
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar. Silakan masuk atau gunakan email lain.',
        ]);

        $customer = Customer::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'is_active' => true,
            'policy_version' => config('policies.version'),
            'policy_accepted_at' => now(),
        ]);

        Auth::guard('customer')->login($customer);
        $request->session()->regenerate();

        return redirect()->intended(route('customer.profile'))->with('success', 'Akun berhasil dibuat.');
    }

    public function login(Request $request): RedirectResponse
    {
        if ($request->has('email')) {
            $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        }

        $key = 'customer-login:'.strtolower($request->email).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.',
            ]);
        }

        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        if (! Auth::guard('customer')->attempt($credentials + ['is_active' => true], $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['email' => 'Email atau kata sandi tidak sesuai.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->intended(route('customer.profile'))->with('success', 'Berhasil login.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('customer')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('logout_success', true);
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        Password::broker('customers')->sendResetLink($request->only('email'));

        return back()->with('status', 'Jika email terdaftar, instruksi reset sudah dikirim.');
    }

    public function showReset(string $token, SeoManager $seo): Response
    {
        return response()->view('customer.reset-password', array_merge(
            $this->viewData($seo, 'reset-password'),
            ['token' => $token, 'email' => request('email')],
        ))->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required'], 'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);
        $status = Password::broker('customers')->reset($data, function ($customer, $password) {
            $customer->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($customer));
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('customer.login')->with('status', 'Kata sandi berhasil diubah.')
            : back()->withErrors(['email' => __($status)]);
    }
}
