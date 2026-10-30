@extends('layouts.app')
@section('title', 'Preview Import Anggota')
@section('content')
<div class="container py-4"><h1>Preview Import Anggota</h1>
@foreach($importErrors ?? [] as $importError)<div class="alert alert-danger">{{ $importError }}</div>@endforeach
<p>Valid: {{ collect($preview->rows)->where('valid', true)->count() }} | Invalid: {{ collect($preview->rows)->where('valid', false)->count() }}</p>
@if($preview->errors !== [])<div class="alert alert-danger">@foreach($preview->errors as $previewError)<div>{{ $previewError }}</div>@endforeach</div>@endif
<table class="table"><thead><tr><th>Baris sumber</th><th>Nomor</th><th>Nama</th><th>Status</th><th>Error</th></tr></thead><tbody>
@foreach($preview->rows as $row)<tr><td>{{ $row['source_row'] }}</td><td>{{ $row['data']['nomor_anggota'] }}</td><td>{{ $row['data']['nama_lengkap'] }}</td><td>{{ $row['valid'] ? 'Valid' : 'Invalid' }}</td><td>@foreach($row['errors'] as $rowError)<div>{{ $rowError }}</div>@endforeach</td></tr>@endforeach
</tbody></table>
@if($preview->isValid())<form method="POST" action="{{ route('anggota.import.confirm') }}">@csrf<input type="hidden" name="token" value="{{ $token }}"><button class="btn btn-success">Konfirmasi Import</button></form>@endif</div>
@endsection
