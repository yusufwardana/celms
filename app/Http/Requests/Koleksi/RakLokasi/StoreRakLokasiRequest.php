<?php

namespace App\Http\Requests\Koleksi\RakLokasi;

use App\Models\RakLokasi;
use Illuminate\Foundation\Http\FormRequest;

class StoreRakLokasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', RakLokasi::class);
    }

    public function rules(): array
    {
        return [
            'kode_rak'   => ['required', 'string', 'max:20', 'unique:rak_lokasi,kode_rak'],
            'nama_lokasi' => ['required', 'string', 'max:100'],
            'deskripsi'  => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'kode_rak.required'   => 'Kode rak wajib diisi.',
            'kode_rak.unique'     => 'Kode rak sudah digunakan.',
            'nama_lokasi.required'=> 'Nama lokasi wajib diisi.',
            'nama_lokasi.max'     => 'Nama lokasi maksimal 100 karakter.',
            'deskripsi.max'       => 'Deskripsi maksimal 255 karakter.',
        ];
    }
}
