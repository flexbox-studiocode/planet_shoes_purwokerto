<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next, string $ability = 'dashboard'): Response
    {
        $user = $request->user('web');

        if (! $user || ! $user instanceof User) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Unauthenticated.'], 401)
                : redirect()->guest(route('admin.login'));
        }

        if (! $user->canManage($ability)) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Akses terbatas.'], 403)
                : response()->view('admin.denied', [], 403);
        }

        return $next($request);
    }
}
