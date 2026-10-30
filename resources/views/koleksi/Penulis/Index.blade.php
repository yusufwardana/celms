@extends('layouts.app')

@section('title', 'Penulis')

@section('content')
<div class="fade-in">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0"><i class="bi bi-person-badge me-2"></i>Data Penulis</h4>
    @if(user_can('koleksi.penulis.create'))
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalPenulis">
            <i class="bi bi-plus-lg me-1"></i>Tambah Penulis
        </button>
    @endif
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover datatable" id="table-penulis">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama</th>
                            <th>Biografi</th>
                            <th width="120">Aksi</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</div>

@if(user_can('koleksi.penulis.create') || user_can('koleksi.penulis.edit'))
<!-- Modal Create/Edit -->
<div class="modal fade" id="modalPenulis" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="formPenulis" autocomplete="off">
                @csrf
                <input type="hidden" name="id" id="penulisId">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Tambah Penulis</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="nama_penulis" class="form-label">Nama Penulis <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="nama_penulis" name="nama_penulis" maxlength="255" required placeholder="Masukkan nama penulis">
                        <div class="invalid-feedback"></div>
                    </div>
                    <div class="mb-3">
                        <label for="bio" class="form-label">Biografi</label>
                        <textarea class="form-control" id="bio" name="bio" rows="3" placeholder="Biografi singkat penulis (opsional)"></textarea>
                        <div class="invalid-feedback"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btnSubmit">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

@push('scripts')
<script>
$(function () {
    const modal = document.getElementById('modalPenulis');
    const form = document.getElementById('formPenulis');
    const modalTitle = document.getElementById('modalTitle');
    const penulisId = document.getElementById('penulisId');
    const namaInput = document.getElementById('nama_penulis');
    const bioInput = document.getElementById('bio');
    const btnSubmit = document.getElementById('btnSubmit');

    const table = $('#table-penulis').DataTable({
        processing: true,
        serverSide: true,
        ajax: '{{ route("koleksi.penulis.index") }}',
        columns: [
            { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false },
            { data: 'nama_penulis', name: 'nama_penulis' },
            { data: 'bio', name: 'bio', orderable: false, searchable: false },
            { data: 'action', name: 'action', orderable: false, searchable: false },
        ],
        order: [[1, 'asc']],
        language: {
            url: '{{ asset("vendor/datatables/id.json") }}'
        }
    });

    modal.addEventListener('hidden.bs.modal', function () {
        form.reset();
        penulisId.value = '';
        modalTitle.textContent = 'Tambah Penulis';
        btnSubmit.textContent = 'Simpan';
        form.classList.remove('was-validated');
        [namaInput, bioInput].forEach(el => el.classList.remove('is-invalid'));
    });

    $('#formPenulis').on('submit', function (e) {
        e.preventDefault();
        form.classList.remove('was-validated');

        const id = penulisId.value;
        const url = id
            ? '{{ route("koleksi.penulis.update", "__id__") }}'.replace('__id__', id)
            : '{{ route("koleksi.penulis.store") }}';
        const method = id ? 'PUT' : 'POST';

        $.ajax({
            url: url,
            method: method,
            data: $(this).serialize(),
            beforeSend: function () {
                btnSubmit.disabled = true;
                btnSubmit.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Menyimpan...';
            },
            success: function (res) {
                Swal.fire('Berhasil!', res.message, 'success');
                const bsModal = bootstrap.Modal.getInstance(modal);
                bsModal.hide();
                table.ajax.reload();
            },
            error: function (xhr) {
                btnSubmit.disabled = false;
                btnSubmit.innerHTML = 'Simpan';
                if (xhr.status === 422) {
                    const errors = xhr.responseJSON.errors;
                    Object.keys(errors).forEach(function (key) {
                        const input = document.getElementById(key);
                        if (input) {
                            input.classList.add('is-invalid');
                            input.nextElementSibling.textContent = errors[key][0];
                        }
                    });
                } else {
                    Swal.fire('Gagal!', xhr.responseJSON?.message || 'Terjadi kesalahan.', 'error');
                }
            }
        });
    });

    $(document).on('click', '.btn-edit', function () {
        const id = $(this).data('id');
        $.get('{{ route("koleksi.penulis.show", "__id__") }}'.replace('__id__', id), function (data) {
            modalTitle.textContent = 'Edit Penulis';
            penulisId.value = data.id;
            namaInput.value = data.nama_penulis;
            bioInput.value = data.bio || '';
            btnSubmit.textContent = 'Update';
            const bsModal = new bootstrap.Modal(modal);
            bsModal.show();
        });
    });

    $(document).on('click', '.btn-delete', function () {
        const id = $(this).data('id');
        Swal.fire({
            title: 'Hapus Penulis?',
            text: 'Data yang dihapus tidak dapat dikembalikan.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Ya, Hapus!',
            cancelButtonText: 'Batal'
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: '{{ route("koleksi.penulis.destroy", "__id__") }}'.replace('__id__', id),
                    method: 'DELETE',
                    data: { _token: '{{ csrf_token() }}' },
                    success: function (res) {
                        Swal.fire('Terhapus!', res.message, 'success');
                        table.ajax.reload();
                    },
                    error: function (xhr) {
                        Swal.fire('Gagal!', xhr.responseJSON?.message || 'Terjadi kesalahan.', 'error');
                    }
                });
            }
        });
    });
});
</script>
@endpush
@endsection