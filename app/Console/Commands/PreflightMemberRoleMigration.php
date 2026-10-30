<?php

namespace App\Console\Commands;

use App\Services\MemberRolePreflightService;
use Illuminate\Console\Command;

class PreflightMemberRoleMigration extends Command
{
    protected $signature = 'devlib:preflight-member-role-migration
        {--database=devlib : Nama database target yang diharapkan}
        {--backup-confirmed : Operator telah memverifikasi backup}
        {--audit-report= : Path audit report yang harus sudah ada}
        {--runtime-report= : Path report scanner runtime yang harus bersih}';

    protected $description = 'Validasi keselamatan sebelum migration role anggota';

    public function handle(MemberRolePreflightService $service): int
    {
        $report = $service->inspect(
            (string) $this->option('database'),
            (bool) $this->option('backup-confirmed'),
            $this->option('audit-report') ?: null,
            $this->option('runtime-report') ?: null,
        );

        if ($report['ready']) {
            $this->info('Pre-flight lulus. Migration masih belum dijalankan.');

            return self::SUCCESS;
        }

        foreach ($report['reasons'] as $reason) {
            $this->error($reason);
        }

        return self::FAILURE;
    }
}
