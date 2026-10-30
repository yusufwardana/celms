@extends('layouts.app')

@section('title', 'Denda & Keterlambatan')

@section('content')
<div class="fade-in">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">Denda & Keterlambatan</h3>
            <p class="text-muted mb-0">{{ user_can('sirkulasi.denda.approve') ? 'Kelola pembayaran dan pembebasan denda anggota.' : 'Lihat data denda dan keterlambatan anggota.' }}</p>
        </div>
        <div class="d-flex gap-2">
            @if(user_can('sirkulasi.denda.print'))<a href="{{ route('sirkulasi.denda.export', request()->query()) }}" class="btn btn-outline-success rounded-pill shadow-sm px-4">
                <i class="fa-solid fa-file-excel me-2"></i> Export Excel
            </a>@endif
        </div>
    </div>

    <!-- Statistik -->
    <div class="row g-4 mb-4">
        <div class="col-md-3">
            <div class="card bg-danger text-white border-0 shadow-sm rounded-4 h-100 p-3">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50 text-uppercase fw-bold mb-2">Belum Lunas</h6>
                        <h3 class="fw-bold mb-0">Rp {{ number_format($stats['belum_lunas'], 0, ',', '.') }}</h3>
                        <small>{{ $stats['jumlah_belum_lunas'] }} transaksi</small>
                    </div>
                    <i class="fa-solid fa-circle-exclamation fs-1 opacity-50"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-success text-white border-0 shadow-sm rounded-4 h-100 p-3">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50 text-uppercase fw-bold mb-2">Lunas Bulan Ini</h6>
                        <h3 class="fw-bold mb-0">Rp {{ number_format($stats['lunas_bulan_ini'], 0, ',', '.') }}</h3>
                    </div>
                    <i class="fa-solid fa-check-circle fs-1 opacity-50"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-info text-white border-0 shadow-sm rounded-4 h-100 p-3">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50 text-uppercase fw-bold mb-2">Total Dibebaskan</h6>
                        <h3 class="fw-bold mb-0">Rp {{ number_format($stats['waived'], 0, ',', '.') }}</h3>
                    </div>
                    <i class="fa-solid fa-hand-holding-heart fs-1 opacity-50"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-secondary text-white border-0 shadow-sm rounded-4 h-100 p-3">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-white-50 text-uppercase fw-bold mb-2">Total Akumulasi</h6>
                        <h3 class="fw-bold mb-0">Rp {{ number_format($stats['total_denda'], 0, ',', '.') }}</h3>
                    </div>
                    <i class="fa-solid fa-coins fs-1 opacity-50"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter -->
    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-body">
            <form id="filter-form" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Status</label>
                    <select name="status" id="filter-status" class="form-select rounded-pill">
                        <option value="">Semua Status</option>
                        <option value="belum_lunas">Belum Lunas</option>
                        <option value="lunas">Lunas</option>
                        <option value="waived">Dibebaskan</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Dari Tanggal</label>
                    <input type="date" name="tanggal_dari" id="filter-dari" class="form-control rounded-pill">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Sampai Tanggal</label>
                    <input type="date" name="tanggal_sampai" id="filter-sampai" class="form-control rounded-pill">
                </div>
                <div class="col-md-3">
                    <button type="button" id="btn-filter" class="btn btn-primary rounded-pill w-100">
                        <i class="fa-solid fa-filter me-1"></i> Filter
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Tabel Denda -->
    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body">
            <div class="table-responsive">
                <table id="denda-table" class="table table-hover align-middle mb-0" style="width:100%">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Anggota</th>
                            <th>Buku / Transaksi</th>
                            <th>Keterlambatan</th>
                            <th>Nominal</th>
                            <th>Status</th>
                            <th>Tanggal</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</div>

@if(user_can('sirkulasi.denda.approve'))
<!-- Modal Bayar -->
<div class="modal fade" id="modalBayar" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content rounded-4">
            <form id="form-bayar" method="POST">
                @csrf
                <div class="modal-header border-0">
                    <h5 class="modal-title fw-bold">Konfirmasi Pembayaran Denda</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Apakah Anda yakin ingin mengkonfirmasi pembayaran denda ini?</p>
                    <div class="mb-3">
                        <label class="form-label">Catatan (opsional)</label>
                        <textarea name="catatan" class="form-control rounded-3" rows="2" maxlength="500"></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light rounded-pill" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success rounded-pill px-4">
                        <i class="fa-solid fa-check me-1"></i> Konfirmasi Lunas
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Waive -->
<div class="modal fade" id="modalWaive" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content rounded-4">
            <form id="form-waive" method="POST">
                @csrf
                <div class="modal-header border-0">
                    <h5 class="modal-title fw-bold">Bebaskan Denda</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Anda akan membebaskan denda ini. Tindakan ini tidak dapat dibatalkan.</p>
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

@push('scripts')
<script>
$(function() {
    var table = $('#denda-table').DataTable({
        processing: true,
        serverSide: true,
        ajax: {
            url: '{{ route("sirkulasi.denda.index") }}',
            data: function(d) {
                d.status = $('#filter-status').val();
                d.tanggal_dari = $('#filter-dari').val();
                d.tanggal_sampai = $('#filter-sampai').val();
            }
        },
        columns: [
            { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false },
            { data: 'anggota_info', name: 'anggota.user.name' },
            { data: 'buku_info', name: 'detailPeminjaman.eksemplar.buku.judul' },
            { data: 'keterlambatan', name: 'jumlah_hari_terlambat' },
            { data: 'nominal', name: 'total_denda' },
            { data: 'status_badge', name: 'status_pembayaran' },
            { data: 'created_at', name: 'created_at' },
            { data: 'action', name: 'action', orderable: false, searchable: false }
        ],
        order: [[6, 'desc']],
        language: {
            url: '//cdn.datatables.net/plug-ins/2.0.0/i18n/id.json'
        }
    });

    $('#btn-filter').on('click', function() {
        table.draw();
    });

    // Bayar
    $(document).on('click', '.btn-bayar', function() {
        var id = $(this).data('id');
        $('#form-bayar').attr('action', '/sirkulasi/denda/' + id + '/bayar');
        $('#modalBayar').modal('show');
    });

    // Waive
    $(document).on('click', '.btn-waive', function() {
        var id = $(this).data('id');
        $('#form-waive').attr('action', '/sirkulasi/denda/' + id + '/waive');
        $('#modalWaive').modal('show');
    });
});
</script>
@endpush