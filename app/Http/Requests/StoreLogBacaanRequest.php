<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreLogBacaanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('literasi.jurnal') || $this->user()?->can('literasi.create');
    }

    public function rules(): array
    {
        return [
            'peserta_literasi_id' => ['required', 'exists:peserta_literasi,id'],
            'buku_id' => ['nullable', 'required_without:judul_buku_luar', 'exists:buku,id'],
            'judul_buku_luar' => ['nullable', 'required_without:buku_id', 'string', 'max:255'],
            'tanggal_baca' => ['required', 'date'],
            'refleksi' => ['required', 'string', 'min:10'],
        ];
    }
}
