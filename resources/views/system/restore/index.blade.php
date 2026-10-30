@extends('layouts.app')

@section('title', 'Restore Database')

@section('content')
<div class="container-fluid py-4">
    <h1 class="h3 mb-1">Restore Database</h1>
    <p class="text-muted">Pulihkan database dari backup database yang sudah dibuat. File storage tidak ikut dipulihkan.</p>

    @foreach (['success' => 'success', 'error' => 'danger'] as $key => $class)
        @if(session($key))<div class="alert alert-{{ $class }}">{{ session($key) }}</div>@endif
    @endforeach

    <div class="alert alert-warning"><strong>Peringatan:</strong> restore akan mengganti isi database saat ini. Pastikan Anda memiliki backup terbaru sebelum melanjutkan.</div>
    <div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>File</th><th>Dibuat</th><th>Status validasi</th><th class="text-end">Aksi</th></tr></thead>
        <tbody>
        @forelse($backups as $backup)
            @php($validation = $validations[$backup->id])
            <tr><td>{{ $backup->nama_file }}</td><td>{{ $backup->created_at?->format('d M Y H:i') }}</td><td><span class="badge text-bg-{{ $validation['valid'] ? 'success' : 'danger' }}">{{ $validation['message'] }}</span></td><td class="text-end">
                @if($validation['valid'])<form method="POST" action="{{ route('system.restore.process', $backup) }}" onsubmit="return confirm('Restore akan mengganti seluruh isi database. Lanjutkan?')">@csrf<button class="btn btn-danger btn-sm" type="submit">Restore</button></form>@endif
            </td></tr>
        @empty
            <tr><td colspan="4" class="text-center text-muted py-4">Belum ada backup database yang tersedia.</td></tr>
        @endforelse
        </tbody>
    </table></div></div>
</div>
@endsection