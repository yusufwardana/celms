@extends('layouts.app')
@section('title', 'Import Selesai')
@section('content')<div class="container py-4"><div class="alert alert-success">Import selesai.</div><p>Berhasil: {{ $result['inserted'] }}</p><p>Ditolak: {{ $result['rejected'] }}</p><p>Error: {{ $result['errors'] }}</p></div>@endsection
