@extends('layouts.app')
@section('title', 'Preview Import Buku')
@section('content')
<div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
    <h3>Preview Import Buku</h3>
    <p>{{ count($preview['rows']) }} judul; {{ array_sum(array_map(fn ($row) => (int) $row['jumlah_eksemplar'], $preview['rows'])) }} eksemplar. Belum ada data yang disimpan.</p>
    <div class="d-flex gap-3 flex-wrap mb-3">
        @foreach(['create' => 'Baru', 'update' => 'Diperbarui', 'skip' => 'Dilewati'] as $action => $label)
            <span class="badge bg-light text-dark border">{{ $label }}: {{ collect($preview['rows'])->where('action', $action)->count() }}</span>
        @endforeach
    </div>
    @if($preview['warnings'] ?? [])
        <details class="alert alert-warning"><summary>{{ count($preview['warnings']) }} catatan kelengkapan data</summary><ul class="mb-0 mt-2">@foreach($preview['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach</ul></details>
    @endif
    @if($errors->any() || $preview['errors'])
        <div class="alert alert-danger"><strong>Perbaiki file lalu unggah ulang.</strong><ul>@foreach(array_merge($errors->all(), $preview['errors']) as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <div class="table-responsive"><table class="table table-striped table-sm"><thead><tr><th>Tindakan</th>@foreach(\App\Services\BukuImportService::HEADERS as $header)<th>{{ $header }}</th>@endforeach</tr></thead><tbody>
        @foreach($preview['rows'] as $row)<tr><td>{{ ['create' => 'Baru', 'update' => 'Perbarui', 'skip' => 'Lewati'][$row['action'] ?? 'create'] }}</td>@foreach(\App\Services\BukuImportService::HEADERS as $header)<td>{{ $row[$header] ?? '—' }}</td>@endforeach</tr>@endforeach
    </tbody></table></div>
    @if(!$preview['errors'])
        <form action="{{ route('koleksi.buku.import.confirm') }}" method="POST" class="d-inline">@csrf<input type="hidden" name="token" value="{{ $token }}"><button type="submit" class="btn btn-primary">Konfirmasi Import</button></form>
    @endif
    <a class="btn btn-light" href="{{ route('koleksi.buku.import.create') }}">Unggah Ulang / Batal</a>
</div></div>
@endsection
