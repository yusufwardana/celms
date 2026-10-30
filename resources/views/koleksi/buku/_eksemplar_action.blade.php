<div class="d-flex gap-1 justify-content-center">
    @if(user_can('koleksi.buku.edit'))
    <button type="button" class="btn btn-sm btn-outline-warning btn-edit"
        data-id="{{ $eksemplar->id }}"
        data-nomor-barcode="{{ $eksemplar->nomor_barcode }}"
        data-tanggal-pengadaan="{{ $eksemplar->tanggal_pengadaan?->format('Y-m-d') }}"
        data-asal-pengadaan="{{ $eksemplar->asal_pengadaan }}"
        data-harga="{{ $eksemplar->harga }}"
        data-kondisi="{{ $eksemplar->kondisi }}"
        data-status-sirkulasi="{{ $eksemplar->status_sirkulasi }}"
        title="Edit">
        <i class="fa-solid fa-pen"></i>
    </button>
    @endif
    @if(user_can('koleksi.buku.delete'))
    <button type="button" class="btn btn-sm btn-outline-danger btn-delete" data-id="{{ $eksemplar->id }}" title="Hapus">
        <i class="fa-solid fa-trash"></i>
    </button>
    @endif
</div>