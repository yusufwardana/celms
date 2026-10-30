<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use JsonException;

class AuditMemberRoles extends Command
{
    protected $signature = 'devlib:audit-member-roles
        {--json : Tampilkan laporan sebagai JSON}
        {--output= : Simpan laporan JSON ke file baru}
        {--force : Izinkan menimpa file output yang sudah ada}';

    protected $description = 'Audit read-only pemetaan role legacy ke role anggota';

    public function handle(): int
    {
        $report = $this->buildReport();
        $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        if ($output = $this->option('output')) {
            if (is_file($output) && ! $this->option('force')) {
                $this->error('File output sudah ada. Gunakan --force untuk menimpanya.');

                return self::FAILURE;
            }

            $directory = dirname($output);
            if (! is_dir($directory)) {
                mkdir($directory, 0750, true);
            }

            file_put_contents($output, $json.PHP_EOL, LOCK_EX);
        }

        if ($this->option('json')) {
            $this->line($json);
        } else {
            $this->renderSummary($report);
        }

        return $report['summary']['manual_review'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return array<string,mixed>
     *
     * @throws JsonException
     */
    private function buildReport(): array
    {
        $legacyNames = ['siswa', 'guru', 'tendik'];
        $legacyUsers = DB::table('model_has_roles as mhr')
            ->join('roles', 'roles.id', '=', 'mhr.role_id')
            ->where('mhr.model_type', 'App\\Models\\User')
            ->whereIn('roles.name', $legacyNames)
            ->select('mhr.model_id as user_id', 'roles.name as role_name')
            ->get();
        $profiles = DB::table('anggota')->whereNotNull('user_id')->get(['user_id', 'tipe_anggota']);
        $profileByUser = $profiles->keyBy('user_id');
        $roleNamesByUser = DB::table('model_has_roles as mhr')
            ->join('roles', 'roles.id', '=', 'mhr.role_id')
            ->where('mhr.model_type', 'App\\Models\\User')
            ->get(['mhr.model_id as user_id', 'roles.name'])
            ->groupBy('user_id')
            ->map(fn ($roles) => $roles->pluck('name')->values()->all());
        $directPermissionUserIds = DB::table('model_has_permissions')
            ->where('model_type', 'App\\Models\\User')
            ->distinct()
            ->pluck('model_id')
            ->flip();

        $candidates = [];
        $manualReview = [];
        foreach ($legacyUsers->groupBy('user_id') as $userId => $assignments) {
            $legacyRoleNames = $assignments->pluck('role_name')->values()->all();
            $profile = $profileByUser->get($userId);
            $roles = $roleNamesByUser->get($userId, []);
            $reasons = [];

            if ($profile === null) {
                $reasons[] = 'User legacy tidak memiliki profil anggota.';
            }
            $mismatched = $profile !== null && ! in_array($profile->tipe_anggota, $legacyRoleNames, true);
            if ($mismatched) {
                $reasons[] = 'Role legacy tidak sesuai dengan tipe_anggota.';
            }

            $operationalRoles = array_values(array_intersect($roles, [
                'pustakawan',
                'kepala_perpustakaan',
                'kepala_sekolah',
                'super_admin',
            ]));
            $hasDirectPermissions = isset($directPermissionUserIds[$userId]);
            $isTendikOperational = in_array('tendik', $legacyRoleNames, true)
                && ($operationalRoles !== [] || $hasDirectPermissions);

            if ($isTendikOperational) {
                $reasons[] = 'Tendik memiliki akses operasional dan harus diklasifikasikan.';
            }

            $record = [
                'user_id' => (int) $userId,
                'legacy_roles' => $legacyRoleNames,
                'current_roles' => $roles,
                'member_type' => $profile?->tipe_anggota,
                'operational_roles' => $operationalRoles,
                'has_direct_permissions' => $hasDirectPermissions,
                'projected_roles' => array_values(array_unique(array_merge(
                    array_diff($roles, $legacyRoleNames),
                    ['anggota'],
                ))),
                'reasons' => $reasons,
            ];

            if ($reasons === []) {
                $candidates[] = $record;
            } else {
                $manualReview[] = $record;
            }
        }

        $withoutProfile = DB::table('users')
            ->leftJoin('anggota', 'anggota.user_id', '=', 'users.id')
            ->whereNull('anggota.id')
            ->whereNull('users.deleted_at')
            ->count();
        $legacyWithoutProfile = count(array_filter($manualReview, fn ($record) => in_array(
            'User legacy tidak memiliki profil anggota.',
            $record['reasons'],
            true
        )));
        $membersWithoutUser = DB::table('anggota')
            ->whereNull('user_id')
            ->whereNull('deleted_at')
            ->count();
        $multiRoleUsers = $roleNamesByUser->filter(fn ($roles) => count($roles) > 1)->count();
        $existingMemberRoleUsers = $roleNamesByUser->filter(fn ($roles) => in_array('anggota', $roles, true))->count();

        return [
            'meta' => [
                'command' => $this->getName(),
                'database' => DB::getDatabaseName(),
                'read_only' => true,
            ],
            'summary' => [
                'total_users' => DB::table('users')->whereNull('deleted_at')->count(),
                'total_member_profiles' => DB::table('anggota')->whereNull('deleted_at')->count(),
                'legacy_siswa' => $legacyUsers->where('role_name', 'siswa')->pluck('user_id')->unique()->count(),
                'legacy_guru' => $legacyUsers->where('role_name', 'guru')->pluck('user_id')->unique()->count(),
                'legacy_tendik' => $legacyUsers->where('role_name', 'tendik')->pluck('user_id')->unique()->count(),
                'migration_candidates' => count($candidates),
                'without_member_profile' => $withoutProfile,
                'legacy_without_member_profile' => $legacyWithoutProfile,
                'members_without_user' => $membersWithoutUser,
                'multi_role_users' => $multiRoleUsers,
                'tendik_with_operational_access' => count(array_filter($manualReview, fn ($record) => in_array('tendik', $record['legacy_roles'], true) && $record['operational_roles'] !== [] || ($record['member_type'] === 'tendik' && $record['has_direct_permissions']))),
                'users_with_direct_permissions' => $directPermissionUserIds->count(),
                'users_with_anggota_role' => $existingMemberRoleUsers,
                'manual_review' => count($manualReview),
            ],
            'migration' => [
                'safe_records' => $candidates,
                'manual_review_records' => $manualReview,
                'policy' => 'Tambahkan anggota, cabut hanya role legacy yang sesuai, pertahankan role operasional.',
            ],
        ];
    }

    /**
     * @param  array<string,mixed>  $report
     */
    private function renderSummary(array $report): void
    {
        $this->table(
            ['Metric', 'Value'],
            collect($report['summary'])->map(fn ($value, $key) => [$key, is_scalar($value) ? $value : json_encode($value)])->all()
        );
        $this->line('Database: '.$report['meta']['database'].' (read-only)');
    }
}
