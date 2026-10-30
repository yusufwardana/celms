<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckAdministrasiViewPermission
{
    /**
     * @var array<string, string>
     */
    private const CATEGORY_PERMISSIONS = [
        'sop' => 'administrasi.sop.view',
        'tata_tertib' => 'administrasi.tata_tertib.view',
        'struktur_organisasi' => 'administrasi.struktur.view',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $kategori = (string) $request->route('kategori');
        $categoryPermission = self::CATEGORY_PERMISSIONS[$kategori] ?? null;

        abort_if($user === null, 403, 'Anda tidak memiliki hak akses.');

        if (($categoryPermission !== null && $user->can($categoryPermission)) || $user->can('administrasi.view')) {
            return $next($request);
        }

        abort(403, 'Anda tidak memiliki hak akses.');
    }
}
