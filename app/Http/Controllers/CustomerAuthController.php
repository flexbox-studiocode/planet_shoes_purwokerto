<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Rules\StrongPassword;
use App\Services\AssetManifest;
use App\Services\Auth\CustomerEmailVerificationService;
use App\Services\SeoManager;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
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
            'password' => ['required', 'confirmed', 'string', new StrongPassword],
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

        app(CustomerEmailVerificationService::class)->issue($customer);

        // Log the customer in (session-bound) but keep protected features
        // blocked behind EnsureVerifiedCustomer until the OTP is confirmed.
        Auth::guard('customer')->login($customer);
        $request->session()->regenerate();

        // Feedback jujur: status aktual pengiriman OTP (bisa queued, handed,
        // atau failed bila provider menolak). Tidak pernah mengklaim
        // "terkirim" bila provider belum menerima.
        $status = app(CustomerEmailVerificationService::class)->deliveryStatusFor($customer->fresh());

        return redirect()
            ->route('customer.verify.show')
            ->with('status', $this->otpDeliveryMessage((string) $status));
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

        $customer = $request->user('customer');

        // Login for an unverified account only reaches the verification page;
        // every protected feature stays behind the customer.verified middleware.
        if (! $customer->hasVerifiedEmail()) {
            return redirect()
                ->route('customer.verify.show')
                ->withErrors(['email' => 'Email Anda belum diverifikasi. Silakan selesaikan verifikasi terlebih dahulu.']);
        }

        return redirect()->intended(route('customer.profile'))->with('success', 'Berhasil login.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('customer')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('logout_success', true);
    }

    public function showVerification(SeoManager $seo): Response|RedirectResponse
    {
        $customer = request()->user('customer');

        if ($customer->hasVerifiedEmail()) {
            return redirect()->route('customer.profile');
        }

        $verification = app(CustomerEmailVerificationService::class);

        $localOtpInfo = '';
        if (app(\App\Services\Mail\LocalOtpSink::class)->enabled()) {
            $latest = app(\App\Services\Mail\LocalOtpSink::class)->latestOtpFor($customer->email);
            if ($latest) {
                $localOtpInfo = ' (OTP di log lokal: ' . $latest . ')';
            }
        }

        return response()->view('customer.verify-email', array_merge($this->viewData($seo, 'verify-email'), [
            'customer' => $customer,
            'resendSeconds' => $verification->secondsUntilResend($customer),
            'deliveryStatus' => $verification->deliveryStatusFor($customer),
            'localOtpInfo' => $localOtpInfo,
        ]))->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /**
     * Pesan status pengiriman OTP yang jujur. Jangan pernah mengklaim email
     * sudah "terkirim" kalau provider belum menerima.
     */
    private function otpDeliveryMessage(string $status): string
    {
        return match ($status) {
            \App\Models\CustomerEmailVerification::DELIVERY_HANDED_TO_PROVIDER,
            \App\Models\CustomerEmailVerification::DELIVERY_DELIVERED
                => 'Kode verifikasi 6 digit sudah dikirim ke email Anda. Berlaku 10 menit. Cek juga folder Spam/Promosi bila belum terlihat.',
            \App\Models\CustomerEmailVerification::DELIVERY_QUEUED
                => 'Kode verifikasi 6 digit sedang dikirim ke email Anda. Berlakunya 10 menit. Email mungkin butuh beberapa saat untuk tiba.',
            \App\Models\CustomerEmailVerification::DELIVERY_FAILED
                => 'Pengiriman email verifikasi gagal. Silakan tekan "Kirim ulang kode" beberapa saat lagi, atau ganti alamat email bila alamatnya salah.',
            default => 'Kode verifikasi 6 digit sudah diproses untuk email Anda. Berlaku 10 menit.',
        };
    }

    public function verifyEmail(Request $request, CustomerEmailVerificationService $verification): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'digits:6'],
        ], [
            'code.required' => 'Kode verifikasi wajib diisi.',
            'code.digits' => 'Kode verifikasi harus 6 digit angka.',
        ]);

        $verification->verify($request->user('customer'), $data['code']);

        return redirect()
            ->route('customer.profile')
            ->with('success', 'Email berhasil diverifikasi. Selamat datang di Planet Shoes!');
    }

    public function resendVerification(Request $request, CustomerEmailVerificationService $verification): RedirectResponse
    {
        $customer = $request->user('customer');

        $verification->resend($customer);

        $status = $verification->deliveryStatusFor($customer->fresh());

        return back()->with('status', $this->otpDeliveryMessage((string) $status));
    }

    public function changeVerificationEmail(Request $request, CustomerEmailVerificationService $verification): RedirectResponse
    {
        if ($request->has('email')) {
            $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        }

        $customer = $request->user('customer');

        $data = $request->validate([
            'email' => ['required', 'email', 'max:254', 'unique:customers,email'],
        ], [
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar. Gunakan email lain.',
        ]);

        if ($data['email'] === mb_strtolower((string) $customer->email)) {
            throw ValidationException::withMessages([
                'email' => 'Email baru harus berbeda dari email saat ini.',
            ]);
        }

        abort_if($customer->hasVerifiedEmail(), 403);
        $verification->changeEmail($customer, $data);

        $status = $verification->deliveryStatusFor($customer->fresh());

        return redirect()
            ->route('customer.verify.show')
            ->with('status', $this->otpDeliveryMessage((string) $status));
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
        if ($request->has('email')) {
            $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        }

        $data = $request->validate([
            'token' => ['required'], 'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', 'string', new StrongPassword],
        ]);
        $status = Password::broker('customers')->reset($data, function ($customer, $password) {
            $customer->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($customer));
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('customer.login')->with('status', 'Kata sandi berhasil diubah. Silakan masuk dengan kata sandi baru.')
            : back()->withInput($request->only('email'))->withErrors(['email' => $this->resetErrorMessage($status)]);
    }

    /**
     * Terjemahkan status broker password menjadi pesan ramah pengguna;
     * jangan pernah membocorkan detail teknis ke halaman.
     */
    private function resetErrorMessage(string $status): string
    {
        return match ($status) {
            Password::INVALID_TOKEN => 'Tautan reset kata sandi tidak valid atau sudah kedaluwarsa. Silakan minta tautan baru.',
            Password::INVALID_USER => 'Email tidak terdaftar atau tidak cocok dengan tautan reset ini.',
            Password::RESET_THROTTLED => 'Tunggu sebentar sebelum mencoba lagi.',
            default => 'Permintaan reset kata sandi belum berhasil. Silakan coba lagi.',
        };
    }
}
