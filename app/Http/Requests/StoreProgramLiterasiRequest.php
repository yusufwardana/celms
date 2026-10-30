<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProgramLiterasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = $this->isMethod('POST') ? 'literasi.create' : 'literasi.edit';

        return $this->user()?->can($permission) ?? false;
    }

    public function rules(): array
    {
        return [
            'nama_program' => 'required|string|max:255',
            'periode_mulai' => 'required|date',
            'periode_selesai' => 'required|date|after_or_equal:periode_mulai',
            'deskripsi' => 'nullable|string',
            'target_baca' => 'required|integer|min:1',
            'poin_per_buku' => 'sometimes|required|integer|min:1|max:100',
            'status' => 'required|in:aktif,selesai,draft',
        ];
    }
}
