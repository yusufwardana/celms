<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $anggota = $request->user()->anggota()->firstOrFail();

        return view('auth.profile', ['anggota' => $anggota, 'user' => $request->user()]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $user = $request->user();
        $anggota = $user->anggota()->firstOrFail();
        $oldPhoto = $anggota->foto;
        $newPhoto = null;
        $data = $request->safe()->only([
            'jenis_kelamin', 'tempat_lahir', 'tanggal_lahir', 'alamat', 'no_telepon',
        ]);

        try {
            if ($request->hasFile('foto')) {
                $newPhoto = $request->file('foto')->store('foto_anggota', 'public');
                abort_if($newPhoto === false, 500, 'Foto gagal disimpan. Silakan coba lagi.');
                $data['foto'] = $newPhoto;
            }

            DB::transaction(function () use ($request, $user, $anggota, $data): void {
                $userData = $request->safe()->only(['name', 'email']);
                if ($user->email !== $userData['email']) {
                    $user->email_verified_at = null;
                }
                $user->fill($userData)->save();
                $anggota->fill($data)->save();
            });
        } catch (Throwable $exception) {
            if ($newPhoto) {
                Storage::disk('public')->delete($newPhoto);
            }
            throw $exception;
        }

        if ($newPhoto && $oldPhoto && $oldPhoto !== $newPhoto) {
            Storage::disk('public')->delete($oldPhoto);
        }

        return redirect()->route('profile.edit')->with('success', 'Profil berhasil diperbarui.');
    }
}
