<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A person who has been deactivated is signed out on their next request, on every phone,
 * instead of staying in until their cookie expires. (The gates already refuse an inactive person's actions.)
 */
class EnsureActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson() ? response()->json(['message' => 'Signed out.'], 401) : redirect('/sign-in');
        }

        return $next($request);
    }
}
