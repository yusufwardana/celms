<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckIfInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        // SATU canonical marker: storage/.installed. MARKER ADA = INSTALLED,
        // MARKER TIDAK ADA = NOT INSTALLED. Tidak membaca marker legacy
        // (storage/app/installed) lagi — marker lama ditinggalkan agar tidak
        // ada dua sumber kebenaran yang bisa bertentangan.
        $installed = file_exists(config('installer.marker_path', storage_path('.installed')));

        // Jika aplikasi BELUM di-install dan user mencoba akses rute SELAIN installer
        if (! $installed) {
            // Bypass jika mengakses rute installer, API, atau asset
            if (! $request->is('install*') && ! $request->is('api/*') && ! $request->ajax()) {
                return redirect()->route('installer.welcome');
            }
        }

        return $next($request);
    }
}
