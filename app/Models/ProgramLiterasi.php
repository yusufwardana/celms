<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProgramLiterasi extends Model
{
    use SoftDeletes;

    protected $table = 'program_literasi';

    protected $fillable = [
        'nama_program',
        'periode_mulai',
        'periode_selesai',
        'deskripsi',
        'target_baca',
        'poin_per_buku',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'periode_mulai' => 'date',
            'periode_selesai' => 'date',
            'target_baca' => 'integer',
            'poin_per_buku' => 'integer',
        ];
    }

    public function scopeAktif($query)
    {
        return $query->where('status', 'aktif');
    }

    public function jumlahBacaDisetujuiDefault(): int
    {
        return (int) $this->poin_per_buku ?: 0;
    }

    public function peserta()
    {
        return $this->hasMany(PesertaLiterasi::class);
    }

    public function dokumentasi()
    {
        return $this->hasMany(DokumentasiLiterasi::class);
    }
}
