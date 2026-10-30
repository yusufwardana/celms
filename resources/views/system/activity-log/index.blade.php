@extends('layouts.app')

@section('title', 'Activity Log')

@section('content')
<div class="container-fluid py-4">
    <h1 class="h3 mb-1">Activity Log</h1>
    <p class="text-muted">Riwayat perubahan data dan aktivitas administratif.</p>
    <form method="GET" class="card card-body mb-4"><div class="row g-2">
        <div class="col-md-2"><input class="form-control" name="action" value="{{ $filters['action'] ?? '' }}" placeholder="Action"></div>
        <div class="col-md-3"><input class="form-control" name="model_type" value="{{ $filters['model_type'] ?? '' }}" placeholder="Model type"></div>
        <div class="col-md-2"><input class="form-control" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}"></div>
        <div class="col-md-2"><input class="form-control" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}"></div>
        <div class="col-md-3"><button class="btn btn-primary" type="submit">Filter</button> <a class="btn btn-outline-secondary" href="{{ route('system.activity-log.index') }}">Reset</a></div>
    </div></form>
    <div class="card"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Waktu</th><th>User</th><th>Action</th><th>Model</th><th>Perubahan</th></tr></thead><tbody>
    @forelse($logs as $log)<tr><td>{{ $log->created_at?->format('d M Y H:i:s') }}</td><td>{{ $log->user?->name ?? 'System' }}</td><td>{{ $log->action }}</td><td>{{ $log->model_type }} #{{ $log->model_id }}</td><td><details><summary>Lihat data</summary><pre class="small mb-0">{{ json_encode(['before' => $log->before_data, 'after' => $log->after_data], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></details></td></tr>@empty<tr><td colspan="5" class="text-center text-muted py-4">Belum ada aktivitas.</td></tr>@endforelse
    </tbody></table></div><div class="card-body">{{ $logs->links() }}</div></div>
</div>
@endsection