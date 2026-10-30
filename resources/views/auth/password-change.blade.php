@extends('layouts.app')

@section('title', 'Ganti Password')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-6">
        <h1 class="h3 mb-4">Ganti Password</h1>
        @if($errors->any())
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        <div class="card border-0 shadow-sm"><div class="card-body">
            <form method="POST" action="{{ route('password.update') }}">
                @csrf
                <div class="mb-3">
                    <label for="current_password" class="form-label">Password Saat Ini</label>
                    <input id="current_password" name="current_password" type="password" class="form-control" autocomplete="current-password" required>
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label">Password Baru</label>
                    <input id="password" name="password" type="password" class="form-control" autocomplete="new-password" minlength="8" aria-describedby="password-help" required>
                    <div id="password-help" class="form-text">Minimal 8 karakter.</div>
                </div>
                <div class="mb-3">
                    <label for="password_confirmation" class="form-label">Konfirmasi Password Baru</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" class="form-control" autocomplete="new-password" minlength="8" required>
                </div>
                <button type="submit" class="btn btn-primary">Simpan Password</button>
                <a href="{{ auth()->user()->anggota ? route('profile.edit') : route('dashboard') }}" class="btn btn-outline-secondary">Kembali</a>
            </form>
        </div></div>
    </div>
</div>
@endsection
