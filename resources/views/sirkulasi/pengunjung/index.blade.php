@extends('layouts.app')

@section('title', 'Buku Tamu Pengunjung')

@section('content')
<div class="fade-in">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">Buku Tamu Pengunjung</h3>
            <p class="text-muted mb-0">Catat & pantau kunjungan perpustakaan.</p>
        </div>
        <form method="GET" class="d-flex gap-2">
            <input type="date" name="tanggal" value="{{ $tanggal }}" class="form-control form-control-sm" onchange="this.form.submit()">
        </form>
    </div>

    @foreach(['success', 'error'] as $msg)
        @if(session($msg))
        <div class="alert alert-{{ $msg === 'success' ? 'success' : 'danger' }} alert-dismissible fade show" role="alert">
            {{ session($msg) }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        @endif
    @endforeach

    <div class="row g-4">
        @if(user_can('sirkulasi.pengunjung.create'))<div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body p-4">
                    <h6 class="fw-bold mb-3">Catat Kunjungan</h6>
                    <form method="POST" action="{{ route('sirkulasi.pengunjung.store') }}">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Nama</label>
                            <input type="text" name="nama" class="form-control @error('nama') is-invalid @enderror" value="{{ old('nama') }}" required>
                            @error('nama')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Tipe Pengunjung</label>
                            <select name="tipe_pengunjung" class="form-select @error('tipe_pengunjung') is-invalid @enderror" required>
                                <option value="siswa">Siswa</option>
                                <option value="guru">Guru</option>
                                <option value="umum">Umum</option>
                            </select>
                            @error('tipe_pengunjung')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold">No Identitas</label>
                            <input type="text" name="no_identitas" class="form-control" value="{{ old('no_identitas') }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Tujuan Kunjungan</label>
                            <input type="text" name="tujuan_kunjungan" class="form-control" value="{{ old('tujuan_kunjungan') }}">
                        </div>
                        <button class="btn btn-primary w-100">Simpan</button>
                    </form>
                </div>
            </div>
        </div>@endif
        <div class="{{ user_can('sirkulasi.pengunjung.create') ? 'col-lg-8' : 'col-12' }}">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body p-4">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle w-100">
                            <thead class="table-light">
                                <tr>
                                    <th>Nama</th>
                                    <th>Tipe</th>
                                    <th>No Identitas</th>
                                    <th>Tujuan</th>
                                    <th>Waktu</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($pengunjung as $p)
                                <tr>
                                    <td>{{ $p->nama }}</td>
                                    <td>{{ ucfirst($p->tipe_pengunjung) }}</td>
                                    <td>{{ $p->no_identitas ?? '-' }}</td>
                                    <td>{{ $p->tujuan_kunjungan ?? '-' }}</td>
                                    <td>{{ $p->tanggal_kunjungan?->format('d/m/Y H:i') ?? '-' }}</td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">Belum ada kunjungan.</td>
                                </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    {{ $pengunjung->links() }}
                </div>
            </div>
        </div>
    </div>
</div>
@endsection