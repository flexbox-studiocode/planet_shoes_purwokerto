<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        $customer = $request->user('customer');

        if ($customer instanceof Customer && ! $customer->is_active) {
            Auth::guard('customer')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Akun pelanggan tidak aktif.'], 403);
            }

            return redirect()
                ->route('customer.login')
                ->withErrors(['email' => 'Akun ini sedang dinonaktifkan. Hubungi toko untuk bantuan.']);
        }

        return $next($request);
    }
}
