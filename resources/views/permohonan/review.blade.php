@extends('layouts.app')

@section('title', 'Tinjau Permohonan — ' . $peminjaman->nomor_transaksi)

@section('content')
<div class="fade-in">
    <div class="mb-4 d-flex align-items-center gap-3">
        <a href="{{ route('permohonan.admin.index') }}" class="btn btn-light rounded-circle shadow-sm d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <div class="flex-grow-1">
            <h3 class="fw-bold mb-0">Tinjau Permohonan</h3>
            <p class="text-muted mb-0">No. Tiket: <strong>{{ $peminjaman->nomor_transaksi }}</strong></p>
        </div>
        <span class="badge {{ $peminjaman->status_badge_class }} rounded-pill px-4 py-2 fs-6">
            {{ $peminjaman->status_label }}
        </span>
    </div>

    @if(session('success') || session('error'))
    <div class="alert {{ session('error') ? 'alert-danger' : 'alert-success' }} border-0 shadow-sm alert-dismissible fade show" role="alert">
        {{ session('error') ?? session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-8">
            {{-- Validation Errors --}}
            @if(!empty($validationErrors))
            <div class="alert alert-warning border-0 shadow-sm">
                <h6 class="fw-bold mb-2"><i class="fa-solid fa-triangle-exclamation me-2"></i> Hasil Validasi</h6>
                <ul class="mb-0">
                    @foreach($validationErrors as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
            @endif

            {{-- Book List --}}
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-transparent py-3">
                    <h6 class="fw-bold mb-0"><i class="fa-solid fa-book me-2"></i> Daftar Buku ({{ $peminjaman->detailPeminjaman->count() }})</h6>
                </div>
                <div class="card-body p-0">
                    @foreach($peminjaman->detailPeminjaman as $detail)
                        @php
                            $tersedia = $detail->buku?->eksemplar?->where('status_sirkulasi', 'tersedia')->count() ?? 0;
                        @endphp
                        <div class="d-flex align-items-center gap-3 p-4 border-bottom">
                            <div class="flex-shrink-0 bg-light rounded-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 64px;">
                                <i class="fa-solid fa-book fa-lg text-primary opacity-25"></i>
                            </div>
                            <div class="flex-grow-1">
                                <h6 class="fw-bold mb-1">{{ $detail->buku?->judul ?? '-' }}</h6>
                                <p class="text-muted small mb-0">{{ $detail->buku?->pengarang }}</p>
                            </div>
                            <div class="text-end">
                                <span class="badge {{ $tersedia > 0 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }} rounded-pill px-3">
                                    {{ $tersedia }} Tersedia
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            {{-- Peminjam Info --}}
            <div class="card border-0 shadow-sm rounded-4 mb-3">
                <div class="card-body p-4">
                    <h6 class="fw-bold mb-3"><i class="fa-solid fa-user me-2 text-primary"></i> Data Peminjam</h6>
                    <p class="mb-1 fw-bold">{{ $peminjaman->anggota?->user?->name ?? '-' }}</p>
                    <p class="text-muted small mb-2">{{ $peminjaman->anggota?->nomor_anggota ?? '-' }}</p>
                    @if($peminjaman->keterangan)
                    <hr class="my-2">
                    <p class="small"><strong>Catatan:</strong> {{ $peminjaman->keterangan }}</p>
                    @endif
                </div>
            </div>

            {{-- Actions --}}
            @if(user_can('permohonan.admin.approve'))<div class="card border-0 shadow-sm rounded-4 sticky-top" style="top: 90px;">
                <div class="card-body p-4">
                    <h6 class="fw-bold mb-3"><i class="fa-solid fa-gear me-2 text-primary"></i> Aksi</h6>

                    @if($peminjaman->status === App\Models\Peminjaman::STATUS_WAITING_APPROVAL)
                        <form action="{{ route('permohonan.admin.approve', $peminjaman->id) }}" method="POST" class="mb-2">
                            @csrf
                            <button type="submit" class="btn btn-success w-100 rounded-pill py-2">
                                <i class="fa-solid fa-check me-1"></i> Setujui Permohonan
                            </button>
                        </form>

                        <form action="{{ route('permohonan.admin.reject', $peminjaman->id) }}" method="POST" class="mb-2">
                            @csrf
                            <div class="mb-2">
                                <textarea name="rejected_reason" class="form-control form-control-sm" rows="2" placeholder="Alasan penolakan (opsional)..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-danger w-100 rounded-pill py-2">
                                <i class="fa-solid fa-xmark me-1"></i> Tolak Permohonan
                            </button>
                        </form>
                    @elseif($peminjaman->status === App\Models\Peminjaman::STATUS_APPROVED)
                        <form action="{{ route('permohonan.admin.ready', $peminjaman->id) }}" method="POST" class="mb-2">
                            @csrf
                            <button type="submit" class="btn btn-primary w-100 rounded-pill py-2">
                                <i class="fa-solid fa-box-open me-1"></i> Siap Diambil
                            </button>
                        </form>
                    @endif

                    @if($peminjaman->status === App\Models\Peminjaman::STATUS_READY_FOR_PICKUP)
                        <a href="{{ route('permohonan.admin.handover.form', $peminjaman->id) }}" class="btn btn-success w-100 rounded-pill py-2">
                            <i class="fa-solid fa-hand-holding-hand me-1"></i> Proses Penyerahan
                        </a>
                    @endif

                    @if($peminjaman->status === App\Models\Peminjaman::STATUS_BORROWED || $peminjaman->status === App\Models\Peminjaman::STATUS_OVERDUE)
                        <a href="{{ route('permohonan.admin.pengembalian.form', $peminjaman->nomor_transaksi) }}" class="btn btn-success w-100 rounded-pill py-2">
                            <i class="fa-solid fa-right-left me-1"></i> Proses Pengembalian
                        </a>
                    @endif

                </div>
            </div>@endif
            <a href="{{ route('permohonan.show', $peminjaman->id) }}" class="btn btn-outline-secondary w-100 rounded-pill mt-3">
                <i class="fa-solid fa-circle-info me-1"></i> Lihat Detail
            </a>
        </div>
    </div>
</div>
@endsection