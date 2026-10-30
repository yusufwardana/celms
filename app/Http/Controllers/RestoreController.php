<?php

namespace App\Http\Controllers;

use App\Models\Backup;
use App\Services\RestoreService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class RestoreController extends Controller
{
    public function __construct(private readonly RestoreService $restoreService) {}

    public function index(): View
    {
        $backups = $this->restoreService->listAvailableBackups();
        $validations = $backups->mapWithKeys(fn (Backup $backup): array => [$backup->id => $this->restoreService->validateBackup($backup)]);

        return view('system.restore.index', compact('backups', 'validations'));
    }

    public function restore(int $id): RedirectResponse
    {
        try {
            $this->restoreService->restore(Backup::query()->whereKey($id)->where('tipe', 'database')->firstOrFail());

            return back()->with('success', 'Database berhasil dipulihkan dari backup.');
        } catch (\Throwable) {
            return back()->with('error', 'Restore gagal. Periksa validitas file backup dan log aplikasi.');
        }
    }
}
