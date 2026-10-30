@extends('layouts.app')

@section('title', 'Eksemplar - ' . $buku->judul)

@push('css')
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
@endpush

@section('content')
<div class="fade-in">
    <div class="mb-4 d-flex align-items-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-3">
            <a href="{{ route('koleksi.buku.show', $buku) }}" class="btn btn-light rounded-circle shadow-sm" style="width: 40px; height: 40px; display: flex; align-items: center; justify-content: center;">
                <i class="fa-solid fa-arrow-left"></i>
            </a>
            <div>
                <h3 class="fw-bold mb-0">Eksemplar Buku</h3>
                <small class="text-muted">{{ $buku->judul }}</small>
            </div>
        </div>
        @if(user_can('koleksi.buku.create'))
        <button class="btn btn-primary rounded-pill shadow-sm px-4" data-bs-toggle="modal" data-bs-target="#eksemplarModal">
            <i class="fa-solid fa-plus me-2"></i> Tambah Eksemplar
        </button>
        @endif
    </div>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4">
            <div class="table-responsive">
                <table class="table table-hover align-middle" id="eksemplar-table">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>No. Barcode</th>
                            <th>Tgl Pengadaan</th>
                            <th>Asal Pengadaan</th>
                            <th>Harga</th>
                            <th>Kondisi</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</div>

@if(user_can('koleksi.buku.create') || user_can('koleksi.buku.edit'))
<!-- Modal Form -->
<div class="modal fade" id="eksemplarModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="eksemplar-form" method="POST" action="{{ route('koleksi.buku.eksemplar.store', $buku) }}">
            @csrf
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="eksemplarModalTitle">Tambah Eksemplar</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="_method" id="eksemplar-method" value="POST">

                    <div class="mb-3">
                        <label class="form-label">No. Barcode <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="nomor_barcode" id="input-nomor-barcode" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Tanggal Pengadaan</label>
                        <input type="date" class="form-control" name="tanggal_pengadaan" id="input-tanggal-pengadaan">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Asal Pengadaan</label>
                        <input type="text" class="form-control" name="asal_pengadaan" id="input-asal-pengadaan">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Harga</label>
                        <input type="number" step="0.01" min="0" class="form-control" name="harga" id="input-harga">
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Kondisi <span class="text-danger">*</span></label>
                            <select class="form-select" name="kondisi" id="input-kondisi" required>
                                <option value="baik">Baik</option>
                                <option value="rusak_ringan">Rusak Ringan</option>
                                <option value="rusak_berat">Rusak Berat</option>
                                <option value="tidak_layak">Tidak Layak</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status Sirkulasi <span class="text-danger">*</span></label>
                            <select class="form-select" name="status_sirkulasi" id="input-status-sirkulasi" required>
                                <option value="tersedia">Tersedia</option>
                                <option value="dipesan">Dipesan</option>
                                <option value="dipinjam">Dipinjam</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </div>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>
<script>
    $(function () {
        const bukuId = {{ $buku->id }};

        const table = $('#eksemplar-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: '{{ route('koleksi.buku.eksemplar.index', $buku) }}',
            columns: [
                { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false },
                { data: 'nomor_barcode', name: 'nomor_barcode' },
                { data: 'tanggal_pengadaan', name: 'tanggal_pengadaan' },
                { data: 'asal_pengadaan', name: 'asal_pengadaan' },
                { data: 'harga', name: 'harga' },
                { data: 'kondisi', name: 'kondisi' },
                { data: 'status_sirkulasi', name: 'status_sirkulasi' },
                { data: 'action', name: 'action', orderable: false, searchable: false },
            ],
            order: [[1, 'asc']],
        });

        $('#eksemplarModal').on('show.bs.modal', function () {
            $('#eksemplar-form')[0].reset();
            $('#eksemplar-method').val('POST');
            $('#eksemplar-form').attr('action', '{{ route('koleksi.buku.eksemplar.store', $buku) }}');
            $('#eksemplarModalTitle').text('Tambah Eksemplar');
        });

        $(document).on('click', '.btn-edit', function () {
            const id = $(this).data('id');
            $('#eksemplar-method').val('PUT');
            $('#eksemplar-form').attr('action', `/koleksi/buku/${bukuId}/eksemplar/${id}`);
            $('#eksemplarModalTitle').text('Edit Eksemplar');
            $('#input-nomor-barcode').val($(this).data('nomor-barcode'));
            $('#input-tanggal-pengadaan').val($(this).data('tanggal-pengadaan') || '');
            $('#input-asal-pengadaan').val($(this).data('asal-pengadaan'));
            $('#input-harga').val($(this).data('harga'));
            $('#input-kondisi').val($(this).data('kondisi'));
            $('#input-status-sirkulasi').val($(this).data('status-sirkulasi'));
            $('#eksemplarModal').modal('show');
        });

        $(document).on('click', '.btn-delete', function () {
            const id = $(this).data('id');
            if (!confirm('Yakin ingin menghapus eksemplar ini?')) return;

            $.ajax({
                url: `/koleksi/buku/${bukuId}/eksemplar/${id}`,
                type: 'DELETE',
                data: { _token: '{{ csrf_token() }}' },
                success: function () {
                    table.ajax.reload();
                },
            });
        });
    });
</script>
@endpush