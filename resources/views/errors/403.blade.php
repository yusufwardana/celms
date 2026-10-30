@extends('errors.layout')

@section('icon', 'fa-solid fa-user-lock')
@section('code', '403')
@section('title', 'Akses Ditolak')
@section('message', $exception?->getMessage() ?: 'Anda tidak memiliki hak akses ke halaman ini.')
