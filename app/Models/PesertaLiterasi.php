<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PesertaLiterasi extends Model
{
    protected $table = 'peserta_literasi';

    protected $fillable = [
        'program_literasi_id',
        'anggota_id',
        'total_poin',
        'jumlah_baca_disetujui',
        'status',
        'tanggal_daftar',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_daftar' => 'datetime',
        ];
    }

    public function programLiterasi()
    {
        return $this->belongsTo(ProgramLiterasi::class);
    }

    public function anggota()
    {
        return $this->belongsTo(Anggota::class);
    }

    public function user()
    {
        return $this->hasOneThrough(User::class, Anggota::class, 'id', 'id', 'anggota_id', 'user_id');
    }

    public function jumlahBacaDisetujui(): int
    {
        return (int) $this->logBacaan()->where('status_verifikasi', 'disetujui')->count();
    }

    public function logBacaan()
    {
        return $this->hasMany(LogBacaan::class);
    }
}
