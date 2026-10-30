<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class MemberRolePreflightService
{
    /**
     * @return array{ready:bool,checks:array<string,bool>,reasons:array<int,string>}
     */
    public function inspect(string $expectedDatabase, bool $backupConfirmed, ?string $auditReportPath, ?string $runtimeReportPath = null): array
    {
        $auditReportExists = $auditReportPath !== null && is_file($auditReportPath);
        $runtimeReportExists = $runtimeReportPath !== null && is_file($runtimeReportPath);
        $auditReportValid = false;
        $auditHasNoConflicts = false;
        $runtimeReportValid = false;
        if ($auditReportExists) {
            $audit = json_decode((string) file_get_contents($auditReportPath), true);
            $auditReportValid = is_array($audit) && ($audit['meta']['read_only'] ?? false) === true;
            $auditHasNoConflicts = $auditReportValid && ($audit['summary']['manual_review'] ?? 1) === 0;
        }
        if ($runtimeReportExists) {
            $runtime = json_decode((string) file_get_contents($runtimeReportPath), true);
            $runtimeReportValid = is_array($runtime)
                && ($runtime['meta']['read_only'] ?? false) === true
                && ($runtime['summary']['authorization_legacy'] ?? 1) === 0;
        }

        $checks = [
            'database_matches' => DB::getDatabaseName() === $expectedDatabase,
            'super_admin_exists' => DB::table('model_has_roles as mhr')
                ->join('roles', 'roles.id', '=', 'mhr.role_id')
                ->where('roles.name', 'super_admin')
                ->where('mhr.model_type', 'App\\Models\\User')
                ->exists(),
            'backup_confirmed' => $backupConfirmed,
            'audit_report_exists' => $auditReportExists,
            'audit_report_valid' => $auditReportValid,
            'audit_has_no_conflicts' => $auditHasNoConflicts,
            'runtime_report_valid' => $runtimeReportValid,
        ];
        $reasons = [];

        if (! $checks['database_matches']) {
            $reasons[] = 'Database target tidak sesuai dengan database yang diharapkan.';
        }
        if (! $checks['super_admin_exists']) {
            $reasons[] = 'Tidak ada super_admin aktif.';
        }
        if (! $checks['backup_confirmed']) {
            $reasons[] = 'Konfirmasi backup operator belum diberikan.';
        }
        if (! $checks['audit_report_exists']) {
            $reasons[] = 'Audit report belum tersedia.';
        }
        if (! $checks['audit_report_valid']) {
            $reasons[] = 'Audit report tidak valid atau bukan laporan read-only.';
        }
        if (! $checks['audit_has_no_conflicts']) {
            $reasons[] = 'Audit report memiliki konflik yang memerlukan review manual.';
        }
        if (! $checks['runtime_report_valid']) {
            $reasons[] = 'Scanner runtime menemukan authorization role legacy atau report tidak valid.';
        }

        return [
            'ready' => $reasons === [],
            'checks' => $checks,
            'reasons' => $reasons,
        ];
    }
}
