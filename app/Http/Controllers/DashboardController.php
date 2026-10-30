<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use App\Services\LoanNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardService $dashboardService,
        private readonly LoanNotificationService $loanNotificationService,
    ) {}

    public function index()
    {
        $user = request()->user();

        if (! $user->can('sirkulasi.peminjaman.view')) {
            $this->loanNotificationService->syncForUser($user);

            return view('dashboard.student', [
                'stats' => $this->dashboardService->getMemberStatCards($user),
            ]);
        }

        $stats = $this->dashboardService->getStatCards();
        $currentYear = (int) now()->year;
        $peminjamanChart = $this->dashboardService->getPeminjamanChart($currentYear);
        $availableYears = $this->dashboardService->getAvailableYears();
        $pengunjung = $this->dashboardService->getPengunjungHariIni();
        $peminjamanTerbaru = $this->dashboardService->getPeminjamanTerbaru();
        $aktivitasTerbaru = $this->dashboardService->getAktivitasTerbaru();

        return view('dashboard', compact(
            'stats',
            'currentYear',
            'peminjamanChart',
            'availableYears',
            'pengunjung',
            'peminjamanTerbaru',
            'aktivitasTerbaru'
        ));
    }

    public function chartData(Request $request): JsonResponse
    {
        $year = (int) $request->input('year', now()->year);
        $data = $this->dashboardService->getPeminjamanChart($year);

        return response()->json(['data' => $data]);
    }
}
