@extends('layouts.app')
@section('title', 'Import Buku')
@section('content')
<div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
    <h3 class="fw-bold">Import Buku dan Eksemplar</h3>
    <p>Satu baris untuk satu judul. Tinjau data baru, perubahan, dan data yang dilewati sebelum mengonfirmasi. Gunakan kode_koleksi dari hasil ekspor untuk memperbarui buku yang sama, termasuk buku tanpa ISBN.</p>
    <div class="alert alert-info">Untuk memindahkan koleksi, unggah Excel hasil ekspor beserta ZIP lampirannya. Pertahankan lembar <strong>buku</strong> dan <strong>eksemplar</strong>, kode koleksi, serta barcode. Kode DDC dan rak harus tersedia di master tujuan. Eksemplar yang sudah ada tidak digandakan dan status sirkulasinya tetap mengikuti server tujuan.</div>
    <div class="border border-primary-subtle bg-primary-subtle rounded-4 p-4 mb-4">
        <h4 class="h5 fw-bold">Bangun Ulang Katalog dari Spreadsheet</h4>
        <p class="mb-3">Ambil data langsung dari Laporan_Koleksi_Buku, rapikan judul, gabungkan judul yang sama, lalu tinjau sebelum mengganti katalog lokal.</p>
        <a class="btn btn-primary" href="{{ route('koleksi.buku.import.rebuild.preview') }}">Pratinjau Spreadsheet</a>
    </div>
    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <a class="btn btn-outline-success mb-3" href="{{ route('koleksi.buku.import.template') }}">Unduh Template Excel</a>
    <ul class="small text-muted">
        <li>Judul wajib diisi. Pengarang, penerbit, dan tahun yang belum diketahui tetap kosong; bahasa default Indonesia. Jangan membuat ISBN pengganti.</li>
        <li>kode_koleksi dibuat otomatis untuk buku baru. Untuk pembaruan, gunakan kode dari hasil ekspor. Identitas judul, pengarang, penerbit, tahun, dan edisi yang sama tanpa kode akan ditolak agar tidak menjadi duplikat.</li>
        <li>Isi kode_ddc dan kode_rak sesuai master yang aktif. Beberapa kategori dipisahkan titik koma (;).</li>
        <li>jumlah_eksemplar default 0 (maksimal 1000 per judul). barcode_eksemplar dipisahkan ; dan jumlahnya harus cocok. Kosongkan untuk barcode otomatis.</li>
        <li>ISBN, kode DDC, kode rak, dan barcode harus disimpan sebagai teks agar angka nol di depan tetap utuh.</li>
        <li>is_digital: 0 atau 1; PDF hanya untuk is_digital=1. Buku digital boleh mempunyai stok fisik.</li>
        <li>Cover JPG/JPEG/PNG maksimal 2 MB; PDF maksimal 15 MB. Isi cover_image/file_digital dengan path relatif dalam ZIP, misalnya covers/buku.png. URL dan path server tidak didukung.</li>
        <li>Tanggal pengadaan: YYYY-MM-DD (default hari ini), asal pengadaan default “Tidak diketahui”, harga angka desimal, kondisi: baik (default), rusak_ringan, rusak_berat, atau hilang. Semua eksemplar baru berstatus tersedia.</li>
        <li>Maksimal 1000 judul / {{ \App\Services\BukuImportService::MAX_COPIES }} eksemplar per import; Excel 10 MB, ZIP 50 MB (isi setelah dekompresi maksimal 100 MB). Preview berlaku 30 menit.</li>
    </ul>
    <form action="{{ route('koleksi.buku.import.preview') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <div class="mb-3"><label for="file" class="form-label">Excel / CSV</label><input id="file" name="file" type="file" accept=".xlsx,.xls,.csv" class="form-control" required></div>
        <div class="mb-3"><label for="archive" class="form-label">ZIP cover dan PDF (opsional)</label><input id="archive" name="archive" type="file" accept=".zip" class="form-control"></div>
        <button class="btn btn-primary" type="submit">Preview Import</button>
        <a class="btn btn-light" href="{{ route('koleksi.buku.index') }}">Kembali</a>
    </form>
</div></div>
@endsection
