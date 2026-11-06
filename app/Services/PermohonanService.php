<?php

namespace App\Services;

use App\Models\Anggota;
use App\Models\Buku;
use App\Models\Denda;
use App\Models\DetailPeminjaman;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\NewPermohonanSubmitted;
use App\Notifications\PermohonanStatusChanged;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class PermohonanService
{
    public function __construct(
        private readonly CirculationPolicyService $circulationPolicyService,
    ) {}

    // =====================================================================
    // Cart helpers (session-based, marketplace style)
    // =====================================================================

    public function getCart(): array
    {
        return session()->get('borrow_cart', []);
    }

    public function addToCart(int $bukuId): array
    {
        $cart = $this->getCart();

        if (! in_array($bukuId, $cart)) {
            $cart[] = $bukuId;
            session()->put('borrow_cart', $cart);
        }

        return $cart;
    }

    public function removeFromCart(int $bukuId): array
    {
        $cart = array_values(array_diff($this->getCart(), [$bukuId]));
        session()->put('borrow_cart', $cart);

        return $cart;
    }

    public function clearCart(): void
    {
        session()->forget('borrow_cart');
    }

    public function getCartItems(): Collection
    {
        $cart = $this->getCart();

        if (empty($cart)) {
            return Buku::whereRaw('1=0')->get();
        }

        return Buku::with(['eksemplar' => function ($q) {
            $q->where('status_sirkulasi', 'tersedia');
        }, 'kategori'])->whereIn('id', $cart)->get();
    }

    // =====================================================================
    // Validation
    // =====================================================================

    /**
     * Validate member eligibility (active, no unpaid fines, quota).
     */
    public function validateAnggota(Anggota $anggota, int $additionalItems = 0): array
    {
        $errors = [];

        if ($anggota->status !== 'aktif') {
            $errors[] = 'Status anggota tidak aktif.';
        }

        if (Denda::where('anggota_id', $anggota->id)->where('status_pembayaran', 'belum_lunas')->exists()) {
            $errors[] = 'Anggota masih memiliki denda yang belum dilunasi.';
        }

        $hasOverdueBook = DetailPeminjaman::where('status', 'dipinjam')
            ->whereHas('peminjaman', function (Builder $query) use ($anggota): void {
                $query->where('anggota_id', $anggota->id)
                    ->where('due_date', '<', Carbon::today());
            })
            ->exists();

        if ($hasOverdueBook) {
            $errors[] = 'Anggota masih memiliki buku yang terlambat dikembalikan.';
        }

        $maksimalPinjam = $this->circulationPolicyService->for($anggota)['max_loans'];
        $slotTerpakai = Peminjaman::slotKuotaAktif($anggota->id)->count();
        if ($slotTerpakai + $additionalItems > $maksimalPinjam) {
            $errors[] = "Kuota peminjaman tidak cukup. Maksimal {$maksimalPinjam} buku, saat ini terpakai {$slotTerpakai}.";
        }

        return $errors;
    }

    /**
     * Validate book availability for a list of buku IDs.
     */
    public function validateKetersediaanBuku(array $bukuIds): array
    {
        $errors = [];

        $bukuList = Buku::with('eksemplar')->whereIn('id', $bukuIds)->get();

        foreach ($bukuList as $buku) {
            $tersedia = $buku->eksemplar->where('status_sirkulasi', 'tersedia')->count();
            if ($tersedia < 1) {
                $errors[] = "Buku \"{$buku->judul}\" tidak memiliki eksemplar tersedia.";
            }
        }

        return $errors;
    }

    // =====================================================================
    // Workflow: Submit Request (from cart)
    // =====================================================================

    public function submitRequest(User $user, array $bukuIds, ?string $keterangan = null): Peminjaman
    {
        $cart = $bukuIds;
        if (empty($cart)) {
            throw new \RuntimeException('Keranjang peminjaman kosong.');
        }

        $anggota = $user->anggota;
        if (! $anggota) {
            throw new \RuntimeException('Akun Anda belum terhubung dengan data anggota.');
        }

        // Validate business rules
        $errors = $this->validateAnggota($anggota, count($cart));
        if (! empty($errors)) {
            throw new \RuntimeException(implode(' ', $errors));
        }

        $availErrors = $this->validateKetersediaanBuku($cart);
        if (! empty($availErrors)) {
            throw new \RuntimeException(implode(' ', $availErrors));
        }

        DB::beginTransaction();
        try {
            $nomorTransaksi = 'REQ-'.date('Ymd').'-'.strtoupper(uniqid());

            $peminjaman = Peminjaman::create([
                'nomor_transaksi' => $nomorTransaksi,
                'anggota_id' => $anggota->id,
                'user_id' => null,
                'requested_by' => $user->id,
                'tanggal_pinjam' => null,
                'due_date' => null,
                'status' => Peminjaman::STATUS_WAITING_APPROVAL,
                'perpanjangan_count' => 0,
                'keterangan' => $keterangan,
                'requested_at' => Carbon::now(),
            ]);

            foreach ($cart as $bukuId) {
                DetailPeminjaman::create([
                    'peminjaman_id' => $peminjaman->id,
                    'buku_id' => $bukuId,
                    'eksemplar_id' => null,
                    'requested_eksemplar_id' => null,
                    'status' => 'requested',
                ]);
            }

            DB::commit();

            $this->clearCart();

            $this->logTransition($peminjaman, 'peminjaman_submit', null, [
                'jumlah_buku' => count($cart),
            ]);

            // Notify all admin roles
            $this->notifyAdmins(new NewPermohonanSubmitted($peminjaman));

            return $peminjaman->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    // =====================================================================
    // Workflow: Cancel Request (siswa)
    // =====================================================================

    public function cancelRequest(Peminjaman $peminjaman): Peminjaman
    {
        if (! $peminjaman->can_be_cancelled) {
            throw new \RuntimeException('Permohonan tidak dapat dibatalkan pada status ini.');
        }

        $peminjaman->update([
            'status' => Peminjaman::STATUS_CANCELLED,
            'rejected_at' => Carbon::now(),
        ]);

        $this->logTransition($peminjaman, 'peminjaman_cancel', Peminjaman::STATUS_WAITING_APPROVAL);

        $this->notifySiswa($peminjaman, 'Permohonan Dibatalkan', "Permohonan {$peminjaman->nomor_transaksi} telah dibatalkan.");

        return $peminjaman->fresh();
    }

    // =====================================================================
    // Workflow: Approve (admin)
    // =====================================================================

    public function approve(Peminjaman $peminjaman, User $admin): Peminjaman
    {
        if ($peminjaman->status !== Peminjaman::STATUS_WAITING_APPROVAL) {
            throw new \RuntimeException('Permohonan tidak berstatus menunggu persetujuan.');
        }

        $anggota = $peminjaman->anggota;
        $jumlahBuku = $peminjaman->detailPeminjaman()->count();
        $errors = $this->validateAnggota($anggota, $jumlahBuku);
        if (! empty($errors)) {
            throw new \RuntimeException(implode(' ', $errors));
        }

        $availErrors = $this->validateKetersediaanBuku(
            $peminjaman->detailPeminjaman()->pluck('buku_id')->toArray()
        );
        if (! empty($availErrors)) {
            throw new \RuntimeException(implode(' ', $availErrors));
        }

        $peminjaman->update([
            'status' => Peminjaman::STATUS_APPROVED,
            'approved_at' => Carbon::now(),
            'processed_by' => $admin->id,
        ]);

        $this->logTransition($peminjaman, 'peminjaman_approve', Peminjaman::STATUS_WAITING_APPROVAL);

        $this->notifySiswa($peminjaman, 'Permohonan Disetujui', "Permohonan {$peminjaman->nomor_transaksi} telah disetujui. Admin sedang menyiapkan buku Anda.");

        return $peminjaman->fresh();
    }

    // =====================================================================
    // Workflow: Reject (admin)
    // =====================================================================

    public function reject(Peminjaman $peminjaman, User $admin, string $reason): Peminjaman
    {
        if ($peminjaman->status !== Peminjaman::STATUS_WAITING_APPROVAL) {
            throw new \RuntimeException('Permohonan tidak berstatus menunggu persetujuan.');
        }

        $peminjaman->update([
            'status' => Peminjaman::STATUS_REJECTED,
            'rejected_at' => Carbon::now(),
            'rejected_reason' => $reason,
            'processed_by' => $admin->id,
        ]);

        $this->logTransition($peminjaman, 'peminjaman_reject', Peminjaman::STATUS_WAITING_APPROVAL, [
            'rejected_reason' => $reason,
        ]);

        $this->notifySiswa($peminjaman, 'Permohonan Ditolak', "Permohonan {$peminjaman->nomor_transaksi} ditolak. Alasan: {$reason}");

        return $peminjaman->fresh();
    }

    // =====================================================================
    // Workflow: Ready for Pickup (admin)
    // =====================================================================

    public function readyForPickup(Peminjaman $peminjaman, User $admin): Peminjaman
    {
        if ($peminjaman->status !== Peminjaman::STATUS_APPROVED) {
            throw new \RuntimeException('Permohonan belum disetujui.');
        }

        DB::beginTransaction();
        try {
            // Block eksemplar untuk siapa yang akan diambil saat handover
            foreach ($peminjaman->detailPeminjaman as $detail) {
                $eksemplar = Eksemplar::where('buku_id', $detail->buku_id)
                    ->where('status_sirkulasi', 'tersedia')
                    ->lockForUpdate()
                    ->first();

                if (! $eksemplar) {
                    throw new \RuntimeException(
                        "Tidak ada eksemplar tersedia untuk buku \"{$detail->buku->judul}\"."
                    );
                }

                // Park eksemplar so nobody else can take it
                $eksemplar->update(['status_sirkulasi' => 'dipesan']);
                $detail->update([
                    'requested_eksemplar_id' => $eksemplar->id,
                    'status' => 'dipesan',
                ]);
            }

            $peminjaman->update([
                'status' => Peminjaman::STATUS_READY_FOR_PICKUP,
                'ready_at' => Carbon::now(),
                'processed_by' => $admin->id,
            ]);

            if ($peminjaman->reservasi_id) {
                $peminjaman->reservasi()->update(['status' => 'diambil']);
            }

            DB::commit();

            $this->logTransition($peminjaman, 'peminjaman_ready', Peminjaman::STATUS_APPROVED);

            $this->notifySiswa($peminjaman, 'Buku Siap Diambil', "Permohonan {$peminjaman->nomor_transaksi} siap diambil. Silakan kunjungi perpustakaan.");

            return $peminjaman->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    // =====================================================================
    // Workflow: Hand Over (admin)
    // =====================================================================

    public function handover(Peminjaman $peminjaman, User $admin, array $detailAssignments): Peminjaman
    {
        if (! in_array($peminjaman->status, [
            Peminjaman::STATUS_READY_FOR_PICKUP,
            Peminjaman::STATUS_APPROVED,
        ])) {
            throw new \RuntimeException('Permohonan belum siap untuk penyerahan.');
        }

        $lamaPinjam = $this->circulationPolicyService->for($peminjaman->anggota)['loan_days'];

        DB::beginTransaction();
        try {
            foreach ($detailAssignments as $assignment) {
                $detail = DetailPeminjaman::findOrFail($assignment['detail_id']);
                if ($detail->peminjaman_id !== $peminjaman->id) {
                    throw new \RuntimeException('Detail buku tidak sesuai dengan transaksi penyerahan.');
                }

                // Allow barcode verification if provided
                if (! empty($assignment['barcode'])) {
                    $eksemplar = Eksemplar::where('nomor_barcode', $assignment['barcode'])
                        ->lockForUpdate()
                        ->first();
                    if (! $eksemplar) {
                        throw new \RuntimeException("Barcode tidak dikenali: {$assignment['barcode']}");
                    }
                    if ($eksemplar->buku_id !== $detail->buku_id) {
                        throw new \RuntimeException(
                            "Barcode tidak sesuai dengan buku \"{$detail->buku->judul}\"."
                        );
                    }
                } else {
                    $eksemplarId = $assignment['eksemplar_id'];
                    $eksemplar = Eksemplar::where('id', $eksemplarId)
                        ->whereIn('status_sirkulasi', ['tersedia', 'dipesan'])
                        ->lockForUpdate()
                        ->first();
                    if (! $eksemplar) {
                        throw new \RuntimeException(
                            "Eksemplar untuk buku \"{$detail->buku->judul}\" tidak tersedia."
                        );
                    }
                }

                if ($eksemplar->buku_id !== $detail->buku_id) {
                    throw new \RuntimeException('Eksemplar tidak sesuai dengan buku pada transaksi penyerahan.');
                }
                if ($eksemplar->status_sirkulasi === 'dipesan' && $detail->requested_eksemplar_id !== $eksemplar->id) {
                    throw new \RuntimeException('Eksemplar telah dipesan untuk transaksi lain.');
                }
                if (! in_array($eksemplar->status_sirkulasi, ['tersedia', 'dipesan'])) {
                    throw new \RuntimeException(
                        "Eksemplar \"{$eksemplar->nomor_barcode}\" tidak tersedia."
                    );
                }

                // BUG-B10-01: if handover resolves to a different physical copy than
                // the one parked at readyForPickup (e.g. admin scans another copy of
                // the same buku), release the stale parked copy back to 'tersedia'.
                // Guard on 'dipesan' so a copy that changed state meanwhile is untouched.
                if ($detail->requested_eksemplar_id
                    && $detail->requested_eksemplar_id !== $eksemplar->id) {
                    Eksemplar::where('id', $detail->requested_eksemplar_id)
                        ->where('status_sirkulasi', 'dipesan')
                        ->update(['status_sirkulasi' => 'tersedia']);
                }

                $detail->update([
                    'eksemplar_id' => $eksemplar->id,
                    'status' => 'dipinjam',
                    'handover_at' => Carbon::now(),
                ]);

                $eksemplar->update(['status_sirkulasi' => 'dipinjam']);
            }

            $peminjaman->update([
                'status' => Peminjaman::STATUS_BORROWED,
                'borrowed_at' => Carbon::now(),
                'tanggal_pinjam' => Carbon::today(),
                'due_date' => Carbon::today()->addDays($lamaPinjam),
                'user_id' => $admin->id,
                'processed_by' => $admin->id,
            ]);

            if ($peminjaman->reservasi_id) {
                $peminjaman->reservasi()->update(['status' => 'diambil']);
            }

            DB::commit();

            $this->logTransition($peminjaman, 'peminjaman_handover', null, [
                'jumlah_buku' => count($detailAssignments),
            ]);

            $this->notifySiswa($peminjaman, 'Buku Diserahkan', "Buku untuk permohonan {$peminjaman->nomor_transaksi} telah diserahkan. Jatuh tempo: {$peminjaman->due_date->format('d/m/Y')}");

            return $peminjaman->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    // =====================================================================
    // Workflow: Return (admin) — reuses existing booleans
    // =====================================================================

    public function processReturn(Peminjaman $peminjaman, User $admin, array $returnData): Peminjaman
    {
        if (! in_array($peminjaman->status, [
            Peminjaman::STATUS_BORROWED,
            Peminjaman::STATUS_OVERDUE,
            Peminjaman::STATUS_LEGACY_DIPINJAM,
            Peminjaman::STATUS_LEGACY_TERLAMBAT,
        ])) {
            throw new \RuntimeException('Transaksi tidak sedang dipinjam.');
        }

        $tarifDenda = $peminjaman->anggota
            ? (int) $this->circulationPolicyService->for($peminjaman->anggota)['fine_rate']
            : (int) (Setting::get('denda_per_hari') ?: 1000);

        // FIX (late-fine): Carbon 3 diffInDays is signed. Compute a POSITIVE
        // day magnitude by diffing from the (earlier) due date to today only
        // when today is strictly past due. Day-level semantics, never negative.
        $keterlambatan = 0;
        if ($peminjaman->due_date) {
            $due = Carbon::parse($peminjaman->due_date)->startOfDay();
            $today = Carbon::now()->startOfDay();
            if ($today->gt($due)) {
                $keterlambatan = (int) $due->diffInDays($today);
            }
        }

        // BUG-012: kondisi_kembali (baik|rusak|hilang) and eksemplar.status_sirkulasi
        // are different vocabularies. Map explicitly; never write raw kondisi.
        // 'rusak' (unspecified damage from the return form) maps to the canonical
        // existing enum value 'rusak_ringan'. No new enum value is introduced.
        $kondisiToStatus = [
            'baik' => 'tersedia',
            'rusak' => 'rusak_ringan',
            'rusak_ringan' => 'rusak_ringan',
            'rusak_berat' => 'rusak_berat',
            'hilang' => 'hilang',
        ];

        DB::beginTransaction();
        try {
            foreach ($returnData as $detailId => $input) {
                $detail = DetailPeminjaman::findOrFail($detailId);

                if ((int) $detail->peminjaman_id !== (int) $peminjaman->id) {
                    throw new \RuntimeException('Detail buku tidak sesuai dengan transaksi pengembalian.');
                }

                if (! isset($input['kembalikan']) || $input['kembalikan'] != 1) {
                    continue;
                }

                // BUG-014 idempotency: an already-returned detail is skipped so a
                // re-submitted payload cannot create a duplicate Denda or error.
                if ($detail->status === 'dikembalikan') {
                    continue;
                }

                $eksemplar = $detail->eksemplar;

                // BUG-015 guard: only a physically-borrowed detail (status 'dipinjam'
                // with a handed-over eksemplar) is returnable. requested/dipesan or
                // null-eksemplar details were never borrowed — skip safely, do not
                // mutate an eksemplar, do not create a price-based fine, do not crash.
                if ($detail->status !== 'dipinjam' || $eksemplar === null) {
                    continue;
                }

                $kondisi = $input['kondisi_kembali'];

                $detail->update([
                    'tanggal_kembali' => Carbon::today(),
                    'kondisi_kembali' => $kondisi,
                    'status' => 'dikembalikan',
                    'return_processed_by' => $admin->id,
                ]);

                $eksemplar->update([
                    'status_sirkulasi' => $kondisiToStatus[$kondisi] ?? 'tersedia',
                ]);

                $dendaTotal = 0;
                if ($keterlambatan > 0) {
                    $dendaTotal += ($keterlambatan * $tarifDenda);
                }
                if ($kondisi === 'hilang') {
                    $dendaTotal += (float) ($eksemplar->harga ?? 50000);
                }

                if ($dendaTotal > 0) {
                    $denda = Denda::withTrashed()
                        ->where('detail_peminjaman_id', $detail->id)
                        ->first();

                    if ($denda === null) {
                        Denda::create([
                            'detail_peminjaman_id' => $detail->id,
                            'anggota_id' => $peminjaman->anggota_id,
                            'jumlah_hari_terlambat' => $keterlambatan,
                            'tarif_per_hari' => $tarifDenda,
                            'total_denda' => $dendaTotal,
                            'status_pembayaran' => 'belum_lunas',
                            'user_id' => $admin->id,
                        ]);
                    } elseif ($denda->trashed()) {
                        $denda->restore();
                    }
                }
            }

            // BUG-014: parent status derived from ALL details, not just the payload.
            // Only mark RETURNED when nothing is outstanding.
            $outstanding = $peminjaman->detailPeminjaman()
                ->where('status', '!=', 'dikembalikan')
                ->count();
            if ($outstanding === 0) {
                $peminjaman->update(['status' => Peminjaman::STATUS_RETURNED]);
            }

            DB::commit();

            $this->logTransition($peminjaman, 'peminjaman_return', null, [
                'detail_dikembalikan' => $peminjaman->detailPeminjaman()->where('status', 'dikembalikan')->count(),
                'tarif_denda' => $tarifDenda,
            ]);

            $this->notifySiswa($peminjaman, 'Buku Dikembalikan', "Pengembalian untuk {$peminjaman->nomor_transaksi} telah diproses.");

            return $peminjaman->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    // =====================================================================
    // Datatable / Listing queries
    // =====================================================================

    public function queryPermohonanMasuk(): Builder
    {
        return Peminjaman::menungguPersetujuan()
            ->with(['anggota.user', 'detailPeminjaman.buku']);
    }

    public function queryRiwayatSiswa(int $anggotaId): Builder
    {
        return Peminjaman::where('anggota_id', $anggotaId)
            ->with(['detailPeminjaman.buku'])
            ->latest();
    }

    public function countPermohonanMasuk(): int
    {
        return Peminjaman::menungguPersetujuan()->count();
    }

    // =====================================================================
    // Scheduled: Mark overdue
    // =====================================================================

    public function markOverdue(): int
    {
        $overdueIds = Peminjaman::where('status', Peminjaman::STATUS_BORROWED)
            ->where('due_date', '<', Carbon::now()->startOfDay())
            ->pluck('id');

        $count = $overdueIds->count();

        if ($count > 0) {
            Peminjaman::whereIn('id', $overdueIds)->update(['status' => Peminjaman::STATUS_OVERDUE]);

            // Notify overdue students and admins
            $overdue = Peminjaman::whereIn('id', $overdueIds)->with('pemohon')->get();
            foreach ($overdue as $peminjaman) {
                $this->notifySiswa($peminjaman, 'Buku Terlambat', "Peminjaman {$peminjaman->nomor_transaksi} telah jatuh tempo. Segera kembalikan buku Anda.");
            }
        }

        return $count;
    }

    // =====================================================================
    // Notification helpers
    // =====================================================================

    /**
     * Catat transisi status ke jejak audit.
     *
     * Jejak audit tidak boleh menggagalkan transaksi yang sudah commit,
     * jadi kegagalan pencatatan dilaporkan ke log aplikasi saja.
     *
     * @param  array<string, mixed>  $extra
     */
    private function logTransition(Peminjaman $peminjaman, string $action, ?string $beforeStatus, array $extra = []): void
    {
        try {
            ActivityLogger::log(
                $action,
                Peminjaman::class,
                $peminjaman->getKey(),
                ['status' => $beforeStatus],
                ['status' => $peminjaman->fresh()->status] + $extra,
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function notifySiswa(Peminjaman $peminjaman, string $title, string $message): void
    {
        $user = $peminjaman->pemohon ?? $peminjaman->anggota?->user;
        if ($user) {
            $user->notify(new PermohonanStatusChanged($peminjaman, $title, $message));
        }
    }

    private function notifyAdmins(Notification $notification): void
    {
        $adminRoleNames = ['super_admin', 'kepala_perpustakaan', 'pustakawan'];
        $adminRoleIds = Role::whereIn('name', $adminRoleNames)->pluck('id');

        User::whereHas('roles', function ($q) use ($adminRoleIds) {
            $q->whereIn('roles.id', $adminRoleIds);
        })->get()->each(fn (User $admin) => $admin->notify($notification));
    }
}
