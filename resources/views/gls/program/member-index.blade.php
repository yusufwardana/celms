@extends('layouts.app')

@section('title', 'Program GLS')

@section('content')
<div class="fade-in">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">Program GLS Aktif</h3>
            <p class="text-muted mb-0">Pilih program yang ingin Anda ikuti.</p>
        </div>
        <a href="{{ route('gls.dashboard') }}" class="btn btn-light rounded-pill shadow-sm px-4">
            <i class="fa-solid fa-arrow-left me-2"></i> Kembali
        </a>
    </div>

    @if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="row g-4">
        @forelse($programs as $program)
        @php($registration = $program->peserta->first())
        <div class="col-md-6 col-xl-4">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-4 d-flex flex-column">
                    <span class="badge bg-success align-self-start mb-3">Aktif</span>
                    <h5 class="fw-bold">{{ $program->nama_program }}</h5>
                    <p class="text-muted small flex-grow-1">{{ $program->deskripsi ?: 'Tidak ada deskripsi.' }}</p>
                    <div class="small mb-3">
                        <div><i class="fa-regular fa-calendar me-2"></i>{{ $program->periode_mulai->format('d/m/Y') }} - {{ $program->periode_selesai->format('d/m/Y') }}</div>
                        <div><i class="fa-solid fa-book me-2"></i>Target {{ $program->target_baca }} buku</div>
                        <div><i class="fa-solid fa-users me-2"></i>{{ $program->peserta_count }} peserta</div>
                    </div>
                    @if($registration?->status === 'pending')
                        <button class="btn btn-warning rounded-pill" disabled>Menunggu Persetujuan</button>
                    @elseif(in_array($registration?->status, ['disetujui', 'aktif'], true))
                        <button class="btn btn-success rounded-pill" disabled>Sudah Disetujui</button>
                    @elseif($registration?->status === 'ditolak')
                        <button class="btn btn-outline-danger rounded-pill" disabled>Pendaftaran Ditolak</button>
                    @else
                        <form method="POST" action="{{ route('gls.program.register', $program) }}">
                            @csrf
                            <button type="submit" class="btn btn-primary rounded-pill w-100">Daftar Program</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
        @empty
        <div class="col-12"><div class="alert alert-info">Belum ada program GLS yang sedang dibuka.</div></div>
        @endforelse
    </div>
</div>
@endsection