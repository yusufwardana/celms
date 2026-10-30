<?php

namespace App\Http\Requests;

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
        $kategoriId = $this->route('kategori')?->id;

        return [
            'kode_ddc' => [
                'required',
                'string',
                'max:20',
                Rule::unique('kategori', 'kode_ddc')->ignore($kategoriId),
            ],
            'nama_kategori' => ['required', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'kode_ddc.required' => 'Kode DDC wajib diisi.',
            'kode_ddc.unique' => 'Kode DDC sudah digunakan.',
            'nama_kategori.required' => 'Nama kategori wajib diisi.',
        ];
    }
}
