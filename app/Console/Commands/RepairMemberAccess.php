<?php

namespace App\Console\Commands;

use App\Models\Anggota;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class RepairMemberAccess extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'members:repair-access {--apply : Tambahkan role yang belum lengkap}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Periksa hubungan akun anggota dan lengkapi role tanpa mengubah identitas';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $missing = [];
        $changed = 0;
        DB::transaction(function () use (&$missing, &$changed): void {
            foreach (Anggota::with('user')->get() as $member) {
                if (! $member->user) {
                    $missing[] = $member->id;

                    continue;
                }
                foreach (['anggota', $member->tipe_anggota] as $name) {
                    if (! $member->user->hasRole($name)) {
                        $changed++;
                        if ($this->option('apply')) {
                            $member->user->assignRole(Role::findOrCreate($name, 'web'));
                        }
                    }
                }
            }
        });
        $this->info(($this->option('apply') ? 'Role ditambahkan: ' : 'Role perlu ditambahkan: ').$changed);
        $this->line('Anggota tanpa akun: '.count($missing).(count($missing) ? ' (ID: '.implode(', ', $missing).')' : ''));
        if ($missing) {
            $this->warn('Pulihkan melalui Edit Anggota dengan nama serta kredensial yang telah diverifikasi.');
        }

        return self::SUCCESS;
    }
}
