<?php

namespace App\Services;

use App\Models\Anggota;
use App\Models\Buku;
use App\Models\Reservasi;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Layanan pencarian katalog publik (OPAC) dan reservasi anggota.
 */
class OpacService
{
    /**
     * Cari buku berdasarkan kata kunci dan filter.
     */
    public function search(array $filters): LengthAwarePaginator
    {
        $query = Buku::query()
            ->with(['kategori', 'rakLokasi'])
            ->withCount([
                'eksemplar as eksemplar_count',
                'eksemplar as available_eksemplar_count' => fn ($query) => $query->where('status_sirkulasi', 'tersedia'),
            ]);

        $q = trim((string) ($filters['q'] ?? ''));

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('judul', 'like', "%{$q}%")
                    ->orWhere('pengarang', 'like', "%{$q}%")
                    ->orWhere('penerbit', 'like', "%{$q}%")
                    ->orWhere('isbn', 'like', "%{$q}%")
                    ->orWhere('tahun_terbit', 'like', "%{$q}%");
            });
        }

        if (($filters['kategori'] ?? '') !== '') {
            $query->whereHas('kategori', fn ($sub) => $sub->where('kategori.id', $filters['kategori']));
        }

        if (($filters['tahun'] ?? '') !== '') {
            $query->where('tahun_terbit', (int) $filters['tahun']);
        }

        if (($filters['digital'] ?? '') === '1') {
            $query->where('is_digital', true);
        }

        $perPage = (int) Setting::get('opac.per_page', 12);

        return $query
            ->orderBy('judul')
            ->paginate(max(1, min($perPage, 48)))
            ->withQueryString();
    }

    /**
     * Ambil detail buku beserta kelengkapan untuk halaman detail OPAC.
     */
    public function detail(Buku $buku): Buku
    {
        $buku->load([
            'kategori',
            'rakLokasi',
            'eksemplar' => fn ($q) => $q->orderBy('nomor_barcode'),
        ]);

        return $buku;
    }

    /**
     * Buat reservasi buku oleh anggota.
     *
     * @throws \RuntimeException
     */
    public function reserve(Buku $buku, User $user): Reservasi
    {
        if (! Setting::get('opac.reservasi.aktif', true)) {
            throw new \RuntimeException('Fitur reservasi sedang dinonaktifkan.');
        }

        $anggota = $user->anggota;

        if (! $anggota instanceof Anggota) {
            throw new \RuntimeException('Anda belum terdaftar sebagai anggota.');
        }

        $sudahReservasi = Reservasi::query()
            ->where('anggota_id', $anggota->id)
            ->where('buku_id', $buku->id)
            ->whereIn('status', ['menunggu', 'tersedia'])
            ->exists();

        if ($sudahReservasi) {
            throw new \RuntimeException('Anda sudah memiliki reservasi aktif untuk buku ini.');
        }

        $maxAktif = (int) Setting::get('opac.reservasi.max_aktif', 3);
        $jumlahAktif = Reservasi::query()
            ->where('anggota_id', $anggota->id)
            ->whereIn('status', ['menunggu', 'tersedia'])
            ->count();

        if ($jumlahAktif >= $maxAktif) {
            throw new \RuntimeException("Maksimal {$maxAktif} reservasi aktif per anggota.");
        }

        $masaBerlaku = (int) Setting::get('opac.reservasi.kadaluarsa_hari', 7);

        return Reservasi::create([
            'anggota_id' => $anggota->id,
            'buku_id' => $buku->id,
            'tanggal_reservasi' => Carbon::now(),
            'tanggal_kadaluarsa' => Carbon::now()->addDays(max(1, $masaBerlaku)),
            'status' => 'menunggu',
        ]);
    }

    /**
     * Batalkan reservasi milik anggota.
     *
     * @throws \RuntimeException
     */
    public function cancel(Reservasi $reservasi, User $user): void
    {
        $anggota = $user->anggota;

        if (! $anggota instanceof Anggota || $reservasi->anggota_id !== $anggota->id) {
            throw new ModelNotFoundException('Reservasi tidak ditemukan.');
        }

        if (! in_array($reservasi->status, ['menunggu', 'tersedia'])) {
            throw new \RuntimeException('Reservasi tidak dapat dibatalkan.');
        }

        $reservasi->update(['status' => 'batal']);
    }
}
