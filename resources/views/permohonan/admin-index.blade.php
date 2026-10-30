@extends('layouts.app')

@section('title', 'Dashboard Permohonan')

@push('styles')
<style>
    .stat-card { border-radius: 1rem; }
    .stat-card .stat-body { padding: 1.25rem 1.5rem; }
</style>
@endpush

@section('content')
<div class="fade-in">
    <div class="mb-4">
        <h3 class="fw-bold mb-0"><i class="fa-solid fa-clipboard-list me-2 text-primary"></i> Dashboard Permohonan</h3>
        <p class="text-muted mb-0">{{ user_can('permohonan.admin.approve') ? 'Kelola permohonan peminjaman dari anggota.' : 'Lihat permohonan peminjaman dari anggota.' }}</p>
    </div>

    {{-- Stat Cards --}}
    <div class="row g-3 mb-4">
        <div class="col-xl col-lg-4 col-md-6">
            <div class="card stat-card border-0 shadow-sm bg-warning-subtle">
                <div class="stat-body d-flex align-items-center gap-3">
                    <div class="bg-warning text-white rounded-3 d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                        <i class="fa-solid fa-hourglass-half fa-lg"></i>
                    </div>
                    <div>
                        <p class="text-muted small mb-0">Menunggu</p>
                        <h4 class="fw-bold mb-0">{{ $stats['menunggu'] }}</h4>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl col-lg-4 col-md-6">
            <div class="card stat-card border-0 shadow-sm bg-primary-subtle">
                <div class="stat-body d-flex align-items-center gap-3">
                    <div class="bg-primary text-white rounded-3 d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                        <i class="fa-solid fa-circle-check fa-lg"></i>
                    </div>
                    <div>
                        <p class="text-muted small mb-0">Disetujui</p>
                        <h4 class="fw-bold mb-0">{{ $stats['disetujui'] }}</h4>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl col-lg-4 col-md-6">
            <div class="card stat-card border-0 shadow-sm" style="background: #d7f4f95f;">

                <div class="stat-body d-flex align-items-center gap-3">
                    <div class="bg-info text-white rounded-3 d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                        <i class="fa-solid fa-box-open fa-lg"></i>

                    </div>
                    <div>
                        <p class="text-muted small mb-0">Siap Diambil</p>
                        <h4 class="fw-bold mb-0">{{ $stats['siap_diambil'] }}</h4>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl col-lg-4 col-md-6">
            <div class="card stat-card border-0 shadow-sm bg-success-subtle">
                <div class="stat-body d-flex align-items-center gap-3">
                    <div class="bg-success text-white rounded-3 d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                        <i class="fa-solid fa-book-bookmark fa-lg"></i>
                    </div>
                    <div>
                        <p class="text-muted small mb-0">Dipinjam</p>
                        <h4 class="fw-bold mb-0">{{ $stats['sedang_dipinjam'] }}</h4>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl col-lg-4 col-md-6">
            <div class="card stat-card border-0 shadow-sm bg-danger-subtle">
                <div class="stat-body d-flex align-items-center gap-3">
                    <div class="bg-danger text-white rounded-3 d-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                        <i class="fa-solid fa-clock fa-lg"></i>
                    </div>
                    <div>
                        <p class="text-muted small mb-0">Terlambat</p>
                        <h4 class="fw-bold mb-0">{{ $stats['terlambat'] }}</h4>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- DataTable --}}
    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-header bg-transparent py-3 d-flex align-items-center justify-content-between">
            <h6 class="fw-bold mb-0"><i class="fa-solid fa-list me-2"></i> Daftar Permohonan</h6>
        </div>
        <div class="card-body">
            <table id="tablePermohonan" class="table table-hover w-100" style="width:100%;">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>No. Tiket</th>
                        <th>Peminjam</th>
                        <th>Jumlah</th>
                        <th>Tanggal</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

@push('scripts')
<script>
$(function () {
    $('#tablePermohonan').DataTable({
        processing: true,
        serverSide: true,
        ajax: "{{ route('permohonan.admin.index') }}",
        columns: [
            { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false },
            { data: 'tiket', name: 'tiket' },
            { data: 'peminjam', name: 'peminjam', orderable: false },
            { data: 'jumlah_buku', name: 'jumlah_buku', orderable: false },
            { data: 'tanggal', name: 'tanggal', orderable: false },
            { data: 'status_badge', name: 'status_badge', orderable: false },
            { data: 'action', name: 'action', orderable: false, searchable: false },
        ],
    });
});
</script>
@endpush
@endsection