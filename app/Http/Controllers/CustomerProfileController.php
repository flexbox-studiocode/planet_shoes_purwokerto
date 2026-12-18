<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class CustomerProfileController extends Controller
{
    public function show(Request $request): View
    {
        return view('customer.profile', ['customer' => $request->user('customer')->load('orders')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $customer = $request->user('customer');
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

        return back()->with('success', 'Kata sandi diperbarui.');
    }
}
