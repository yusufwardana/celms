<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Peminjaman extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'peminjaman';

    protected $fillable = [
        'nomor_transaksi',
        'anggota_id',
        'reservasi_id',
        'user_id',
        'requested_by',
        'tanggal_pinjam',
        'due_date',
        'status',
        'perpanjangan_count',
        'keterangan',
        'requested_at',
        'approved_at',
        'ready_at',
        'borrowed_at',
        'rejected_at',
        'rejected_reason',
        'processed_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_pinjam' => 'date',
            'due_date' => 'date',
            'perpanjangan_count' => 'integer',
            'requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'ready_at' => 'datetime',
            'borrowed_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    // =====================================================================
    // Constants
    // =====================================================================

    public const STATUS_DRAFT = 'draft';

    public const STATUS_WAITING_APPROVAL = 'waiting_approval';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_READY_FOR_PICKUP = 'ready_for_pickup';

    public const STATUS_BORROWED = 'borrowed';

    public const STATUS_RETURNED = 'returned';

    public const STATUS_OVERDUE = 'overdue';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    // Legacy statuses (kept for backward compatibility)
    public const STATUS_LEGACY_DIPINJAM = 'dipinjam';

    public const STATUS_LEGACY_DIKEMBALIKAN = 'dikembalikan';

    public const STATUS_LEGACY_TERLAMBAT = 'terlambat';

    // =====================================================================
    // Relations
    // =====================================================================

    public function anggota()
    {
        return $this->belongsTo(Anggota::class);
    }

    public function reservasi()
    {
        return $this->belongsTo(Reservasi::class);
    }

    public function pustakawan()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function pemohon()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function processingPustakawan()
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function detailPeminjaman()
    {
        return $this->hasMany(DetailPeminjaman::class);
    }

    // =====================================================================
    // Scopes
    // =====================================================================

    public function scopeDraft(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_DRAFT);
    }

    public function scopeMenungguPersetujuan(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_WAITING_APPROVAL);
    }

    public function scopeDisetujui(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_APPROVED);
    }

    public function scopeSiapDiambil(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_READY_FOR_PICKUP);
    }

    public function scopeDipinjam(Builder $q): Builder
    {
        return $q->whereIn('status', [self::STATUS_BORROWED, self::STATUS_LEGACY_DIPINJAM]);
    }

    public function scopeSelesai(Builder $q): Builder
    {
        return $q->whereIn('status', [self::STATUS_RETURNED, self::STATUS_LEGACY_DIKEMBALIKAN]);
    }

    public function scopeTerlambat(Builder $q): Builder
    {
        return $q->whereIn('status', [self::STATUS_OVERDUE, self::STATUS_LEGACY_TERLAMBAT]);
    }

    /**
     * Slots aktif (norminal pemakaian kuota) — permohonan belum selesai yang
     * sudah disetujui / siap diambil / dipinjam, tapi DITOLAK / BATAL tidak
     * ikut hitung.
     */
    public function scopeSlotKuotaAktif(Builder $q, int $anggotaId): Builder
    {
        return $q->where('anggota_id', $anggotaId)
            ->whereIn('status', [
                self::STATUS_WAITING_APPROVAL,
                self::STATUS_APPROVED,
                self::STATUS_READY_FOR_PICKUP,
                self::STATUS_BORROWED,
                self::STATUS_LEGACY_DIPINJAM,
            ]);
    }

    // =====================================================================
    // Accessors
    // =====================================================================

    /**
     * Normalized status for presentation. Maps legacy values to the new
     * vocabulary so views can stay agnostic of database history.
     */
    public function getStatusNormalizedAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_LEGACY_DIPINJAM => self::STATUS_BORROWED,
            self::STATUS_LEGACY_DIKEMBALIKAN => self::STATUS_RETURNED,
            self::STATUS_LEGACY_TERLAMBAT => self::STATUS_OVERDUE,
            default => $this->status,
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status_normalized) {
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_WAITING_APPROVAL => 'Menunggu Persetujuan',
            self::STATUS_APPROVED => 'Disetujui',
            self::STATUS_READY_FOR_PICKUP => 'Siap Diambil',
            self::STATUS_BORROWED => 'Dipinjam',
            self::STATUS_RETURNED => 'Dikembalikan',
            self::STATUS_OVERDUE => 'Terlambat',
            self::STATUS_REJECTED => 'Ditolak',
            self::STATUS_CANCELLED => 'Dibatalkan',
            default => ucfirst($this->status),
        };
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status_normalized) {
            self::STATUS_DRAFT => 'bg-secondary-subtle text-secondary',
            self::STATUS_WAITING_APPROVAL => 'bg-warning-subtle text-warning',
            self::STATUS_APPROVED => 'bg-primary-subtle text-primary',
            self::STATUS_READY_FOR_PICKUP => 'bg-purple-subtle text-purple',
            self::STATUS_BORROWED => 'bg-success-subtle text-success',
            self::STATUS_RETURNED => 'bg-dark-subtle text-dark',
            self::STATUS_OVERDUE => 'bg-danger-subtle text-danger',
            self::STATUS_REJECTED => 'bg-danger-subtle text-danger',
            self::STATUS_CANCELLED => 'bg-secondary-subtle text-secondary',
            default => 'bg-secondary-subtle text-secondary',
        };
    }

    /**
     * Whether the request is still cancellable by the siswa.
     */
    public function getCanBeCancelledAttribute(): bool
    {
        return in_array($this->status, [
            self::STATUS_DRAFT,
            self::STATUS_WAITING_APPROVAL,
        ]);
    }

    /**
     * Compute the effective borrow start date.
     * New workflow: `borrowed_at` is set on handover.
     * Legacy rows: `tanggal_pinjam` is the source of truth.
     */
    public function getTanggalPinjamEfektifAttribute(): ?Carbon
    {
        return $this->borrowed_at ?? $this->tanggal_pinjam;
    }
}
