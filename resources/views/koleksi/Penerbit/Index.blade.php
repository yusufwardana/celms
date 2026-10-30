@extends('layouts.app')

@section('title', 'Penerbit')

@section('content')
<div class="fade-in">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h4 class="mb-0">
            <i class="bi bi-building me-2"></i>Penerbit
        </h4>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-secondary btn-sm" onclick="window.location.reload()">
                <i class="bi bi-arrow-clockwise me-1"></i>Refresh
            </button>
            @if(user_can('koleksi.penerbit.create'))
            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalTambah">
                <i class="bi bi-plus-lg me-1"></i>Tambah Penerbit
            </button>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover" id="table-penerbit" style="width:100%">
                    <thead>
                        <tr>
                            <th width="60">#</th>
                            <th>Nama</th>
                            <th>Kota</th>
                            <th>Telepon</th>
                            <th>Email</th>
                            <th width="120">Aksi</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</div>

@if(user_can('koleksi.penerbit.create'))
<!-- Modal Tambah -->
<div class="modal fade" id="modalTambah" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="form-tambah" method="POST" action="{{ route('koleksi.penerbit.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Tambah Penerbit</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Nama <span class="text-danger">*</span></label>
                        <input type="text" name="nama" class="form-control" maxlength="200" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Kota</label>
                        <input type="text" name="kota" class="form-control" maxlength="100">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Telepon</label>
                        <input type="text" name="telepon" class="form-control" maxlength="30">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" maxlength="100">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Alamat</label>
                        <textarea name="alamat" class="form-control" rows="2" maxlength="500"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

@if(user_can('koleksi.penerbit.edit'))
<!-- Modal Edit -->
<div class="modal fade" id="modalEdit" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="form-edit" method="POST">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h5 class="modal-title">Edit Penerbit</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Nama <span class="text-danger">*</span></label>
                        <input type="text" name="nama" id="edit-nama" class="form-control" maxlength="200" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Kota</label>
                        <input type="text" name="kota" id="edit-kota" class="form-control" maxlength="100">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Telepon</label>
                        <input type="text" name="telepon" id="edit-telepon" class="form-control" maxlength="30">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" id="edit-email" class="form-control" maxlength="100">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Alamat</label>
                        <textarea name="alamat" id="edit-alamat" class="form-control" rows="2" maxlength="500"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Update</button>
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
        var table = $('#table-penerbit').DataTable({
            processing: true,
            serverSide: true,
            ajax: "{{ route('koleksi.penerbit.index') }}",
            columns: [
                { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false },
                { data: 'nama', name: 'nama' },
                { data: 'kota', name: 'kota' },
                { data: 'telepon', name: 'telepon' },
                { data: 'email', name: 'email' },
                { data: 'action', name: 'action', orderable: false, searchable: false },
            ],
            order: [[1, 'asc']],
            language: {
                url: '//cdn.datatables.net/plug-ins/1.13.7/i18n/id.json'
            }
        });

        $('#form-tambah').on('submit', function(e) {
            e.preventDefault();
            $.ajax({
                url: $(this).attr('action'),
                method: 'POST',
                data: $(this).serialize(),
                success: function(res) {
                    $('#modalTambah').modal('hide');
                    $('#form-tambah')[0].reset();
                    table.ajax.reload();
                    Swal.fire('Berhasil', res.message || 'Penerbit berhasil ditambahkan.', 'success');
                },
                error: function(xhr) {
                    var msg = xhr.responseJSON?.message || 'Terjadi kesalahan.';
                    Swal.fire('Gagal', msg, 'error');
                }
            });
        });

        $('#form-edit').on('submit', function(e) {
            e.preventDefault();
            $.ajax({
                url: $(this).attr('action'),
                method: 'POST',
                data: $(this).serialize(),
                success: function(res) {
                    $('#modalEdit').modal('hide');
                    table.ajax.reload();
                    Swal.fire('Berhasil', res.message || 'Penerbit berhasil diperbarui.', 'success');
                },
                error: function(xhr) {
                    var msg = xhr.responseJSON?.message || 'Terjadi kesalahan.';
                    Swal.fire('Gagal', msg, 'error');
                }
            });
        });

        $(document).on('click', '.edit-btn', function() {
            var id = $(this).data('id');
            $.get('{{ route("koleksi.penerbit.show", "__id__") }}'.replace('__id__', id), function(data) {
                $('#form-edit').attr('action', '{{ route("koleksi.penerbit.update", "__id__") }}'.replace('__id__', id));
                $('#edit-nama').val(data.nama);
                $('#edit-kota').val(data.kota);
                $('#edit-telepon').val(data.telepon);
                $('#edit-email').val(data.email);
                $('#edit-alamat').val(data.alamat);
                $('#modalEdit').modal('show');
            });
        });

        $(document).on('click', '.delete-btn', function() {
            var id = $(this).data('id');
            Swal.fire({
                title: 'Konfirmasi',
                text: 'Hapus penerbit ini?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Ya, Hapus',
                cancelButtonText: 'Batal',
            }).then(function(result) {
                if (result.isConfirmed) {
                    $.ajax({
                        url: '{{ route("koleksi.penerbit.destroy", "__id__") }}'.replace('__id__', id),
                        method: 'POST',
                        data: {
                            _token: '{{ csrf_token() }}',
                            _method: 'DELETE'
                        },
                        success: function(res) {
                            table.ajax.reload();
                            Swal.fire('Berhasil', res.message || 'Penerbit berhasil dihapus.', 'success');
                        },
                        error: function(xhr) {
                            var msg = xhr.responseJSON?.message || 'Terjadi kesalahan.';
                            Swal.fire('Gagal', msg, 'error');
                        }
                    });
                }
            });
        });
    });
</script>
@endpush