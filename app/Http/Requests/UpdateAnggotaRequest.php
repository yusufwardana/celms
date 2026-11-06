<?php

namespace App\Http\Requests;

use App\Models\Anggota;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAnggotaRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->has('username')) {
            $member = Anggota::find($this->route('anggota'));
            $this->merge(['username' => $member?->user?->username]);
        }
    }

    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        $anggotaId = $this->route('anggota'); // Route param is {anggota}
        $anggota = Anggota::find($anggotaId);
        $userId = $anggota ? $anggota->user_id : null;

        return [
            // User Data
            'name' => 'required|string|max:255',
            'username' => ['nullable', 'required_without:email', 'string', 'max:100', Rule::unique('users', 'username')->ignore($userId)],
            'email' => ['nullable', 'required_without:username', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'password' => [Rule::requiredIf(! $anggota?->user), 'nullable', 'string', 'min:8'],

            // Anggota Data
            'tipe_anggota' => 'required|in:siswa,guru,tendik',
            'no_identitas' => ['nullable', 'string', 'max:50', Rule::unique('anggota', 'no_identitas')->ignore($anggotaId)],
            'jenis_kelamin' => 'required|in:L,P',
            'tempat_lahir' => 'nullable|string|max:100',
            'tanggal_lahir' => 'nullable|date|before_or_equal:today',
            'alamat' => 'nullable|string',
            'no_telepon' => 'nullable|string|max:20',
            'status' => 'required|in:aktif,non-aktif,blacklist',
            'foto' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
        ];
    }
}
