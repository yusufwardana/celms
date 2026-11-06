<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\Anggota;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(LoginRequest $request)
    {
        $identifier = trim($request->string('identifier')->toString());
        $key = Str::lower($identifier).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'identifier' => 'Terlalu banyak percobaan login. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.',
            ]);
        }

        $user = User::query()
            ->where(function ($query) use ($identifier) {
                $query->where('email', $identifier)->orWhere('username', $identifier);
            })
            ->first();

        if (! $user) {
            $user = Anggota::query()
                ->where('no_identitas', $identifier)
                ->where('status', 'aktif')
                ->value('user_id');
        }

        $credentials = [
            'password' => $request->string('password')->toString(),
        ];
        if ($user) {
            $credentials['id'] = $user instanceof User ? $user->getKey() : $user;
        }

        $account = $user instanceof User ? $user : ($user ? User::find($user) : null);
        if ($account && $account->canAccessMemberAccount() && Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::clear($key);
            $request->session()->regenerate();

            return redirect()->route('dashboard');
        }

        RateLimiter::hit($key, 60);

        return back()->withErrors([
            'identifier' => 'Identifier atau password salah.',
        ])->onlyInput('identifier');
    }

    public function showPasswordChange()
    {
        return view('auth.password-change');
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'confirmed', 'min:8'],
        ]);

        $user = $request->user();
        $user->forceFill([
            'password' => Hash::make($data['password']),
            'must_change_password' => false,
        ])->save();
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('success', 'Password berhasil diubah.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
