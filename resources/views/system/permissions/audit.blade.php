@extends('layouts.app')

@section('title', 'Audit Hak Akses')

@section('content')
<div class="fade-in">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">Audit Hak Akses</h1>
            <p class="text-muted mb-0">Riwayat perubahan permission, penyalinan role, dan pemeliharaan cache hak akses.</p>
        </div>
        <a class="btn btn-outline-secondary rounded-pill" href="{{ route('system.permissions.index') }}">Kembali ke Hak Akses</a>
    </div>
    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light"><tr><th>Waktu</th><th>Pelaku</th><th>Aksi</th><th>Objek</th><th>Perubahan</th></tr></thead>
                <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <td class="text-nowrap">{{ $log->created_at?->format('d M Y H:i:s') ?? '—' }}</td>
                            <td>{{ $log->user?->name ?? 'Sistem' }}</td>
                            <td><span class="badge bg-light text-dark border">{{ $log->action }}</span></td>
                            <td class="text-break">{{ $log->model_type }} #{{ $log->model_id }}</td>
                            <td><details><summary>Lihat rincian</summary><pre class="small bg-light rounded p-3 mt-2 mb-0">{{ json_encode(['sebelum' => $log->before_data, 'sesudah' => $log->after_data], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></details></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-5">Belum ada perubahan hak akses.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($logs->hasPages())<div class="card-body">{{ $logs->links() }}</div>@endif
    </div>
</div>
@endsection
