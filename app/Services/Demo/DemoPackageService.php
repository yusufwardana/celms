<?php

namespace App\Services\Demo;

use App\Models\Anggota;
use App\Models\Buku;
use App\Models\Denda;
use App\Models\DetailPeminjaman;
use App\Models\DokumenAdministrasi;
use App\Models\Eksemplar;
use App\Models\Inventaris;
use App\Models\Kategori;
use App\Models\LandingContent;
use App\Models\LandingMenu;
use App\Models\MediaAsset;
use App\Models\Peminjaman;
use App\Models\Penerbit;
use App\Models\Penulis;
use App\Models\PesertaLiterasi;
use App\Models\ProgramLiterasi;
use App\Models\RakLokasi;
use App\Models\Reservasi;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use ZipArchive;

/**
 * Validasi & import package demo data.
 *
 * Keamanan:
 *  - ZIP dipindai untuk path traversal, ekstensi berbahaya, dan batas ukuran.
 *  - Import dalam satu transaksi; satu baris gagal => rollback penuh.
 *  - Baris non-demo tidak pernah disentuh atau dihapus.
 */
class DemoPackageService
{
    public const MAX_ZIP_SIZE = 20 * 1024 * 1024;

    /** @var array<string, string> */
    private const MODELS = [
        'users' => User::class,
        'anggota' => Anggota::class,
        'kategori' => Kategori::class,
        'rak_lokasi' => RakLokasi::class,
        'penulis' => Penulis::class,
        'penerbit' => Penerbit::class,
        'buku' => Buku::class,
        'eksemplar' => Eksemplar::class,
        'inventaris' => Inventaris::class,
        'peminjaman' => Peminjaman::class,
        'detail_peminjaman' => DetailPeminjaman::class,
        'denda' => Denda::class,
        'reservasi' => Reservasi::class,
        'landing_contents' => LandingContent::class,
        'landing_menus' => LandingMenu::class,
        'dokumen_administrasi' => DokumenAdministrasi::class,
        'program_literasi' => ProgramLiterasi::class,
        'peserta_literasi' => PesertaLiterasi::class,
        'visits' => Visit::class,
        'media_assets' => MediaAsset::class,
    ];

    private const UNSAFE_EXTENSIONS = ['php', 'phar', 'phtml', 'php3', 'php4', 'php5', 'pht', 'sh', 'exe', 'bat', 'cmd'];

    /** Urutan import mengikuti dependency FK. */
    public const IMPORT_ORDER = [
        'kategori', 'rak_lokasi', 'penulis', 'penerbit',
        'buku', 'eksemplar', 'inventaris',
        'users', 'anggota',
        'peminjaman', 'detail_peminjaman', 'denda', 'reservasi',
        'landing_contents', 'landing_menus',
        'dokumen_administrasi', 'program_literasi', 'peserta_literasi',
        'visits', 'media_assets',
    ];

    /**
     * Validasi package tanpa mengimpor. Dipakai untuk preview UI.
     *
     * @return array{package: string, version: string, data: array, media: array, counts: array}
     */
    public function validate(UploadedFile $file): array
    {
        $payload = $this->extractAndValidate($file);
        $payload['counts'] = array_map('count', $payload['data']);

        return $payload;
    }

    /**
     * Import package demo (idempotent: import ulang tidak menggandakan).
     *
     * @return array{ok: bool, message: string, imported: array, skipped: array, manifest: array}
     */
    public function import(UploadedFile $file): array
    {
        $payload = $this->extractAndValidate($file);

        return DB::transaction(function () use ($payload) {
            $imported = [];
            $skipped = [];
            $source = $payload['package'];

            foreach (self::IMPORT_ORDER as $entity) {
                $model = self::MODELS[$entity] ?? null;

                if (! $model || empty($payload['data'][$entity])) {
                    continue;
                }

                foreach ($payload['data'][$entity] as $row) {
                    $demoId = $row['demo_id'] ?? null;
                    $password = $row['password'] ?? null;
                    unset($row['demo_id'], $row['skip'], $row['demo_password']);
                    unset($row['password']);

                    if ($entity === 'users' && $password) {
                        // Hash ulang hanya jika belum bcrypt (package lama may store plain).
                        $row['password'] = password_get_info($password)['algo']
                            ? $password
                            : bcrypt($password);
                    }

                    if ($demoId !== null && $model::query()->where('demo_id', $demoId)->exists()) {
                        $skipped[$entity] = ($skipped[$entity] ?? 0) + 1;
                        continue;
                    }

                    [$row, $relations] = $this->resolveRelations($entity, $row);

                    // forceFill: demo_id/demo_source bukan fillable di seluruh model.
                    $record = $model::query()->forceCreate(array_merge($row, [
                        'demo_id' => $demoId,
                        'demo_source' => $source,
                    ]));

                    $this->attachRelations($entity, $record, $relations);

                    $imported[$entity] = ($imported[$entity] ?? 0) + 1;
                }
            }

            return [
                'ok' => true,
                'message' => 'Demo data berhasil diimpor.',
                'imported' => $imported,
                'skipped' => $skipped,
                'manifest' => $payload,
            ];
        });
    }

    private function resolveRelations(string $entity, array $row): array
    {
        $relations = [];

        switch ($entity) {
            case 'buku':
                $row['rak_lokasi_id'] = $this->findId(RakLokasi::class, $row['rak_lokasi_demo_id'] ?? null);
                $relations['kategori_demo_ids'] = $row['kategori_demo_ids'] ?? [];
                unset($row['kategori_demo_ids'], $row['rak_lokasi_demo_id']);
                break;

            case 'eksemplar':
                $row['buku_id'] = $this->findId(Buku::class, $row['buku_demo_id'] ?? null);
                unset($row['buku_demo_id']);
                break;

            case 'users':
                $relations['roles'] = $row['roles'] ?? [];
                unset($row['roles']);
                break;

            case 'anggota':
                $row['user_id'] = $this->findId(User::class, $row['user_demo_id'] ?? null);
                unset($row['user_demo_id']);
                break;

            case 'peminjaman':
                $row['anggota_id'] = $this->findId(Anggota::class, $row['anggota_demo_id'] ?? null);
                $row['requested_by'] = $this->findId(User::class, $row['requested_by_demo_id'] ?? null);
                $row['processed_by'] = $this->findId(User::class, $row['processed_by_demo_id'] ?? null);
                unset($row['anggota_demo_id'], $row['user_demo_id'], $row['requested_by_demo_id'], $row['processed_by_demo_id']);
                break;

            case 'detail_peminjaman':
                $row['peminjaman_id'] = $this->findId(Peminjaman::class, $row['peminjaman_demo_id'] ?? null);
                $row['eksemplar_id'] = $this->findId(Eksemplar::class, $row['eksemplar_demo_id'] ?? null);
                unset($row['peminjaman_demo_id'], $row['eksemplar_demo_id']);
                break;

            case 'denda':
                $row['detail_peminjaman_id'] = $this->findId(DetailPeminjaman::class, $row['detail_peminjaman_demo_id'] ?? null);
                $row['anggota_id'] = $this->findId(Anggota::class, $row['anggota_demo_id'] ?? null);
                $row['user_id'] = $this->findId(User::class, $row['user_demo_id'] ?? null);
                unset($row['detail_peminjaman_demo_id'], $row['user_demo_id'], $row['anggota_demo_id']);
                break;

            case 'reservasi':
                $row['anggota_id'] = $this->findId(Anggota::class, $row['anggota_demo_id'] ?? null);
                $row['buku_id'] = $this->findId(Buku::class, $row['buku_demo_id'] ?? null);
                unset($row['anggota_demo_id'], $row['buku_demo_id']);
                break;

            case 'dokumen_administrasi':
                $row['user_id'] = $this->findId(User::class, $row['user_demo_id'] ?? null);
                unset($row['user_demo_id']);
                break;

            case 'peserta_literasi':
                $row['program_literasi_id'] = $this->findId(ProgramLiterasi::class, $row['program_demo_id'] ?? null);
                $row['anggota_id'] = $this->findId(Anggota::class, $row['anggota_demo_id'] ?? null);
                unset($row['program_demo_id'], $row['anggota_demo_id']);
                break;
        }

        return [$row, $relations];
    }

    private function attachRelations(string $entity, $record, array $relations): void
    {
        switch ($entity) {
            case 'buku':
                $kategoriIds = Kategori::query()
                    ->whereIn('demo_id', $relations['kategori_demo_ids'])
                    ->pluck('id');
                $record->kategori()->sync($kategoriIds);
                break;

            case 'users':
                foreach ($relations['roles'] as $role) {
                    if (Role::query()->where('name', $role)->exists()) {
                        $record->assignRole($role);
                    }
                }
                break;
        }
    }

    private function findId(string $model, ?string $demoId): ?int
    {
        if (! $demoId) {
            return null;
        }

        $id = $model::query()->where('demo_id', $demoId)->value('id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * Buka ZIP, validasi manifest, JSON, dan keamanan entri.
     *
     * @return array{package: string, version: string, data: array, media: array}
     */
    private function extractAndValidate(UploadedFile $file): array
    {
        if ($file->getSize() > self::MAX_ZIP_SIZE) {
            throw new InvalidPackageException('Ukuran ZIP melebihi batas 20 MB.');
        }

        if (strtolower($file->getClientOriginalExtension()) !== 'zip') {
            throw new InvalidPackageException('File harus berformat ZIP.');
        }

        $zip = new ZipArchive;

        if ($zip->open($file->getRealPath()) !== true) {
            throw new InvalidPackageException('ZIP tidak dapat dibuka atau korup.');
        }

        try {
            if ($zip->locateName('manifest.json') === false) {
                throw new InvalidPackageException('manifest.json tidak ditemukan di root ZIP.');
            }

            $manifest = json_decode($zip->getFromName('manifest.json'), true);

            if (! is_array($manifest) || ! isset($manifest['package'], $manifest['application'], $manifest['format_version'])) {
                throw new InvalidPackageException('manifest.json tidak valid atau tidak lengkap.');
            }

            if ($manifest['application'] !== 'SMANGUNLIB') {
                throw new InvalidPackageException('Package bukan untuk aplikasi SMANGUNLIB.');
            }

            $manifest['package'] = (string) preg_replace('/[^a-zA-Z0-9_\-\.]/', '', $manifest['package']);

            $data = [];

            foreach (array_keys(self::MODELS) as $entity) {
                $path = "data/{$entity}.json";

                if ($zip->locateName($path) === false) {
                    continue;
                }

                $rows = json_decode($zip->getFromName($path), true);

                if (! is_array($rows)) {
                    throw new InvalidPackageException("data/{$entity}.json bukan JSON valid.");
                }

                $data[$entity] = $rows;
            }

            $media = [];
            $totalSize = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);

                if (! str_starts_with($name, 'media/')) {
                    continue;
                }

                if ($this->isUnsafeName($name) || $this->isUnsafeExtension(pathinfo($name, PATHINFO_EXTENSION))) {
                    throw new InvalidPackageException("Entri ZIP tidak aman: {$name}");
                }

                $totalSize += $zip->statIndex($i)['size'];

                if ($totalSize > self::MAX_ZIP_SIZE) {
                    throw new InvalidPackageException('Total ukuran media melebihi batas.');
                }

                $media[] = $name;
            }
        } finally {
            $zip->close();
        }

        return [
            'package' => $manifest['package'],
            'version' => (string) ($manifest['version'] ?? '1.0.0'),
            'data' => $data,
            'media' => $media,
        ];
    }

    private function isUnsafeName(string $name): bool
    {
        return str_contains($name, '..')
            || str_starts_with($name, '/')
            || str_contains($name, '\\')
            || preg_match('/^[a-zA-Z]:/', $name) === 1;
    }

    private function isUnsafeExtension(string $ext): bool
    {
        return in_array(strtolower($ext), self::UNSAFE_EXTENSIONS, true);
    }
}

class InvalidPackageException extends \RuntimeException {}