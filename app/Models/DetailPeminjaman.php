<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class DetailPeminjaman extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'detail_peminjaman';

    protected $fillable = [
        'peminjaman_id',
        'eksemplar_id',
        'buku_id',
        'requested_eksemplar_id',
        'tanggal_kembali',
        'kondisi_kembali',
        'status',
        'handover_at',
        'return_processed_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_kembali' => 'date',
            'handover_at' => 'datetime',
        ];
    }

    public function peminjaman()
    {
        return $this->belongsTo(Peminjaman::class);
    }

    public function eksemplar()
    {
        return $this->belongsTo(Eksemplar::class);
    }

    public function requestedEksemplar()
    {
        return $this->belongsTo(Eksemplar::class, 'requested_eksemplar_id');
    }

    public function buku()
    {
        return $this->belongsTo(Buku::class);
    }

    public function returnProcessor()
    {
        return $this->belongsTo(User::class, 'return_processed_by');
    }

    public function denda()
    {
        return $this->hasOne(Denda::class);
    }
}
