@extends('layouts.app')

@section('title', 'Profil Saya')

@section('content')
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <h1 class="h3 mb-0">Profil Saya</h1>
    <a href="{{ route('password.change') }}" class="btn btn-outline-primary"><i class="fa-solid fa-key me-2"></i>Ganti Password</a>
</div>
@if(session('success'))
    <div class="alert alert-success" role="status">{{ session('success') }}</div>
@endif
@if($errors->any())
    <div class="alert alert-danger" role="alert">
        <p class="mb-1">Profil belum disimpan. Periksa kembali data berikut:</p>
        <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif
<div class="row g-4">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <img src="{{ $anggota->foto ? route('media.public', ['path' => ltrim(str_replace('public/', '', $anggota->foto), '/')]) : $anggota->foto_url }}" alt="Foto profil {{ $user->name }}" class="rounded-circle d-block mx-auto mb-3" width="120" height="120" style="object-fit: cover;">
            <h2 class="h5 text-center">{{ $user->name }}</h2>
            <dl class="mb-0">
                <dt>Username</dt><dd>{{ $user->username ?? '-' }}</dd>
                <dt>Nomor Anggota</dt><dd>{{ $anggota->nomor_anggota }}</dd>
                <dt>Nomor Identitas</dt><dd>{{ $anggota->no_identitas ?? '-' }}</dd>
                <dt>Tipe Anggota</dt><dd class="text-capitalize">{{ $anggota->tipe_anggota }}</dd>
                <dt>Status</dt><dd class="text-capitalize">{{ $anggota->status }}</dd>
                <dt>Masa Berlaku</dt><dd>{{ $anggota->masa_berlaku_sampai?->format('d-m-Y') ?? '-' }}</dd>
            </dl>
            <p class="small text-muted mb-0">Data keanggotaan dan username hanya dapat diubah oleh pengelola.</p>
        </div></div>
    </div>
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <h2 class="h5 mb-3">Informasi Pribadi</h2>
            <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="name" class="form-label">Nama Lengkap</label>
                        <input id="name" name="name" class="form-control" value="{{ old('name', $user->name) }}" required maxlength="255" autocomplete="name">
                    </div>
                    <div class="col-md-6">
                        <label for="email" class="form-label">Email</label>
                        <input id="email" name="email" type="email" class="form-control" value="{{ old('email', $user->email) }}" maxlength="255" autocomplete="email">
                    </div>
                    <div class="col-md-6">
                        <label for="jenis_kelamin" class="form-label">Jenis Kelamin</label>
                        <select id="jenis_kelamin" name="jenis_kelamin" class="form-select" required>
                            <option value="L" @selected(old('jenis_kelamin', $anggota->jenis_kelamin) === 'L')>Laki-laki</option>
                            <option value="P" @selected(old('jenis_kelamin', $anggota->jenis_kelamin) === 'P')>Perempuan</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="no_telepon" class="form-label">Nomor Telepon</label>
                        <input id="no_telepon" name="no_telepon" type="tel" class="form-control" value="{{ old('no_telepon', $anggota->no_telepon) }}" maxlength="20" autocomplete="tel">
                    </div>
                    <div class="col-md-6">
                        <label for="tempat_lahir" class="form-label">Tempat Lahir</label>
                        <input id="tempat_lahir" name="tempat_lahir" class="form-control" value="{{ old('tempat_lahir', $anggota->tempat_lahir) }}" maxlength="100">
                    </div>
                    <div class="col-md-6">
                        <label for="tanggal_lahir" class="form-label">Tanggal Lahir</label>
                        <input id="tanggal_lahir" name="tanggal_lahir" type="date" class="form-control" value="{{ old('tanggal_lahir', $anggota->tanggal_lahir?->format('Y-m-d') ?? '') }}" max="{{ now()->toDateString() }}">
                    </div>
                    <div class="col-12">
                        <label for="alamat" class="form-label">Alamat</label>
                        <textarea id="alamat" name="alamat" class="form-control" rows="3" maxlength="5000" autocomplete="street-address">{{ old('alamat', $anggota->alamat) }}</textarea>
                    </div>
                    <div class="col-12">
                        <label for="foto" class="form-label">Foto Profil</label>
                        <input id="foto" name="foto" type="file" class="form-control" accept="image/jpeg,image/png,image/webp" aria-describedby="foto-help">
                        <div id="foto-help" class="form-text">JPG, PNG, atau WebP, maksimal 2 MB. Kosongkan untuk mempertahankan foto saat ini.</div>
                    </div>
                    <div class="col-12"><button type="submit" class="btn btn-primary">Simpan Profil</button></div>
                </div>
            </form>
        </div></div>
    </div>
</div>
@endsection
