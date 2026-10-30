<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DenyHeadmasterMutations
{
    public function handle(Request $request, Closure $next): Response
    {
        $routeName = $request->route()?->getName();
        $allowedMutations = ['logout', 'notifications.markAllRead', 'notifications.read'];

        if ($request->user()?->hasRole('kepala_sekolah')
            && ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)
            && ! in_array($routeName, $allowedMutations, true)) {
            abort(403, 'Kepala Sekolah hanya memiliki akses baca.');
        }

        return $next($request);
    }
}
