@extends('layouts.app')

@section('title', 'Kategori Buku')

@section('content')
<div class="fade-in">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">Kategori Buku</h3>
            <p class="text-muted mb-0">{{ user_can('koleksi.kategori.create') || user_can('koleksi.kategori.edit') || user_can('koleksi.kategori.delete') ? 'Kelola kategori DDC untuk klasifikasi koleksi.' : 'Lihat kategori DDC untuk klasifikasi koleksi.' }}</p>
        </div>
        @if(user_can('koleksi.kategori.create'))<button type="button" class="btn btn-primary rounded-pill shadow-sm px-4" id="btn-tambah">
            <i class="fa-solid fa-plus me-2"></i> Tambah Kategori
        </button>@endif
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-4 border-0 shadow-sm" role="alert">
            <i class="fa-solid fa-circle-check me-2"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show rounded-4 border-0 shadow-sm" role="alert">
            <i class="fa-solid fa-circle-exclamation me-2"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body">
            <div class="table-responsive">
                <table id="kategori-table" class="table table-hover align-middle mb-0" style="width:100%">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Kode DDC</th>
                            <th>Nama Kategori</th>
                            <th>Jumlah Buku</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- Modal Form Create/Edit --}}
@if(user_can('koleksi.kategori.create') || user_can('koleksi.kategori.edit'))<div class="modal fade" id="modalKategori" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content rounded-4">
            <form id="form-kategori" method="POST">
                @csrf
                <input type="hidden" name="_method" id="form-method" value="POST">
                <div class="modal-header border-0">
                    <h5 class="modal-title fw-bold" id="modal-title">Tambah Kategori</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Kode DDC <span class="text-danger">*</span></label>
                        <input type="text" name="kode_ddc" id="kode_ddc" class="form-control rounded-pill"
                               maxlength="20" required placeholder="Contoh: 000">
                        <div class="form-text">Kode Dewey Decimal Classification (maks. 20 karakter).</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Nama Kategori <span class="text-danger">*</span></label>
                        <input type="text" name="nama_kategori" id="nama_kategori" class="form-control rounded-pill"
                               maxlength="100" required placeholder="Contoh: Karya Umum">
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light rounded-pill" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4">
                        <i class="fa-solid fa-save me-1"></i> Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>@endif

{{-- Modal Hapus --}}
@if(user_can('koleksi.kategori.delete'))<div class="modal fade" id="modalHapus" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content rounded-4">
            <form id="form-hapus" method="POST">
                @csrf
                @method('DELETE')
                <div class="modal-header border-0">
                    <h5 class="modal-title fw-bold">Hapus Kategori</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Apakah Anda yakin ingin menghapus kategori <strong id="hapus-nama"></strong>?</p>
                    <p class="text-muted small mb-0">Kategori yang masih terikat buku tidak dapat dihapus.</p>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light rounded-pill" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger rounded-pill px-4">
                        <i class="fa-solid fa-trash me-1"></i> Hapus
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>@endif
@endsection

@push('scripts')
<script>
$(function() {
    var table = $('#kategori-table').DataTable({
        processing: true,
        serverSide: true,
        ajax: '{{ route("koleksi.kategori.index") }}',
        columns: [
            { data: 'DT_RowIndex', name: 'DT_RowIndex', orderable: false, searchable: false },
            { data: 'kode_ddc', name: 'kode_ddc' },
            { data: 'nama_kategori', name: 'nama_kategori' },
            { data: 'jumlah_buku', name: 'buku_count', searchable: false },
            { data: 'action', name: 'action', orderable: false, searchable: false }
        ],
        order: [[1, 'asc']],
        language: {
            url: '//cdn.datatables.net/plug-ins/2.0.0/i18n/id.json'
        }
    });

    // Tambah
    $('#btn-tambah').on('click', function() {
        $('#modal-title').text('Tambah Kategori');
        $('#form-kategori').attr('action', '{{ route("koleksi.kategori.store") }}');
        $('#form-method').val('POST');
        $('#kode_ddc').val('');
        $('#nama_kategori').val('');
        $('#modalKategori').modal('show');
    });

    // Edit
    $(document).on('click', '.btn-edit', function() {
        var id = $(this).data('id');
        var kode = $(this).data('kode');
        var nama = $(this).data('nama');

        $('#modal-title').text('Edit Kategori');
        $('#form-kategori').attr('action', '/koleksi/kategori/' + id);
        $('#form-method').val('PUT');
        $('#kode_ddc').val(kode);
        $('#nama_kategori').val(nama);
        $('#modalKategori').modal('show');
    });

    // Hapus
    $(document).on('click', '.btn-delete', function() {
        var id = $(this).data('id');
        var nama = $(this).data('nama');

        $('#form-hapus').attr('action', '/koleksi/kategori/' + id);
        $('#hapus-nama').text(nama);
        $('#modalHapus').modal('show');
    });
});
</script>
@endpush