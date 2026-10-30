@extends('errors.layout')

@section('icon', 'fa-solid fa-clock')
@section('code', '419')
@section('title', 'Sesi Kedaluwarsa')
@section('message', 'Sesi Anda sudah berakhir karena tidak ada aktivitas dalam waktu lama. Silakan muat ulang halaman dan masuk kembali.')

@section('actions')
    <a href="{{ url()->previous() }}" class="btn btn-light">
        <i class="fa-solid fa-rotate-right me-1"></i> Muat Ulang
    </a>
    <a href="{{ route('login') }}" class="btn btn-outline-light">
        <i class="fa-solid fa-arrow-right-to-bracket me-1"></i> Halaman Login
    </a>
@endsection