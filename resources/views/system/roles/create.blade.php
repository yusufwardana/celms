@extends('layouts.app')

@section('title', 'Tambah Role')

@section('content')
@include('system.roles.form', ['role' => null, 'rolePermissionIds' => []])
@endsection