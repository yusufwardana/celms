@extends('layouts.app')

@section('title', 'Pendaftaran Program GLS')

@section('content')
<div class="fade-in">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">Pendaftaran Program GLS</h3>
            <p class="text-muted mb-0">Periksa pendaftaran anggota yang menunggu persetujuan.</p>
        </div>
        <a href="{{ route('gls.dashboard') }}" class="btn btn-light rounded-pill shadow-sm px-4">Kembali</a>
    </div>

    @if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4 table-responsive">
            <table class="table table-hover align-middle">
                <thead><tr><th>Anggota</th><th>Program</th><th>Tanggal Daftar</th><th class="text-end">Aksi</th></tr></thead>
                <tbody>
                @forelse($registrations as $registration)
                    <tr>
                        <td>{{ $registration->anggota?->user?->name ?? '-' }}<br><small class="text-muted">{{ $registration->anggota?->nomor_anggota ?? '-' }}</small></td>
                        <td>{{ $registration->programLiterasi?->nama_program ?? '-' }}</td>
                        <td>{{ $registration->tanggal_daftar?->format('d/m/Y H:i') ?? '-' }}</td>
                        <td class="text-end">
                            <form method="POST" action="{{ route('gls.program.registration.status', $registration) }}" class="d-inline">
                                @csrf @method('PATCH') <input type="hidden" name="status" value="disetujui">
                                <button class="btn btn-sm btn-success">Setujui</button>
                            </form>
                            <form method="POST" action="{{ route('gls.program.registration.status', $registration) }}" class="d-inline">
                                @csrf @method('PATCH') <input type="hidden" name="status" value="ditolak">
                                <button class="btn btn-sm btn-danger">Tolak</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted py-4">Tidak ada pendaftaran yang menunggu persetujuan.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection