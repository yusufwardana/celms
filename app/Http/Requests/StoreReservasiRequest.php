<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreReservasiRequest extends FormRequest
{
    /**
     * Hanya anggota yang login dapat melakukan reservasi.
     */
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->anggota !== null;
    }

    /**
     * Aturan validasi reservasi buku.
     *
     * Buku diikat lewat route model binding ({buku}), sehingga `buku_id`
     * tidak diwajibkan dari body request.
     */
    public function rules(): array
    {
        return [
            'buku_id' => ['nullable', 'integer', 'exists:buku,id'],
        ];
    }

    /**
     * Pesan error yang ramah pengguna.
     */
    public function messages(): array
    {
        return [
            'buku_id.exists' => 'Buku yang dipilih tidak ditemukan.',
        ];
    }
}
