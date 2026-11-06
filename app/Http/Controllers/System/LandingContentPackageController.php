<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Services\LandingContentPackage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class LandingContentPackageController extends Controller
{
    public function index(): View
    {
        return view('system.landing-package.index', ['preview' => session('landing_content_preview')]);
    }

    public function preview(Request $request, LandingContentPackage $service): RedirectResponse
    {
        $request->validate(['package' => ['required', 'file', 'mimes:zip', 'max:51200']]);
        $token = Str::random(64);
        $path = $request->file('package')->storeAs('landing-content-imports', $token.'.zip', 'local');
        if (! is_string($path) || $path === '') {
            return back()->withErrors(['package' => 'Paket tidak dapat disimpan. Periksa kapasitas dan izin storage.']);
        }
        try {
            $preview = $service->preview(Storage::disk('local')->path($path));
            $previous = session('landing_content_preview.path');
            if ($previous) {
                Storage::disk('local')->delete($previous);
            }
            session(['landing_content_preview' => array_merge($preview, ['path' => $path, 'token' => $token, 'sha256' => hash_file('sha256', Storage::disk('local')->path($path)), 'expires_at' => time() + 1800])]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);

            return back()->withErrors(['package' => $exception->getMessage()]);
        }

        return redirect()->route('system.landing-package.index');
    }

    public function apply(Request $request, LandingContentPackage $service): RedirectResponse
    {
        $request->validate(['token' => ['required', 'string', 'size:64']]);
        $preview = session('landing_content_preview');
        if (! is_array($preview) || ! hash_equals($preview['token'], $request->string('token')->toString()) || $preview['expires_at'] < time()) {
            return back()->withErrors(['package' => 'Preview tidak tersedia atau kedaluwarsa. Unggah ulang paket.']);
        }
        $path = Storage::disk('local')->path($preview['path']);
        try {
            if (! is_file($path) || ! hash_equals($preview['sha256'], hash_file('sha256', $path))) {
                throw new \RuntimeException('Paket berubah atau tidak tersedia. Unggah ulang paket.');
            }
            $result = $service->apply($path, $preview['target_digest']);
            session()->forget('landing_content_preview');
            Storage::disk('local')->delete($preview['path']);

            return redirect()->route('system.landing-package.index')->with('landing_content_result', $result);
        } catch (Throwable $exception) {
            return back()->withErrors(['package' => $exception->getMessage()]);
        }
    }
}
