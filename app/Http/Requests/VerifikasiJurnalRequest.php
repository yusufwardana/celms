<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VerifikasiJurnalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('literasi.approve') ?? false;
    }

    public function rules(): array
    {
        return [
            'log_id' => 'required|exists:log_bacaan,id',
            'status_verifikasi' => 'required|in:disetujui,ditolak',
        ];
    }
}
