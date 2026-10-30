<div class="d-flex gap-1 justify-content-center">
    <a href="{{ route('koleksi.buku.show', $buku) }}" class="btn btn-sm btn-outline-primary" title="Lihat">
        <i class="fa-solid fa-eye"></i>
    </a>
    @if(user_can('koleksi.buku.edit'))
    <a href="{{ route('koleksi.buku.edit', $buku) }}" class="btn btn-sm btn-outline-warning" title="Edit">
        <i class="fa-solid fa-pen"></i>
    </a>
    @endif
    @if(user_can('koleksi.buku.delete'))
    <button type="button" class="btn btn-sm btn-outline-danger btn-delete" data-id="{{ $buku->id }}" title="Hapus">
        <i class="fa-solid fa-trash"></i>
    </button>
    @endif
</div>