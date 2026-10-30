@extends('layouts.app')
@section('title', 'Preview Import Buku')
@section('content')
<div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
    <h3>Preview Import Buku</h3>
    <p>{{ count($preview['rows']) }} judul; {{ array_sum(array_map(fn ($row) => (int) $row['jumlah_eksemplar'], $preview['rows'])) }} eksemplar. Belum ada data yang disimpan.</p>
    @if($errors->any() || $preview['errors'])
        <div class="alert alert-danger"><strong>Perbaiki file lalu unggah ulang.</strong><ul>@foreach(array_merge($errors->all(), $preview['errors']) as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <div class="table-responsive"><table class="table table-striped table-sm"><thead><tr>@foreach(\App\Services\BukuImportService::HEADERS as $header)<th>{{ $header }}</th>@endforeach</tr></thead><tbody>
        @foreach($preview['rows'] as $row)<tr>@foreach(\App\Services\BukuImportService::HEADERS as $header)<td>{{ $row[$header] ?? '—' }}</td>@endforeach</tr>@endforeach
    </tbody></table></div>
    @if(!$preview['errors'])
        <form action="{{ route('koleksi.buku.import.confirm') }}" method="POST" class="d-inline">@csrf<input type="hidden" name="token" value="{{ $token }}"><button type="submit" class="btn btn-primary">Konfirmasi Import</button></form>
    @endif
    <a class="btn btn-light" href="{{ route('koleksi.buku.import.create') }}">Unggah Ulang / Batal</a>
</div></div>
@endsection
