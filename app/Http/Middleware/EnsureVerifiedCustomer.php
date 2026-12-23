<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accounts that have not completed OTP verification cannot reach protected
 * customer features. Admin guard is untouched.
 */
class EnsureVerifiedCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        $customer = $request->user('customer');

        if ($customer instanceof Customer && ! $customer->hasVerifiedEmail()) {
            $message = 'Email Anda belum diverifikasi. Silakan selesaikan verifikasi terlebih dahulu.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 403);
            }

            return redirect()
                ->route('customer.verify.show')
                ->withErrors(['email' => $message]);
        }

        return $next($request);
    }
}
