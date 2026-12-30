<?php

namespace App\Http\Controllers;

use App\Models\Complaint;
use App\Models\LoyaltyPointsEntry;
use App\Models\MemberBenefitClaim;
use App\Models\MembershipApplication;
use App\Models\MembershipHistory;
use App\Rules\StrongPassword;
use App\Services\Account\CustomerAccountDeletionService;
use App\Services\AssetManifest;
use App\Services\Auth\CustomerEmailVerificationService;
use App\Services\Member\MemberBenefitService;
use App\Services\Member\MembershipService;
use App\Services\SeoManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerProfileController extends Controller
{
    /**
     * Server-side confirmation cooldown for account deletion. The frontend
     * 5-second countdown is UX only; this is the actual protection.
     */
    public function confirmDeletion(Request $request): JsonResponse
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
        $benefitService = app(MemberBenefitService::class);
        $membershipService = app(MembershipService::class);

        $complaints = Complaint::query()
            ->with(['messages.attachments', 'order'])
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->limit(50)
            ->get();

        $loyaltyEntries = LoyaltyPointsEntry::query()
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->limit(10)
            ->get();

        $response = response()->view('customer.profile', [
            'availableAssets' => (object) app(AssetManifest::class)->all(),
            'seoHead' => $seo->resolveForRequest('profile', $request)['headHtml'],
            'customer' => $customer,
            'activeDiscountProgram' => $benefitService->activeDiscountProgram(),
            'giftClaims' => MemberBenefitClaim::query()
                ->with(['program'])
                ->where('customer_id', $customer->id)
                ->latest('id')
                ->limit(10)
                ->get(),
            'membershipApplication' => $membershipService->latestApplication($customer),
            'membershipHistories' => MembershipHistory::query()
                ->where('customer_id', $customer->id)
                ->latest('id')
                ->limit(10)
                ->get(),
            'loyaltyEntries' => $loyaltyEntries,
            'complaints' => $complaints,
        ]);

        return $response
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    /**
     * Submit a manual membership application. The customer only registers
     * interest; the admin verifies and approves before any membership is
     * activated.
     */
    public function registerMember(Request $request): RedirectResponse
    {
        $customer = $request->user('customer');

        if ($customer->isMember()) {
            return redirect()->to(route('customer.profile').'#member')
                ->with('success', 'Akunmu sudah terdaftar sebagai member aktif.');
        }

        $validator = Validator::make($request->all(), [
            'full_name' => ['required', 'string', 'max:255'],
            'gender' => ['required', 'string', 'in:male,female'],
            'birth_date' => ['required', 'date', 'before_or_equal:today', 'after:1900-01-01'],
            'applicant_email' => ['required', 'email:rfc', 'max:254'],
            'applicant_phone' => ['required', 'string', 'min:8', 'max:32', 'regex:/^[0-9+\-\s()]+$/'],
            'province' => ['required', 'string', 'max:100'],
            'regency' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:500'],
            'postal_code' => ['nullable', 'string', 'max:16', 'regex:/^[0-9]{5}$/'],
            'payment_proof' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:'.MembershipService::PROOF_MAX_KB],
            'terms' => ['required', 'accepted'],
        ], [
            'full_name.required' => 'Nama wajib diisi.',
            'gender.required' => 'Pilih gender terlebih dahulu.',
            'gender.in' => 'Pilihan gender tidak valid.',
            'birth_date.required' => 'Tanggal lahir wajib diisi.',
            'birth_date.date' => 'Format tanggal lahir tidak valid.',
            'birth_date.before_or_equal' => 'Tanggal lahir tidak boleh melebihi hari ini.',
            'birth_date.after' => 'Tanggal lahir tidak valid.',
            'applicant_email.required' => 'Email wajib diisi.',
            'applicant_email.email' => 'Format email tidak valid.',
            'applicant_phone.required' => 'Nomor HP wajib diisi.',
            'applicant_phone.min' => 'Nomor HP minimal 8 digit.',
            'applicant_phone.regex' => 'Format nomor HP tidak valid.',
            'province.required' => 'Provinsi wajib diisi.',
            'regency.required' => 'Kabupaten / Kota wajib diisi.',
            'district.required' => 'Kecamatan wajib diisi.',
            'address.required' => 'Alamat lengkap wajib diisi.',
            'postal_code.regex' => 'Kode pos harus terdiri dari 5 angka.',
            'payment_proof.required' => 'Bukti pembayaran Rp 15.000 wajib diunggah.',
            'payment_proof.image' => 'Bukti pembayaran harus berupa file gambar.',
            'payment_proof.mimes' => 'Format bukti pembayaran harus JPG, JPEG, PNG, WebP, atau GIF.',
            'payment_proof.max' => 'Ukuran bukti pembayaran maksimal 10 MB.',
            'terms.required' => 'Kamu harus menyetujui syarat dan ketentuan membership.',
            'terms.accepted' => 'Kamu harus menyetujui syarat dan ketentuan membership.',
        ]);

        if ($validator->fails()) {
            return redirect()->to(route('customer.profile').'#member')
                ->withErrors($validator)
                ->withInput($request->except('payment_proof'));
        }

        $data = $validator->validated();
        $membershipService = app(MembershipService::class);

        try {
            $application = $membershipService->submitApplication($customer, [
                'full_name' => $data['full_name'],
                'gender' => $data['gender'],
                'birth_date' => $data['birth_date'],
                'applicant_email' => mb_strtolower(trim((string) $data['applicant_email'])),
                'applicant_phone' => trim((string) $data['applicant_phone']),
                'province' => trim((string) $data['province']),
                'regency' => trim((string) $data['regency']),
                'district' => trim((string) $data['district']),
                'address' => trim((string) $data['address']),
                'postal_code' => filled($data['postal_code'] ?? null) ? trim((string) $data['postal_code']) : null,
                'terms_accepted' => true,
            ], $request->file('payment_proof'));
        } catch (\DomainException $exception) {
            return redirect()->to(route('customer.profile').'#member')
                ->withErrors(['membership' => $exception->getMessage()]);
        }

        return redirect()->to(route('customer.profile').'#member')
            ->with('success', 'Permohonan membership berhasil dikirim. Nomor permohonan '.$application->application_number.'. Tunggu persetujuan admin.');
    }

    public function memberPaymentProof(Request $request, MembershipApplication $application): StreamedResponse
    {
        abort_unless($application->customer_id === $request->user('customer')->id, 403);

        if (! $application->hasPaymentProof()) {
            abort(404);
        }

        $disk = Storage::disk(MembershipService::PROOF_DISK);
        if (! $disk->exists($application->payment_proof_path)) {
            abort(404);
        }

        $filename = $application->payment_proof_original_name ?: basename($application->payment_proof_path);

        return $disk->response($application->payment_proof_path, $filename, [
            'Content-Type' => $application->payment_proof_mime ?: 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function update(Request $request, CustomerEmailVerificationService $verification): RedirectResponse
    {
        $customer = $request->user('customer');
        if ($request->has('email')) {
            $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        }
        if ($request->has('birth_date')) {
            $rawBirthDate = trim((string) $request->input('birth_date'));
            $request->merge(['birth_date' => $rawBirthDate === '' ? null : $rawBirthDate]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:32'],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:1900-01-01'],
            'email' => ['required', 'email', 'max:254', 'unique:customers,email,'.$customer->id],
        ], [
            'birth_date.date_format' => 'Format tanggal lahir tidak valid. Gunakan format TTTT-BB-HH.',
            'birth_date.before_or_equal' => 'Tanggal lahir tidak boleh di masa depan.',
            'birth_date.after_or_equal' => 'Tahun tanggal lahir minimal 1900.',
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
            'password' => ['required', 'confirmed', 'string', new StrongPassword],
        ]);
        $customer->update(['password' => Hash::make($data['password'])]);
        $request->session()->regenerate();

        return back()->with('success', 'Kata sandi diperbarui.');
    }
}
