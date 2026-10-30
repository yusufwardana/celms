@extends('layouts.app')

@section('title', 'Inventaris')

@section('content')
<div class="fade-in">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0"><i class="bi bi-box-seam me-2"></i>Data Inventaris</h4>
        <div>
            @if(user_can('koleksi.inventaris.export_excel'))
            <a href="{{ route('koleksi.inventaris.export') }}" class="btn btn-success me-1">
                <i class="bi bi-file-earmark-excel me-1"></i>Export
            </a>
            @endif
            @if(user_can('koleksi.inventaris.create'))
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalInventaris">
                <i class="bi bi-plus-lg me-1"></i>Tambah
            </button>
            @endif
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover datatable" id="table-inventaris">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>No. Inventaris</th>
                            <th>Nama Barang</th>
                            <th>Kategori</th>
                            <th>Jumlah</th>
                            <th>Kondisi</th>
                            <th>Tahun</th>
                            <th width="120">Aksi</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</div>

@if(user_can('koleksi.inventaris.create') || user_can('koleksi.inventaris.edit'))
<!-- Modal Create/Edit -->
<div class="modal fade" id="modalInventaris" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="formInventaris" autocomplete="off">
                @csrf
                <input type="hidden" name="id" id="inventarisId">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Tambah Inventaris</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="nomor_inventaris" class="form-label">No. Inventaris <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="nomor_inventaris" name="nomor_inventaris" maxlength="50" required>
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="nama_barang" class="form-label">Nama Barang <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="nama_barang" name="nama_barang" maxlength="255" required>
                            <div class="invalid-feedback"></div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="kategori_barang" class="form-label">Kategori <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="kategori_barang" name="kategori_barang" maxlength="100" required>
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="jumlah" class="form-label">Jumlah <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" id="jumlah" name="jumlah" min="1" required>
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="kondisi" class="form-label">Kondisi <span class="text-danger">*</span></label>
                            <select class="form-select" id="kondisi" name="kondisi" required>
                                <option value="baik">Baik</option>
                                <option value="rusak_ringan">Rusak Ringan</option>
                                <option value="rusak_berat">Rusak Berat</option>
                                <option value="tidak_layak">Tidak Layak</option>
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="tahun_pengadaan" class="form-label">Tahun Pengadaan</label>
                            <input type="number" class="form-control" id="tahun_pengadaan" name="tahun_pengadaan" min="1900" max="2099">
                            <div class="invalid-feedback"></div>
                        </div>
                        <div class="col-md-8 mb-3">
                            <label for="sumber_dana" class="form-label">Sumber Dana</label>
                            <input type="text" class="form-control" id="sumber_dana" name="sumber_dana" maxlength="100">
                            <div class="invalid-feedback"></div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="keterangan" class="form-label">Keterangan</label>
                        <textarea class="form-control" id="keterangan" name="keterangan" rows="2"></textarea>
                        <div class="invalid-feedback"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btnSave">
                        <span class="spinner-border spinner-border-sm d-none me-1" role="status"></span>Simpan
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
$(function () {
    const table = $('#table-inventaris').DataTable({
        processing: true,
        serverSide: true,
        ajax: '{{ route("koleksi.inventaris.data") }}',
        columns: [
            { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false },
            { data: 'nomor_inventaris', name: 'nomor_inventaris' },
            { data: 'nama_barang', name: 'nama_barang' },
            { data: 'kategori_barang', name: 'kategori_barang' },
            { data: 'jumlah', name: 'jumlah' },
            { data: 'kondisi', name: 'kondisi' },
            { data: 'tahun_pengadaan', name: 'tahun_pengadaan' },
            { data: 'action', name: 'action', orderable: false, searchable: false }
        ]
    });

    const modal = $('#modalInventaris');
    const form  = $('#formInventaris');

    function resetForm() {
        form[0].reset();
        $('#inventarisId').val('');
        $('#modalTitle').text('Tambah Inventaris');
        form.find('.is-invalid').removeClass('is-invalid');
    }

    modal.on('hidden.bs.modal', resetForm);

    // Edit
    $(document).on('click', '.btn-edit', function () {
        const id = $(this).data('id');
        $.getJSON('{{ url("koleksi/inventaris") }}/' + id, function (res) {
            const d = res.data;
            $('#inventarisId').val(d.id);
            $('#nomor_inventaris').val(d.nomor_inventaris);
            $('#nama_barang').val(d.nama_barang);
            $('#kategori_barang').val(d.kategori_barang);
            $('#jumlah').val(d.jumlah);
            $('#kondisi').val(d.kondisi);
            $('#tahun_pengadaan').val(d.tahun_pengadaan);
            $('#sumber_dana').val(d.sumber_dana);
            $('#keterangan').val(d.keterangan);
            $('#modalTitle').text('Edit Inventaris');
            modal.modal('show');
        });
    });

    // Save
    form.on('submit', function (e) {
        e.preventDefault();
        const id   = $('#inventarisId').val();
        const url  = id ? '{{ url("koleksi/inventaris") }}/' + id : '{{ route("koleksi.inventaris.store") }}';
        const type = id ? 'PUT' : 'POST';

        $.ajax({
            url, type,
            data: form.serialize(),
            beforeSend() { $('#btnSave .spinner-border').removeClass('d-none'); },
            success(res) {
                modal.modal('hide');
                table.ajax.reload(null, false);
                Swal.fire({ icon: 'success', title: 'Berhasil', text: res.message, timer: 1500, showConfirmButton: false });
            },
            error(xhr) {
                if (xhr.status === 422) {
                    const errors = xhr.responseJSON.errors;
                    form.find('.is-invalid').removeClass('is-invalid');
                    Object.keys(errors).forEach(k => {
                        const el = form.find('[name="' + k + '"]');
                        el.addClass('is-invalid').siblings('.invalid-feedback').text(errors[k][0]);
                    });
                }
            },
            complete() { $('#btnSave .spinner-border').addClass('d-none'); }
        });
    });

    // Delete
    $(document).on('click', '.btn-delete', function () {
        const id = $(this).data('id');
        Swal.fire({
            title: 'Hapus inventaris ini?', icon: 'warning',
            showCancelButton: true, confirmButtonColor: '#d33', confirmButtonText: 'Hapus', cancelButtonText: 'Batal'
        }).then(r => {
            if (r.isConfirmed) {
                $.ajax({
                    url: '{{ url("koleksi/inventaris") }}/' + id,
                    type: 'DELETE',
                    data: { _token: '{{ csrf_token() }}' },
                    success(res) {
                        table.ajax.reload(null, false);
                        Swal.fire({ icon: 'success', title: 'Dihapus', text: res.message, timer: 1500, showConfirmButton: false });
                    }
                });
            }
        });
    });
});
</script>
@endpush