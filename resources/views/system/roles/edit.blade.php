@extends('layouts.app')

@section('title', 'Edit Role: ' . $role->name)

@section('content')
@include('system.roles.form', ['role' => $role, 'rolePermissionIds' => $rolePermissionIds])
@endsection