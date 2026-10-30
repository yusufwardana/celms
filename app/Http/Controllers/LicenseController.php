<?php

namespace App\Http\Controllers;

use App\Http\Requests\ActivateLicenseRequest;
use App\Models\License;
use App\Services\LicenseService;

class LicenseController extends Controller
{
    protected $licenseService;

    public function __construct(LicenseService $licenseService)
    {
        $this->licenseService = $licenseService;
    }

    public function index()
    {
        $currentLicense = $this->licenseService->checkCurrentLicense();
        $history = License::orderBy('created_at', 'desc')->get();

        return view('system.license.index', compact('currentLicense', 'history'));
    }

    public function activate(ActivateLicenseRequest $request)
    {
        try {
            $this->licenseService->activate(
                $request->license_key,
                $request->nama_sekolah,
                $request->email
            );

            return back()->with('success', 'Lisensi berhasil diaktivasi!');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }
    }
}
