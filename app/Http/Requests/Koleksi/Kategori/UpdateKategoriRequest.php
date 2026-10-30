<?php

namespace App\Http\Requests\Koleksi\Kategori;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateKategoriRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('kategori'));
    }

    public function rules(): array
    {
        $kategoriId = $this->route('kategori')?->id ?? $this->route('kategori');

        return [
            'kode_ddc'      => ['required', 'string', 'max:10', Rule::unique('kategori', 'kode_ddc')->ignore($kategoriId)],
            'nama_kategori' => ['required', 'string', 'max:100', Rule::unique('kategori', 'nama_kategori')->ignore($kategoriId)],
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
