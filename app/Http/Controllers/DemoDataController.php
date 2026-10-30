<?php

namespace App\Http\Controllers;

use App\Services\Demo\DemoPackageService;
use App\Services\Demo\InvalidPackageException;
use Illuminate\Http\Request;

class DemoDataController extends Controller
{
    public function __construct(private readonly DemoPackageService $service)
    {
    }

    public function index(): \Illuminate\View\View
    {
        return view('system.demo.index');
    }

    public function validatePackage(Request $request): \Illuminate\Http\RedirectResponse
    {
        $request->validate([
            'package' => ['required', 'file', 'mimes:zip', 'max:20480'],
        ]);

        try {
            $payload = $this->service->validate($request->file('package'));

            return back()
                ->with('demo_preview', [
                    'package' => $payload['package'],
                    'version' => $payload['version'],
                    'counts' => $payload['counts'],
                    'media_count' => count($payload['media']),
                ])
                ->with('flash', [
                    'type' => 'success',
                    'message' => 'Package valid. Siap diimpor.',
                ]);
        } catch (InvalidPackageException $e) {
            return back()->with('flash', [
                'type' => 'error',
                'message' => $e->getMessage(),
            ]);
        }
    }

    public function import(Request $request): \Illuminate\Http\RedirectResponse
    {
        $request->validate([
            'package' => ['required', 'file', 'mimes:zip', 'max:20480'],
        ]);

        try {
            $result = $this->service->import($request->file('package'));

            $imported = collect($result['imported'])->map(fn ($c, $k) => "{$k}: {$c}")->implode(', ');
            $skipped = collect($result['skipped'])->map(fn ($c, $k) => "{$k}: {$c}")->implode(', ');

            $message = "Imported: {$imported}.";
            if ($skipped) {
                $message .= " Skipped (sudah ada): {$skipped}.";
            }

            return back()
                ->with('demo_result', $result)
                ->with('flash', [
                    'type' => 'success',
                    'message' => $message,
                ]);
        } catch (InvalidPackageException $e) {
            return back()->with('flash', [
                'type' => 'error',
                'message' => $e->getMessage(),
            ]);
        }
    }
}