<?php

namespace App\Http\Controllers;

use App\Services\LandingPageDataService;
use Illuminate\Http\Request;

/**
 * Landing Page publik.
 *
 * Halaman ini dapat diakses oleh SEMUA pengunjung (guest maupun user yang
 * sudah login dari role apa pun). Tidak menggunakan middleware `guest`, dan
 * tidak melakukan redirect otomatis ke dashboard walaupun user sudah login.
 */
class LandingController extends Controller
{
    public function __invoke(Request $request, LandingPageDataService $landingPageDataService)
    {
        return view('landing', $landingPageDataService->getForRequest($request));
    }
}
