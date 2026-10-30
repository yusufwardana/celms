@extends('layouts.app')

@section('title', 'Detail Permohonan — ' . $peminjaman->nomor_transaksi)

@section('content')
<div class="fade-in">
    {{-- Header --}}
    <div class="mb-4 d-flex align-items-center gap-3">
        <a href="javascript:history.back()" class="btn btn-light rounded-circle shadow-sm d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <div class="flex-grow-1">
            <h3 class="fw-bold mb-0">Detail Permohonan</h3>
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
        {{-- Info --}}
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-4 mb-3">
                <div class="card-body p-4">
                    <h6 class="fw-bold mb-3"><i class="fa-solid fa-user me-2 text-primary"></i> Peminjam</h6>
                    <p class="mb-1 fw-bold">{{ $peminjaman->anggota?->user?->name ?? '-' }}</p>
                    <p class="text-muted small mb-0">{{ $peminjaman->anggota?->nomor_anggota ?? '-' }}</p>
                </div>
            </div>
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body p-4">
                    <h6 class="fw-bold mb-3"><i class="fa-solid fa-calendar me-2 text-primary"></i> Timeline</h6>
                        @if($peminjaman->due_date)<p class="small mb-2"><strong>Jatuh Tempo:</strong> {{ $peminjaman->due_date->format('d/m/Y') }}</p>@endif
                        @if($peminjaman->approved_at)<p class="small mb-2"><strong>Disetujui:</strong> {{ \Carbon\Carbon::parse($peminjaman->approved_at)->format('d/m/Y H:i') }}</p>@endif
                        @if($peminjaman->ready_at)<p class="small mb-2"><strong>Siap Diambil:</strong> {{ \Carbon\Carbon::parse($peminjaman->ready_at)->format('d/m/Y H:i') }}</p>@endif
                        @if($peminjaman->borrowed_at)<p class="small mb-2"><strong>Dipinjam:</strong> {{ \Carbon\Carbon::parse($peminjaman->borrowed_at)->format('d/m/Y H:i') }}</p>@endif
                        @if($peminjaman->due_at)<p class="small mb-2"><strong>Jatuh Tempo:</strong> {{ \Carbon\Carbon::parse($peminjaman->due_at)->format('d/m/Y H:i') }}</p>@endif
                        @if($peminjaman->returned_at)<p class="small mb-2"><strong>Dikembalikan:</strong> {{ \Carbon\Carbon::parse($peminjaman->returned_at)->format('d/m/Y H:i') }}</p>@endif
                        @if($peminjaman->rejected_reason)<p class="small mb-2 text-danger"><strong>Alasan Tolak:</strong> {{ $peminjaman->rejected_reason }}</p>@endif
                        @if($peminjaman->keterangan)<p class="small mb-2"><strong>Catatan:</strong> {{ $peminjaman->keterangan }}</p>@endif
                </div>
            </div>
        </div>

        {{-- Books --}}
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-transparent py-3">
                    <h6 class="fw-bold mb-0"><i class="fa-solid fa-book me-2"></i> Daftar Buku ({{ $peminjaman->detailPeminjaman->count() }})</h6>
                </div>
                <div class="card-body p-0">
                    @foreach($peminjaman->detailPeminjaman as $detail)
                        <div class="d-flex align-items-center gap-3 p-4 border-bottom">
                            <div class="flex-shrink-0 bg-light rounded-3 d-flex align-items-center justify-content-center" style="width: 56px; height: 72px;">
                                <i class="fa-solid fa-book fa-2x text-primary opacity-25"></i>
                            </div>
                            <div class="flex-grow-1">
                                <h6 class="fw-bold mb-1">{{ $detail->buku?->judul ?? 'Buku tidak ditemukan' }}</h6>
                                <p class="text-muted small mb-1">{{ $detail->buku?->pengarang }}</p>
                                @if($detail->requestedEksemplar)
                                <p class="small text-muted mb-0">Eksemplar: {{ $detail->requestedEksemplar->nomor_barcode }} ({{ $detail->requestedEksemplar->kondisi }})</p>
                                @endif
                            </div>
                            <div>
                                @if($detail->eksemplar)
                                    <span class="badge bg-light text-muted">{{ $detail->eksemplar->nomor_barcode }}</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            @if(in_array($peminjaman->status, ['waiting_approval', 'approved']))
            <form action="{{ route('permohonan.cancel', $peminjaman->id) }}" method="POST" class="mt-3">
                @csrf
                <button type="submit" class="btn btn-outline-danger rounded-pill px-4">
                    <i class="fa-solid fa-xmark me-1"></i> Batalkan Permohonan
                </button>
            </form>
            @endif
        </div>
    </div>
</div>
@endsection