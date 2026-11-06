<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAnggotaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            // User Data
            'name' => 'required|string|max:255',
            'username' => 'nullable|required_without:email|string|max:100|unique:users,username',
            'email' => 'nullable|required_without:username|email|max:255|unique:users,email',
            'password' => 'required|string|min:8',

            // Anggota Data
            'tipe_anggota' => 'required|in:siswa,guru,tendik',
            'no_identitas' => 'nullable|string|max:50|unique:anggota,no_identitas',
            'jenis_kelamin' => 'required|in:L,P',
            'tempat_lahir' => 'nullable|string|max:100',
            'tanggal_lahir' => 'nullable|date|before_or_equal:today',
            'alamat' => 'nullable|string',
            'no_telepon' => 'nullable|string|max:20',
            'status' => 'required|in:aktif,non-aktif,blacklist',
            'foto' => 'nullable|image|mimes:jpeg,png,jpg|max:2048', // Max 2MB
        ];
    }
}
