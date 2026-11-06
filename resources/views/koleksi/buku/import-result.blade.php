@extends('layouts.app')
@section('title', 'Hasil Import Buku')
@section('content')
<div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
    <h3>Import selesai.</h3>
    <div class="alert alert-success">Berhasil: {{ $result['books'] }} judul baru, {{ $result['updated'] ?? 0 }} judul diperbarui, {{ $result['skipped'] ?? 0 }} judul dilewati, dan {{ $result['copies'] }} eksemplar baru.</div>
    <a class="btn btn-primary" href="{{ route('koleksi.buku.index') }}">Kembali ke Katalog</a>
</div></div>
@endsection
