@extends('layouts.app')

@section('title', 'Detail Denda')

@section('content')
<div class="fade-in">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">Detail Denda</h3>
            <p class="text-muted mb-0">Informasi lengkap denda anggota.</p>
        </div>
        <a href="{{ route('sirkulasi.denda.index') }}" class="btn btn-outline-secondary rounded-pill px-4">
            <i class="fa-solid fa-arrow-left me-2"></i> Kembali
        </a>
    </div>

    <div class="row g-4">
        <!-- Info Denda -->
        <div class="col-md-8">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-transparent border-0 pt-4 px-4">
                    <h5 class="fw-bold mb-0">Informasi Denda</h5>
                </div>
                <div class="card-body px-4 pb-4">
                    <div class="row mb-3">
                        <div class="col-sm-4 text-muted">Status</div>
                        <div class="col-sm-8">
                            @if($denda->status_pembayaran === 'lunas')
                                <span class="badge bg-success-subtle text-success rounded-pill px-3">Lunas</span>
                            @elseif($denda->status_pembayaran === 'waived')
                                <span class="badge bg-info-subtle text-info rounded-pill px-3">Dibebaskan</span>
                            @else
                                <span class="badge bg-danger-subtle text-danger rounded-pill px-3">Belum Lunas</span>
                            @endif
                        </div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-sm-4 text-muted">Nominal Denda</div>
                        <div class="col-sm-8 fw-bold text-danger fs-5">Rp {{ number_format($denda->total_denda, 0, ',', '.') }}</div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-sm-4 text-muted">Keterlambatan</div>
                        <div class="col-sm-8">{{ $denda->jumlah_hari_terlambat }} hari × Rp {{ number_format($denda->tarif_per_hari, 0, ',', '.') }}/hari</div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-sm-4 text-muted">Tanggal Denda</div>
                        <div class="col-sm-8">{{ $denda->created_at->format('d/m/Y H:i') }}</div>
                    </div>
                    @if($denda->tanggal_bayar)
                    <div class="row mb-3">
                        <div class="col-sm-4 text-muted">Tanggal Pembayaran</div>
                        <div class="col-sm-8">{{ $denda->tanggal_bayar->format('d/m/Y H:i') }}</div>
                    </div>
                    @endif
                    @if($denda->pustakawan)
                    <div class="row mb-3">
                        <div class="col-sm-4 text-muted">Diproses Oleh</div>
                        <div class="col-sm-8">{{ $denda->pustakawan->name }}</div>
                    </div>
                    @endif
                    @if($denda->alasan_waive)
                    <div class="row mb-3">
                        <div class="col-sm-4 text-muted">Alasan Pembebasan</div>
                        <div class="col-sm-8">
                            <div class="alert alert-info rounded-3 mb-0">{{ $denda->alasan_waive }}</div>
                        </div>
                    </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Info Anggota & Buku -->
        <div class="col-md-4">
            <div class="card border-0 shadow-sm rounded-4 mb-4">
                <div class="card-header bg-transparent border-0 pt-4 px-4">
                    <h6 class="fw-bold mb-0">Anggota</h6>
                </div>
                <div class="card-body px-4 pb-4">
                    <p class="mb-1 fw-semibold">{{ $denda->anggota->user->name ?? '-' }}</p>
                    <p class="text-muted mb-0">{{ $denda->anggota->nomor_anggota ?? '-' }}</p>
                </div>
            </div>

            <div class="card border-0 shadow-sm rounded-4 mb-4">
                <div class="card-header bg-transparent border-0 pt-4 px-4">
                    <h6 class="fw-bold mb-0">Buku & Transaksi</h6>
                </div>
                <div class="card-body px-4 pb-4">
                    <p class="mb-1 fw-semibold">{{ $denda->detailPeminjaman->eksemplar->buku->judul ?? '-' }}</p>
                    <p class="text-muted mb-1">No. Transaksi: {{ $denda->detailPeminjaman->peminjaman->nomor_transaksi ?? '-' }}</p>
                    @if($denda->detailPeminjaman->peminjaman)
                        <p class="text-muted mb-0">
                            Pinjam: {{ $denda->detailPeminjaman->peminjaman->tanggal_pinjam->format('d/m/Y') }}
                            — Tempo: {{ $denda->detailPeminjaman->peminjaman->due_date->format('d/m/Y') }}
                        </p>
                    @endif
                </div>
            </div>

                    @if($denda->status_pembayaran === 'belum_lunas' && auth()->user()->can('sirkulasi.denda.approve'))
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-transparent border-0 pt-4 px-4">
                    <h6 class="fw-bold mb-0">Tindakan</h6>
                </div>
                <div class="card-body px-4 pb-4 d-grid gap-2">
                    <form action="{{ route('sirkulasi.denda.bayar', $denda->id) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-success rounded-pill w-100" onclick="return confirm('Konfirmasi pembayaran denda?')">
                            <i class="fa-solid fa-check me-1"></i> Konfirmasi Lunas
                        </button>
                    </form>
                    <button type="button" class="btn btn-outline-warning rounded-pill w-100" data-bs-toggle="modal" data-bs-target="#modalWaiveDetail">
                        <i class="fa-solid fa-hand-holding-heart me-1"></i> Bebaskan Denda
                    </button>
                </div>
            </div>
            @endif
        </div>
    </div>
</div>

@if($denda->status_pembayaran === 'belum_lunas' && auth()->user()->can('sirkulasi.denda.approve'))
<!-- Modal Waive Detail -->
<div class="modal fade" id="modalWaiveDetail" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content rounded-4">
            <form action="{{ route('sirkulasi.denda.waive', $denda->id) }}" method="POST">
                @csrf
                <div class="modal-header border-0">
                    <h5 class="modal-title fw-bold">Bebaskan Denda</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Anda akan membebaskan denda senilai <strong>Rp {{ number_format($denda->total_denda, 0, ',', '.') }}</strong>.</p>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Alasan Pembebasan <span class="text-danger">*</span></label>
                        <textarea name="alasan_waive" class="form-control rounded-3" rows="3" maxlength="1000" required></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light rounded-pill" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-warning rounded-pill px-4">
                        <i class="fa-solid fa-hand-holding-heart me-1"></i> Bebaskan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
@endsection