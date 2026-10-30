@extends('layouts.app')

@section('title', 'Riwayat Permohonan')

@section('content')
<div class="fade-in">
    <div class="mb-4 d-flex align-items-center justify-content-between gap-3">
        <div>
            <h3 class="fw-bold mb-0"><i class="fa-solid fa-clock-rotate-left me-2 text-primary"></i> Riwayat Permohonan</h3>
            <p class="text-muted mb-0">Pantau status permohonan peminjaman kamu.</p>
        </div>
        <a href="{{ route('permohonan.katalog') }}" class="btn btn-primary rounded-pill px-4">
            <i class="fa-solid fa-book-open-reader me-1"></i> Katalog
            @if($cartCount > 0)
            <span class="badge bg-danger ms-1">{{ $cartCount }}</span>
            @endif
        </a>
    </div>

    @if(session('success'))
    <div class="alert alert-success border-0 shadow-sm alert-dismissible fade show" role="alert">
        <i class="fa-solid fa-circle-check me-2"></i> {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    @endif

    @if($riwayat->isEmpty())
        <div class="card border-0 shadow-sm rounded-4 text-center p-5">
            <i class="fa-solid fa-square-list fa-4x text-muted opacity-25 mb-3"></i>
            <h5 class="text-muted">Belum ada permohonan</h5>
            <a href="{{ route('permohonan.katalog') }}" class="btn btn-primary rounded-pill px-4 mt-2">Mulai Meminjam</a>
        </div>
    @else
        <div class="row g-3">
            @foreach($riwayat as $item)
                <div class="col-12">
                    <div class="card border-0 shadow-sm rounded-4">
                        <div class="card-body p-4">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <div>
                                    <span class="fw-bold text-primary">{{ $item->nomor_transaksi }}</span>
                                    <span class="text-muted small ms-2"><i class="fa-regular fa-calendar me-1"></i>{{ \Carbon\Carbon::parse($item->requested_at ?? $item->created_at)->format('d/m/Y H:i') }}</span>
                                </div>
                                <span class="badge {{ $item->status_badge_class }} rounded-pill px-3 py-2">
                                    {{ $item->status_label }}
                                </span>
                            </div>
                            <div class="row g-2">
                                @foreach($item->detailPeminjaman ?? [] as $detail)
                                    <div class="col-md-6">
                                        <div class="d-flex align-items-center gap-2 p-2 bg-light rounded-3">
                                            <i class="fa-solid fa-book text-muted"></i>
                                            <span class="small text-truncate">{{ $detail->buku?->judul ?? $detail->eksemplar?->buku?->judul ?? 'Buku tidak ditemukan' }}</span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            @if($item->due_date)
                                <div class="small mt-3">
                                    <strong>Jatuh tempo:</strong> {{ $item->due_date->format('d/m/Y') }}
                                    @if(in_array($item->status_normalized, ['overdue', 'terlambat']) || $item->detailPeminjaman->contains(fn ($detail) => $detail->status === 'dipinjam' && $item->due_date->isBefore(\Illuminate\Support\Carbon::today())))
                                        <span class="badge bg-danger ms-2">Terlambat</span>
                                        <div class="alert alert-warning mt-2 mb-0 small" role="note">
                                            Bawa buku ke perpustakaan. Serahkan buku kepada petugas dan sebutkan nomor transaksi <strong>{{ $item->nomor_transaksi }}</strong> agar pengembalian dapat diproses.
                                        </div>
                                    @endif
                                </div>
                            @endif
                            @foreach($item->detailPeminjaman as $detail)
                                @if($detail->denda)
                                    <div class="small mt-2">Denda: <strong>Rp {{ number_format($detail->denda->total_denda, 0, ',', '.') }}</strong> — <span class="badge {{ $detail->denda->status_pembayaran === 'lunas' ? 'bg-success' : ($detail->denda->status_pembayaran === 'waived' ? 'bg-info' : 'bg-danger') }}">{{ $detail->denda->status_pembayaran === 'lunas' ? 'Lunas' : ($detail->denda->status_pembayaran === 'waived' ? 'Dibebaskan' : 'Belum Lunas') }}</span></div>
                                @endif
                            @endforeach
                            <div class="d-flex gap-2 mt-3">
                                <a href="{{ route('permohonan.show', $item->id) }}" class="btn btn-outline-primary btn-sm rounded-pill">
                                    <i class="fa-solid fa-eye me-1"></i> Detail
                                </a>
                                @if(in_array($item->status, ['waiting_approval', 'approved']))
                                <form action="{{ route('permohonan.cancel', $item->id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill">
                                        <i class="fa-solid fa-xmark me-1"></i> Batalkan
                                    </button>
                                </form>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="d-flex justify-content-center mt-4">
            {{ $riwayat->links() }}
        </div>
    @endif
</div>
@endsection