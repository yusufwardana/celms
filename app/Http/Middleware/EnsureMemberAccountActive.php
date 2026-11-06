<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMemberAccountActive
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->canAccessMemberAccount()) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Keanggotaan tidak aktif. Hubungi pengelola perpustakaan.'], 403);
            }

            return redirect()->route('login')->withErrors(['identifier' => 'Keanggotaan tidak aktif. Hubungi pengelola perpustakaan.']);
        }

        return $next($request);
    }
}
