@extends('layouts.app')

@section('title', 'Transaksi Peminjaman')

@section('content')
<div class="fade-in">
    <div class="mb-4 d-flex align-items-center gap-3">
        <a href="{{ route('sirkulasi.index') }}" class="btn btn-light rounded-circle shadow-sm" style="width: 40px; height: 40px; display: flex; align-items: center; justify-content: center;">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <div>
            <h3 class="fw-bold mb-0">Transaksi Peminjaman Baru</h3>
            <p class="text-muted mb-0">Scan kartu anggota dan barcode buku fisik.</p>
        </div>
    </div>

    @if(session('error'))
    <div class="alert alert-danger border-0 shadow-sm alert-dismissible fade show" role="alert">
        <i class="fa-solid fa-triangle-exclamation me-2"></i> {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    @endif

    <form action="{{ route('sirkulasi.peminjaman.store') }}" method="POST">
        @csrf
        <div class="row g-4">
            <!-- Data Peminjam -->
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm rounded-4 h-100 bg-primary-subtle border-primary">
                    <div class="card-body p-4">
                        <h6 class="fw-bold mb-4 text-primary"><i class="fa-solid fa-user-check me-2"></i> 1. Identitas Peminjam</h6>
                        
                        <div class="mb-3">
                            <label class="form-label fw-bold">Scan / Pilih Anggota</label>
                            <select name="anggota_id" class="form-select @error('anggota_id') is-invalid @enderror" id="selectAnggota" required>
                                <option value="">Cari NIS/NIP atau Nama...</option>
                                @foreach($anggotas as $anggota)
                                    <option value="{{ $anggota->id }}" data-tipe="{{ $anggota->tipe_anggota }}">
                                        {{ $anggota->nomor_anggota }} - {{ $anggota->user->name ?? '' }} ({{ strtoupper($anggota->tipe_anggota) }})
                                    </option>
                                @endforeach
                            </select>
                            @error('anggota_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="mb-3 mt-4">
                            <label class="form-label fw-bold">Keterangan / Catatan Tambahan</label>
                            <textarea name="keterangan" class="form-control" rows="3" placeholder="Opsional..."></textarea>
                        </div>
                        
                        <div class="alert alert-info border-0 mt-4 small">
                            <i class="fa-solid fa-circle-info me-1"></i> Masa pinjam standar adalah 7 hari kalender.
                        </div>
                    </div>
                </div>
            </div>

            <!-- Keranjang Buku -->
            <div class="col-lg-8">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-body p-4">
                        <h6 class="fw-bold mb-4"><i class="fa-solid fa-barcode me-2"></i> 2. Tambah Buku</h6>

                        <!-- Nav Tabs -->
                        <ul class="nav nav-tabs mb-3" id="tabInputBuku" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active" id="tab-scan" data-bs-toggle="tab" data-bs-target="#pane-scan" type="button" role="tab" aria-controls="pane-scan" aria-selected="true">
                                    <i class="fa-solid fa-barcode me-1"></i> Scan Barcode
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="tab-ketik" data-bs-toggle="tab" data-bs-target="#pane-ketik" type="button" role="tab" aria-controls="pane-ketik" aria-selected="false">
                                    <i class="fa-solid fa-keyboard me-1"></i> Ketik Kode
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="tab-cari" data-bs-toggle="tab" data-bs-target="#pane-cari" type="button" role="tab" aria-controls="pane-cari" aria-selected="false">
                                    <i class="fa-solid fa-magnifying-glass me-1"></i> Cari Buku
                                </button>
                            </li>
                        </ul>

                        <!-- Tab Content -->
                        <div class="tab-content" id="tabInputBukuContent">
                            <!-- Tab: Scan Barcode -->
                            <div class="tab-pane fade show active" id="pane-scan" role="tabpanel" aria-labelledby="tab-scan">
                                <div class="input-group">
                                    <span class="input-group-text bg-white border-end-0"><i class="fa-solid fa-barcode text-muted"></i></span>
                                    <input type="text" id="inputScanBarcode" class="form-control border-start-0 ps-0" placeholder="Arahkan kursor ke sini, lalu tembak barcode fisik buku..." autofocus>
                                    <button class="btn btn-primary px-4" type="button" id="btnScanBarcode">Tambahkan</button>
                                </div>
                                <small class="text-muted mt-1 d-block"><i class="fa-solid fa-circle-info me-1"></i> Scanner otomatis mengirim Enter setelah scan.</small>
                            </div>

                            <!-- Tab: Ketik Kode -->
                            <div class="tab-pane fade" id="pane-ketik" role="tabpanel" aria-labelledby="tab-ketik">
                                <div class="input-group">
                                    <span class="input-group-text bg-white border-end-0"><i class="fa-solid fa-keyboard text-muted"></i></span>
                                    <input type="text" id="inputKetikBarcode" class="form-control border-start-0 ps-0" placeholder="Ketik nomor barcode manual, misal EKS-001">
                                    <button class="btn btn-primary px-4" type="button" id="btnKetikBarcode">Tambahkan</button>
                                </div>
                                <small class="text-muted mt-1 d-block"><i class="fa-solid fa-circle-info me-1"></i> Tekan Enter untuk menambahkan.</small>
                            </div>

                            <!-- Tab: Cari Buku -->
                            <div class="tab-pane fade" id="pane-cari" role="tabpanel" aria-labelledby="tab-cari">
                                <div class="input-group mb-3">
                                    <span class="input-group-text bg-white border-end-0"><i class="fa-solid fa-magnifying-glass text-muted"></i></span>
                                    <input type="text" id="inputCariBuku" class="form-control border-start-0 ps-0" placeholder="Cari judul buku atau ISBN...">
                                    <button class="btn btn-primary px-4" type="button" id="btnCariBuku">Cari</button>
                                </div>

                                <div id="hasilPencarian" class="d-none">
                                    <div class="table-responsive" style="max-height: 250px; overflow-y: auto;">
                                        <table class="table table-sm table-hover align-middle border mb-0" id="tabelHasilCari">
                                            <thead class="table-light sticky-top">
                                                <tr>
                                                    <th>Barcode</th>
                                                    <th>Judul</th>
                                                    <th>Pengarang</th>
                                                    <th class="text-center">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody></tbody>
                                        </table>
                                    </div>
                                </div>
                                <div id="hasilKosong" class="d-none text-center text-muted py-3">
                                    <i class="fa-solid fa-inbox me-1"></i> Tidak ditemukan buku yang tersedia.
                                </div>
                                <div id="hasilLoading" class="d-none text-center text-muted py-3">
                                    <span class="spinner-border spinner-border-sm me-1" role="status"></span> Mencari...
                                </div>
                            </div>
                        </div>

                        <hr class="my-4">

                        <!-- Keranjang Pinjam -->
                        <h6 class="fw-bold mb-3"><i class="fa-solid fa-cart-shopping me-2"></i> Keranjang Pinjam <span class="badge bg-primary rounded-pill ms-1" id="badgeCount">0</span></h6>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle border" id="tabelKeranjang">
                                <thead class="table-light">
                                    <tr>
                                        <th width="20%">No. Barcode</th>
                                        <th width="65%">Judul Buku</th>
                                        <th width="15%" class="text-center">Hapus</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr id="emptyRow">
                                        <td colspan="3" class="text-center text-muted py-4">Belum ada buku yang ditambahkan.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="d-flex justify-content-end mt-4">
                            <button type="submit" class="btn btn-primary btn-lg rounded-pill px-5 shadow fw-bold" id="btnProses" disabled>
                                Proses Peminjaman <i class="fa-solid fa-arrow-right ms-2"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        const MAKS_PINJAM = {{ $maksimalPinjam }};
        const CARI_URL = "{{ route('sirkulasi.peminjaman.cari-eksemplar') }}";
        let items = []; // Array of {id, barcode, judul}

        // ============================================================
        // Helper: Tambah buku ke keranjang
        // ============================================================
        function tambahKeKeranjang(id, barcode, judul) {
            id = String(id);

            // Cek duplikasi
            if (items.find(item => item.id === id)) {
                Swal.fire('Duplikat', 'Buku ini sudah ada di keranjang pinjam.', 'warning');
                return false;
            }

            // Cek limit
            if (items.length >= MAKS_PINJAM) {
                Swal.fire('Batas Maksimal', `Anggota hanya boleh meminjam maksimal ${MAKS_PINJAM} buku.`, 'warning');
                return false;
            }

            items.push({ id: id, barcode: barcode, judul: judul });
            $('#emptyRow').hide();

            let html = `<tr id="row-${id}">
                <td><span class="fw-bold text-primary">${barcode}</span>
                    <input type="hidden" name="eksemplar_ids[]" value="${id}">
                </td>
                <td>${judul}</td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-danger btn-remove" data-id="${id}"><i class="fa-solid fa-times"></i></button>
                </td>
            </tr>`;
            $('#tabelKeranjang tbody').append(html);
            updateUI();
            return true;
        }

        function updateUI() {
            $('#badgeCount').text(items.length);
            $('#btnProses').prop('disabled', items.length === 0);
            if (items.length === 0) {
                $('#emptyRow').show();
            }
        }

        // ============================================================
        // Helper: Lookup barcode via AJAX
        // ============================================================
        function lookupBarcode(barcode, inputEl) {
            barcode = barcode.trim();
            if (barcode === '') return;

            $.ajax({
                url: CARI_URL,
                data: { mode: 'barcode', barcode: barcode },
                dataType: 'json',
                success: function(data) {
                    if (data.length > 0) {
                        let eks = data[0];
                        if (tambahKeKeranjang(eks.id, eks.nomor_barcode, eks.judul)) {
                            $(inputEl).val('').focus();
                        }
                    } else {
                        Swal.fire('Tidak Ditemukan', 'Barcode tidak ditemukan atau buku sedang tidak tersedia di rak.', 'error');
                    }
                },
                error: function() {
                    Swal.fire('Error', 'Gagal menghubungi server.', 'error');
                }
            });
        }

        // ============================================================
        // Tab 1: Scan Barcode
        // ============================================================
        $('#btnScanBarcode').click(function() {
            lookupBarcode($('#inputScanBarcode').val(), '#inputScanBarcode');
        });
        $('#inputScanBarcode').keypress(function(e) {
            if (e.which == 13) {
                e.preventDefault();
                $('#btnScanBarcode').click();
            }
        });

        // ============================================================
        // Tab 2: Ketik Kode
        // ============================================================
        $('#btnKetikBarcode').click(function() {
            lookupBarcode($('#inputKetikBarcode').val(), '#inputKetikBarcode');
        });
        $('#inputKetikBarcode').keypress(function(e) {
            if (e.which == 13) {
                e.preventDefault();
                $('#btnKetikBarcode').click();
            }
        });

        // ============================================================
        // Tab 3: Cari Buku (judul / ISBN)
        // ============================================================
        let searchTimer = null;

        function cariBuku() {
            let keyword = $('#inputCariBuku').val().trim();
            if (keyword.length < 2) {
                $('#hasilPencarian').addClass('d-none');
                $('#hasilKosong').addClass('d-none');
                $('#hasilLoading').addClass('d-none');
                return;
            }

            $('#hasilLoading').removeClass('d-none');
            $('#hasilPencarian').addClass('d-none');
            $('#hasilKosong').addClass('d-none');

            $.ajax({
                url: CARI_URL,
                data: { mode: 'search', q: keyword },
                dataType: 'json',
                success: function(data) {
                    $('#hasilLoading').addClass('d-none');

                    if (data.length === 0) {
                        $('#hasilKosong').removeClass('d-none');
                        $('#hasilPencarian').addClass('d-none');
                        return;
                    }

                    let tbody = '';
                    data.forEach(function(eks) {
                        let sudahDiKeranjang = items.find(item => item.id === String(eks.id));
                        let btnDisabled = sudahDiKeranjang ? 'disabled' : '';
                        let btnLabel = sudahDiKeranjang ? '<i class="fa-solid fa-check"></i>' : '<i class="fa-solid fa-plus"></i> Pilih';
                        let btnClass = sudahDiKeranjang ? 'btn-secondary' : 'btn-success';

                        tbody += `<tr>
                            <td><span class="fw-bold">${eks.nomor_barcode}</span></td>
                            <td>${eks.judul}<br><small class="text-muted">${eks.pengarang}</small></td>
                            <td>${eks.pengarang}</td>
                            <td class="text-center">
                                <button type="button" class="btn btn-sm ${btnClass} btn-pilih-eks" 
                                    data-id="${eks.id}" data-barcode="${eks.nomor_barcode}" data-judul="${eks.judul}"
                                    ${btnDisabled}>${btnLabel}</button>
                            </td>
                        </tr>`;
                    });

                    $('#tabelHasilCari tbody').html(tbody);
                    $('#hasilPencarian').removeClass('d-none');
                },
                error: function() {
                    $('#hasilLoading').addClass('d-none');
                    Swal.fire('Error', 'Gagal menghubungi server.', 'error');
                }
            });
        }

        $('#btnCariBuku').click(function() {
            cariBuku();
        });
        $('#inputCariBuku').keypress(function(e) {
            if (e.which == 13) {
                e.preventDefault();
                cariBuku();
            }
        });
        // Auto-search after 500ms typing
        $('#inputCariBuku').on('input', function() {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(cariBuku, 500);
        });

        // Pilih dari hasil pencarian
        $('body').on('click', '.btn-pilih-eks', function() {
            let btn = $(this);
            let id = btn.data('id');
            let barcode = btn.data('barcode');
            let judul = btn.data('judul');

            if (tambahKeKeranjang(id, barcode, judul)) {
                btn.prop('disabled', true).removeClass('btn-success').addClass('btn-secondary').html('<i class="fa-solid fa-check"></i>');
            }
        });

        // ============================================================
        // Hapus dari keranjang
        // ============================================================
        $('body').on('click', '.btn-remove', function() {
            let id = String($(this).data('id'));
            $(`#row-${id}`).remove();
            items = items.filter(item => item.id !== id);
            updateUI();

            // Re-enable button in search results if visible
            $(`.btn-pilih-eks[data-id="${id}"]`).prop('disabled', false).removeClass('btn-secondary').addClass('btn-success').html('<i class="fa-solid fa-plus"></i> Pilih');
        });

        // ============================================================
        // Focus on tab switch
        // ============================================================
        $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function(e) {
            let target = $(e.target).attr('data-bs-target');
            if (target === '#pane-scan') $('#inputScanBarcode').focus();
            if (target === '#pane-ketik') $('#inputKetikBarcode').focus();
            if (target === '#pane-cari') $('#inputCariBuku').focus();
        });
    });
</script>
@endpush