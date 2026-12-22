<?php

namespace App\Http\Controllers;

use App\Services\AssetManifest;
use App\Services\SeoManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password as PasswordRule;

class CustomerProfileController extends Controller
{
    public function show(Request $request, SeoManager $seo): Response
    {
        $response = response()->view('customer.profile', [
            'availableAssets' => (object) app(AssetManifest::class)->all(),
            'seoHead' => $seo->resolveForRequest('profile', $request)['headHtml'],
            'customer' => $request->user('customer')->load('orders'),
        ]);

        return $response
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    public function update(Request $request): RedirectResponse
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
        $customer->update($data);

        return back()->with('success', 'Profil diperbarui.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $customer = $request->user('customer');
        $data = $request->validate([
            'current_password' => ['required', 'current_password:customer'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);
        $customer->update(['password' => Hash::make($data['password'])]);
        $request->session()->regenerate();

        return back()->with('success', 'Kata sandi diperbarui.');
    }
}
