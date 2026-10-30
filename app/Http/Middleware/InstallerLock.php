<?php

namespace App\Http\Middleware;

use App\Services\InstallerService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class InstallerLock
{
    public function __construct(private InstallerService $installerService) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->installerService->withInstallationLock(
            fn (): Response => $next($request),
            $request->session()->get('installer.session_token'),
        );
    }
}
