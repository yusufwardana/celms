<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRakLokasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('rak'));
    }

    public function rules(): array
    {
        $rakId = $this->route('rak')?->id;

        return [
            'kode_rak' => [
                'required',
                'string',
                'max:20',
                Rule::unique('rak_lokasi', 'kode_rak')->ignore($rakId),
            ],
            'nama_lokasi' => ['required', 'string', 'max:100'],
            'deskripsi' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'kode_rak.required' => 'Kode rak wajib diisi.',
            'kode_rak.unique' => 'Kode rak sudah digunakan.',
            'nama_lokasi.required' => 'Nama lokasi wajib diisi.',
        ];
    }
}
