@extends('layouts.app')
@section('title', 'Hasil Import Buku')
@section('content')
<div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
    <h3>Import selesai.</h3>
    <div class="alert alert-success">Berhasil: {{ $result['books'] }} judul dan {{ $result['copies'] }} eksemplar.</div>
    <a class="btn btn-primary" href="{{ route('koleksi.buku.index') }}">Kembali ke Katalog</a>
</div></div>
@endsection
