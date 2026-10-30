@extends('layouts.app')
@section('title', 'Import Anggota')
@section('content')
<div class="container py-4"><h1>Import Anggota</h1>
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<form method="POST" action="{{ route('anggota.import.preview') }}" enctype="multipart/form-data">@csrf
<input class="form-control" type="file" name="file" accept=".xlsx,.xls,.csv" required>
<button class="btn btn-primary mt-3">Preview</button></form></div>
@endsection
