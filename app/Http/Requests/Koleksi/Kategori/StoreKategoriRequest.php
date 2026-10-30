<?php

namespace App\Http\Requests\Koleksi\Kategori;

use App\Models\Kategori;
use Illuminate\Foundation\Http\FormRequest;

class StoreKategoriRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Kategori::class);
    }

    public function rules(): array
    {
        return [
            'kode_ddc'      => ['required', 'string', 'max:10', 'unique:kategori,kode_ddc'],
            'nama_kategori' => ['required', 'string', 'max:100', 'unique:kategori,nama_kategori'],
        ];
    }

    public function messages(): array
    {
        return [
            'kode_ddc.required'      => 'Kode DDC wajib diisi.',
            'kode_ddc.unique'        => 'Kode DDC sudah digunakan.',
            'nama_kategori.required' => 'Nama kategori wajib diisi.',
            'nama_kategori.max'      => 'Nama kategori maksimal 100 karakter.',
            'nama_kategori.unique'   => 'Nama kategori sudah ada.',
        ];
    }
}
