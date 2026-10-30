<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class RedirectIfInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        // Jika aplikasi SUDAH di-install, blokir akses installer sepenuhnya.
        // SATU canonical marker: storage/.installed. Tidak lagi cek
        // User::exists() — itu membuat installer bergantung pada DB (role,
        // permission, tabel users) untuk fresh install, dan bisa salah blokir
        // saat DB aplikasi belum dibuat.
        if (file_exists(config('installer.marker_path', storage_path('.installed')))) {
            return redirect()->guest(route('login'));
        }

        if (! $request->session()->has('installer.session_token')) {
            $request->session()->put('installer.session_token', (string) Str::uuid());
        }

        return $next($request);
    }
}
