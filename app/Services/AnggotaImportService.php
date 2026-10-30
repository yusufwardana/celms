<?php

namespace App\Services;

use App\Data\ImportPreviewResult;
use App\Models\Anggota;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;

class AnggotaImportService
{
    private const REQUIRED_HEADERS = [
        'nomor anggota' => 'nomor_anggota',
        'nama lengkap' => 'nama_lengkap',
        'tipe anggota' => 'tipe_anggota',
        'identitas (nis/nip)' => 'no_identitas',
        'jenis kelamin' => 'jenis_kelamin',
    ];

    private const MEMBER_TYPES = ['siswa', 'guru', 'tendik'];

    private const REQUIRED_HEADER_LABELS = [
        'nomor_anggota' => 'Nomor Anggota',
        'nama_lengkap' => 'Nama Lengkap',
        'tipe_anggota' => 'Tipe Anggota',
        'no_identitas' => 'Identitas (NIS/NIP)',
        'jenis_kelamin' => 'Jenis Kelamin',
    ];

    private const GENDERS = ['L', 'P'];

    private const SEPTEMBER_2026_EXCLUDED_MEMBER_NUMBERS = [
        '163',
        '164',
        '227',
        '263',
        '308',
        '309',
    ];

    public function previewSeptember2026Migration(UploadedFile|string $file): ImportPreviewResult
    {
        return $this->preview($file, self::SEPTEMBER_2026_EXCLUDED_MEMBER_NUMBERS);
    }

    /**
     * @param  array<int, string>  $excludedMemberNumbers
     */
    public function preview(UploadedFile|string $file, array $excludedMemberNumbers = []): ImportPreviewResult
    {
        try {
            $path = $file instanceof UploadedFile ? $file->getRealPath() : $file;
            $workbook = IOFactory::load($path);
            $sheet = $workbook->getActiveSheet();
            foreach ($workbook->getWorksheetIterator() as $worksheet) {
                $candidateHeaders = array_map(
                    fn ($value): string => $this->normalizeHeader($value),
                    $worksheet->rangeToArray('A1:'.$worksheet->getHighestDataColumn().'1', null, true, true, false)[0] ?? [],
                );
                if (array_diff(array_keys(self::REQUIRED_HEADERS), $candidateHeaders) === []) {
                    $sheet = $worksheet;

                    break;
                }
            }
            $rawRows = $sheet->toArray(null, true, true, false);
        } catch (\Throwable $exception) {
            return new ImportPreviewResult([], [], ['File Excel tidak dapat dibaca.']);
        }

        if ($rawRows === []) {
            return new ImportPreviewResult([], [], ['File tidak memiliki data.']);
        }

        $headers = array_map(fn ($value): string => $this->normalizeHeader($value), array_shift($rawRows));
        $mapping = [];
        foreach ($headers as $index => $header) {
            if (isset(self::REQUIRED_HEADERS[$header])) {
                $mapping[self::REQUIRED_HEADERS[$header]] = $index;
            }
        }

        $missing = array_diff(array_keys(self::REQUIRED_HEADER_LABELS), array_keys($mapping));
        if ($missing !== []) {
            $missingLabels = array_map(fn (string $field): string => self::REQUIRED_HEADER_LABELS[$field], $missing);

            return new ImportPreviewResult($headers, [], ['Header wajib hilang: '.implode(', ', $missingLabels).'.']);
        }

        $duplicates = [
            'nomor_anggota' => [],
            'no_identitas' => [],
            'username' => [],
        ];
        $excludedMemberNumbers = array_fill_keys(array_map($this->normalizeValue(...), $excludedMemberNumbers), true);
        $rows = [];
        $excludedRows = [];
        foreach ($rawRows as $offset => $rawRow) {
            $sourceRow = $offset + 2;
            $data = [];
            foreach ($mapping as $field => $index) {
                $data[$field] = $this->normalizeValue($rawRow[$index] ?? '');
            }
            if (collect($data)->every(fn (string $value): bool => $value === '')) {
                continue;
            }

            $memberType = Str::lower($data['tipe_anggota']);
            if ($memberType === 'kepala sekolah') {
                $data['tipe_anggota'] = 'guru';
                $data['intended_role'] = 'kepala_sekolah';
                $memberType = 'guru';
            } elseif (in_array($memberType, self::MEMBER_TYPES, true)) {
                $data['tipe_anggota'] = $memberType;
            }

            if (in_array($data['no_identitas'], ['', '-'], true)) {
                $data['no_identitas'] = null;
            }

            $gender = match (Str::lower($data['jenis_kelamin'])) {
                'laki-laki' => 'L',
                'perempuan' => 'P',
                default => Str::upper($data['jenis_kelamin']),
            };
            $data['jenis_kelamin'] = $gender;

            if (isset($excludedMemberNumbers[$data['nomor_anggota']])) {
                $excludedRows[] = [
                    'source_row' => $sourceRow,
                    'data' => $data,
                    'reason' => 'Dikecualikan dari batch migrasi yang disetujui.',
                ];

                continue;
            }

            $previewErrors = [];
            foreach (['nomor_anggota', 'nama_lengkap', 'tipe_anggota', 'jenis_kelamin'] as $field) {
                if ($data[$field] === '') {
                    $previewErrors[] = $field.' wajib diisi.';
                }
            }
            if ($memberType === 'siswa' && $data['no_identitas'] === null) {
                $previewErrors[] = 'no_identitas wajib diisi.';
            }
            if ($data['tipe_anggota'] !== '' && ! in_array($memberType, self::MEMBER_TYPES, true)) {
                $previewErrors[] = 'tipe_anggota tidak valid.';
            }
            if ($data['jenis_kelamin'] !== '' && ! in_array($gender, self::GENDERS, true)) {
                $previewErrors[] = 'jenis_kelamin tidak valid.';
            }
            foreach (['nomor_anggota', 'no_identitas'] as $uniqueField) {
                $value = $data[$uniqueField];
                if ($value === null || $value === '') {
                    continue;
                }
                if (isset($duplicates[$uniqueField][$value])) {
                    $previewErrors[] = $uniqueField.' duplikat pada baris '.$duplicates[$uniqueField][$value].'.';
                } else {
                    $duplicates[$uniqueField][$value] = $sourceRow;
                    if (Anggota::withTrashed()->where($uniqueField, $value)->exists()) {
                        $previewErrors[] = $uniqueField.' sudah terdaftar.';
                    }
                }
            }

            $username = $this->usernameFor($data);
            if ($username !== null) {
                $data['login_username'] = $username;
                if (isset($duplicates['username'][$username])) {
                    $previewErrors[] = 'username duplikat pada baris '.$duplicates['username'][$username].'.';
                } else {
                    $duplicates['username'][$username] = $sourceRow;
                    if (User::withTrashed()->where('username', $username)->exists()) {
                        $previewErrors[] = 'username sudah digunakan.';
                    }
                }
            }

            $rows[] = [
                'source_row' => $sourceRow,
                'data' => $data,
                'errors' => $previewErrors,
                'valid' => $previewErrors === [],
            ];
        }

        return new ImportPreviewResult($headers, $rows, [], $excludedRows);
    }

    /**
     * @return array{inserted:int, rejected:int, errors:int}
     */
    public function import(ImportPreviewResult $preview): array
    {
        $password = config('app.member_initial_password');
        if (! is_string($password) || $password === '') {
            throw new \InvalidArgumentException('Initial member password is not configured.');
        }

        if (! $preview->isValid()) {
            throw new \InvalidArgumentException('Import preview contains validation errors.');
        }

        $rows = $preview->rows;
        $usernames = [];
        $identityNumbers = [];
        foreach ($rows as $row) {
            $data = $row['data'];
            $username = $this->usernameFor($data);
            if ($username === null) {
                throw new \InvalidArgumentException('Import contains a missing username source identifier.');
            }
            if (isset($usernames[$username])) {
                throw new \InvalidArgumentException('Import contains a duplicate username.');
            }
            $usernames[$username] = true;
            if ($data['no_identitas'] !== null) {
                if (isset($identityNumbers[$data['no_identitas']])) {
                    throw new \InvalidArgumentException('Import contains a duplicate identity number.');
                }
                $identityNumbers[$data['no_identitas']] = true;
            }
            $identityExists = $data['no_identitas'] !== null
                && Anggota::withTrashed()->where('no_identitas', $data['no_identitas'])->exists();
            if (Anggota::withTrashed()->where('nomor_anggota', $data['nomor_anggota'])->exists()
                || $identityExists
                || User::withTrashed()->where('username', $username)->exists()) {
                throw new \InvalidArgumentException('Import contains an existing identifier.');
            }
        }

        return app(DatabaseManager::class)->transaction(function () use ($rows, $password): array {
            $inserted = 0;
            foreach ($rows as $row) {
                $data = $row['data'];
                $username = $this->usernameFor($data);
                if ($username === null) {
                    throw new \InvalidArgumentException('Import contains a missing username source identifier.');
                }
                $user = User::create([
                    'name' => $data['nama_lengkap'],
                    'username' => $username,
                    'email' => null,
                    'password' => Hash::make($password),
                    'must_change_password' => true,
                ]);
                $user->anggota()->create([
                    'nomor_anggota' => $data['nomor_anggota'],
                    'tipe_anggota' => $data['tipe_anggota'],
                    'no_identitas' => $data['no_identitas'],
                    'jenis_kelamin' => strtoupper($data['jenis_kelamin']),
                    'status' => 'aktif',
                    'masa_berlaku_sampai' => now()->addYear()->toDateString(),
                ]);

                $roles = ['anggota', $data['tipe_anggota']];
                if (($data['intended_role'] ?? null) === 'kepala_sekolah') {
                    $roles[] = 'kepala_sekolah';
                }
                foreach (array_unique($roles) as $roleName) {
                    $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
                    if ($role->guard_name !== 'web') {
                        throw new \InvalidArgumentException('Member role guard mismatch.');
                    }
                    $user->assignRole($role);
                }
                $inserted++;
            }

            return ['inserted' => $inserted, 'rejected' => 0, 'errors' => 0];
        });
    }

    private function normalizeHeader(mixed $value): string
    {
        return Str::lower(preg_replace('/\s+/', ' ', trim((string) $value)));
    }

    private function normalizeValue(mixed $value): string
    {
        return preg_replace('/\s+/', ' ', trim((string) $value));
    }

    /**
     * @param  array<string, string|null>  $data
     */
    private function usernameFor(array $data): ?string
    {
        $memberNumber = $data['nomor_anggota'] ?? '';
        $identityNumber = $data['no_identitas'] ?? '';

        if (($data['intended_role'] ?? null) === 'kepala_sekolah') {
            return $memberNumber !== '' ? 'KS-'.$memberNumber : null;
        }

        return match ($data['tipe_anggota'] ?? '') {
            'siswa' => $identityNumber !== '' ? $identityNumber : null,
            'guru' => $memberNumber !== '' ? 'G-'.$memberNumber : null,
            'tendik' => $memberNumber !== '' ? 'T-'.$memberNumber : null,
            default => null,
        };
    }
}
