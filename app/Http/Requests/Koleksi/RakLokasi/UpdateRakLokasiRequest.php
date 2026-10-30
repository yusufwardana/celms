<?php

namespace App\Http\Requests\Koleksi\RakLokasi;

use App\Models\RakLokasi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRakLokasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('rakLokasi'));
    }

    public function rules(): array
    {
        $rakLokasi = $this->route('rakLokasi');

        return [
            'kode_rak'    => ['required', 'string', 'max:20', Rule::unique('rak_lokasi', 'kode_rak')->ignore($rakLokasi?->id)],
            'nama_lokasi' => ['required', 'string', 'max:100'],
            'deskripsi'   => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'kode_rak.required'    => 'Kode rak wajib diisi.',
            'kode_rak.unique'      => 'Kode rak sudah digunakan.',
            'kode_rak.max'         => 'Kode rak maksimal 20 karakter.',
            'nama_lokasi.required' => 'Nama lokasi wajib diisi.',
            'nama_lokasi.max'      => 'Nama lokasi maksimal 100 karakter.',
            'deskripsi.max'        => 'Deskripsi maksimal 255 karakter.',
        ];
    }
}
