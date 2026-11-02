<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Services\SystemUpdateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SystemUpdateController extends Controller
{
    public function __construct(private SystemUpdateService $service) {}

    public function index()
    {
        return view('system.updates.index', [
            'currentVersion' => $this->service->currentVersion(),
            'history' => $this->service->history(15),
        ]);
    }

    public function uploadPost(Request $request)
    {
        $request->validate([
            'package' => ['required', 'file', 'mimes:zip'],
        ]);

        $file = $request->file('package');
        $stored = $file->store('updates', 'local');

        try {
            $preview = $this->service->preview(Storage::disk('local')->path($stored));

            Session::put('system_update_preview', $preview);
            Session::put('system_update_package', $stored);

            return redirect()->route('system.update.preview');
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([
                'package' => $e instanceof \RuntimeException
                    ? $e->getMessage()
                    : 'Paket update tidak dapat diverifikasi.',
            ]);
        }
    }

    public function preview()
    {
        $preview = Session::get('system_update_preview');

        if (! $preview) {
            return redirect()->route('system.update')->with('error', 'Tidak ada paket update untuk di-preview.');
        }

        return view('system.updates.preview', compact('preview'));
    }

    public function install()
    {
        if (! auth()->user()->hasPermissionTo('sistem.update.manage')) {
            abort(403);
        }

        $stored = Session::pull('system_update_package');
        $preview = Session::pull('system_update_preview');

        if (! $stored || ! $preview) {
            return redirect()->route('system.update')->with('error', 'Paket update tidak ditemukan. Silakan unggah ulang.');
        }

        try {
            $update = $this->service->install(auth()->user(), Storage::disk('local')->path($stored), $preview['package_sha256'] ?? null);

            return redirect()->route('system.update')
                ->with('success', 'Update berhasil dipasang.');
        } catch (\Throwable $e) {
            return redirect()->route('system.update')->withErrors([
                'update' => $e instanceof \RuntimeException
                    ? $e->getMessage()
                    : 'Update gagal. Periksa log server untuk diagnosis.',
            ]);
        }
    }

    public function history()
    {
        return view('system.updates.history', [
            'history' => $this->service->history(20),
        ]);
    }

    public function show(int $id)
    {
        return view('system.updates.detail', [
            'update' => $this->service->show($id),
        ]);
    }
}
