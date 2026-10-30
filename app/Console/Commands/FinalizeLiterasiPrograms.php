<?php

namespace App\Console\Commands;

use App\Models\ProgramLiterasi;
use Carbon\Carbon;
use Illuminate\Console\Command;

class FinalizeLiterasiPrograms extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'gls:finalize-programs';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Finalisasi program GLS yang telah melewati periode';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $programs = ProgramLiterasi::with('peserta.logBacaan')
            ->where('status', 'aktif')
            ->whereDate('periode_selesai', '<', Carbon::today())
            ->get();

        foreach ($programs as $program) {
            foreach ($program->peserta as $peserta) {
                $approved = $peserta->logBacaan->where('status_verifikasi', 'disetujui')->count();
                $peserta->forceFill([
                    'jumlah_baca_disetujui' => $approved,
                    'status' => $approved >= $program->target_baca ? 'lulus' : 'gagal',
                ])->save();
            }

            $program->update(['status' => 'selesai']);
        }

        $this->info("Finalisasi {$programs->count()} program GLS.");

        return self::SUCCESS;
    }
}
