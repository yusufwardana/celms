@extends('layouts.app')

@section('title', 'Penyerahan Buku — ' . $peminjaman->nomor_transaksi)

@push('styles')
<style>
    .scan-area { min-height: 200px; }
    .scan-success { animation: pulseSuccess 0.5s; }
    @keyframes pulseSuccess { 0% { background-color: #d1e7dd; } 100% { background-color: transparent; } }
</style>
@endpush

@section('content')
<div class="fade-in">
    <div class="mb-4 d-flex align-items-center gap-3">
        <a href="{{ route('permohonan.admin.review', $peminjaman->id) }}" class="btn btn-light rounded-circle shadow-sm d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <div class="flex-grow-1">
            <h3 class="fw-bold mb-0"><i class="fa-solid fa-hand-holding-hand me-2 text-success"></i> Penyerahan Buku</h3>
            <p class="text-muted mb-0">Verifikasi eksemplar fisik dan serahkan buku kepada peminjam.</p>
        </div>
        <span class="badge bg-purple-500 rounded-pill px-4 py-2 fs-6">SIAP DIAMBIL</span>
    </div>

    @if(session('error'))
    <div class="alert alert-danger border-0 shadow-sm alert-dismissible fade show" role="alert">
        <i class="fa-solid fa-triangle-exclamation me-2"></i> {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    @endif

    <div class="row g-4">
        {{-- Book List --}}
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-transparent py-3 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold mb-0"><i class="fa-solid fa-book me-2"></i> Daftar Buku yang Diserahkan</h6>
                    <span class="badge bg-primary rounded-pill" id="verifiedCount">0 / {{ $peminjaman->detailPeminjaman->count() }}</span>
                </div>
                <div class="card-body p-0">
                    <form action="{{ route('permohonan.admin.handover', $peminjaman->id) }}" method="POST" id="handoverForm">
                        @csrf
                        @foreach($peminjaman->detailPeminjaman as $i => $detail)
                            <div class="p-4 border-bottom book-row" data-index="{{ $i }}" data-buku-id="{{ $detail->buku_id }}">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="flex-shrink-0 bg-light rounded-3 d-flex align-items-center justify-content-center" style="width: 48px; height: 64px;">
                                        <i class="fa-solid fa-book fa-lg text-primary opacity-25"></i>
                                    </div>
                                    <div class="flex-grow-1">
                                        <h6 class="fw-bold mb-1">{{ $detail->buku?->judul ?? '-' }}</h6>
                                        <p class="text-muted small mb-2">{{ $detail->buku?->pengarang }}</p>

                                        {{-- Manual select --}}
                                        <select name="details[{{ $detail->id }}][eksemplar_id]" class="form-select form-select-sm eksemplar-select" data-buku-id="{{ $detail->buku_id }}" required>
                                            <option value="">— Pilih / Scan Eksemplar —</option>
                                            @foreach($bukuOptions[$detail->id] ?? [] as $eksemplar)
                                                <option value="{{ $eksemplar['id'] }}" data-barcode="{{ $eksemplar['nomor_barcode'] }}">
                                                    {{ $eksemplar['nomor_barcode'] }} ({{ $eksemplar['kondisi'] }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <i class="fa-solid fa-circle-check text-success fa-2x d-none check-icon"></i>
                                </div>
                            </div>
                        @endforeach

                        <div class="p-4">
                            <button type="submit" class="btn btn-success w-100 rounded-pill py-2" id="submitHandover">
                                <i class="fa-solid fa-check-double me-1"></i> Serahkan Buku
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Scanner --}}
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-4 sticky-top" style="top: 90px;">
                <div class="card-body p-4">
                    <h6 class="fw-bold mb-3"><i class="fa-solid fa-barcode me-2 text-primary"></i> Scan Barcode (Opsional)</h6>
                    <p class="text-muted small mb-3">Scan atau ketik barcode lalu tekan Enter. Kode yang ditempel juga langsung diperiksa.</p>
                    <div class="input-group mb-3">
                        <span class="input-group-text"><i class="fa-solid fa-barcode"></i></span>
                        <input type="text" id="barcodeInput" class="form-control" placeholder="Scan barcode..." autocomplete="off" maxlength="50">
                    </div>
                    <div id="scanResult" class="scan-area"></div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
$(function () {
    const $input = $('#barcodeInput');
    const $result = $('#scanResult');
    const totalItems = {{ $peminjaman->detailPeminjaman->count() }};

    function updateVerified() {
        const verified = $('.eksemplar-select').filter(function () {
            return $(this).val() !== '';
        }).length;
        $('#verifiedCount').text(verified + ' / ' + totalItems);
    }

    $input.focus();

    function verifyBarcode() {
        const code = $input.val().trim();
        if (!code) return;

        // Find matching option
        const $opt = $('.eksemplar-select option').filter(function () {
            return this.dataset.barcode === code;
        }).first();
        if ($opt.length) {
            const $select = $opt.closest('select');
            $select.val($opt.val()).trigger('change');
            $select.closest('.book-row').addClass('scan-success bg-success-subtle');
            $select.closest('.book-row').find('.check-icon').removeClass('d-none');
            $result.empty().append($('<div>').addClass('alert alert-success border-0 small').text($opt.closest('.book-row').find('h6').text() + ' — ' + code));
            $input.val('').focus();
            updateVerified();
        } else {
            $result.empty().append($('<div>').addClass('alert alert-danger border-0 small').text('Eksemplar tidak ditemukan untuk barcode: ' + code));
            $input.val('').focus();
        }
    }

    $input.on('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            verifyBarcode();
        }
    });
    $input.on('paste', function () { setTimeout(verifyBarcode, 0); });

    $('.eksemplar-select').on('change', function () {
        if ($(this).val()) {
            $(this).closest('.book-row').find('.check-icon').removeClass('d-none');
        } else {
            $(this).closest('.book-row').find('.check-icon').addClass('d-none');
        }
        updateVerified();
    });

    $('#handoverForm').on('submit', function (e) {
        const unverified = $('.eksemplar-select').filter(function () { return !$(this).val(); });
        if (unverified.length) {
            e.preventDefault();
            alert('Semua eksemplar wajib dipilih sebelum menyerahkan buku.');
        }
    });
});
</script>
@endpush
@endsection
