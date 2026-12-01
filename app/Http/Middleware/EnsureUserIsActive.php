<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * A staff member deactivated by the Owner is signed out on their next
 * request instead of keeping access until the session expires.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $message = 'Akun Anda dinonaktifkan. Hubungi Owner/Admin.';

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $message], 401)
                : redirect()->route('login')->withErrors(['email' => $message]);
        }

        return $next($request);
    }
}
