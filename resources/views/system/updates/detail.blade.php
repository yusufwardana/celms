@extends('layouts.app')

@section('title', 'Update Detail')

@section('content')
<div class="fade-in">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0"><i class="fa-solid fa-circle-info me-2 text-primary"></i>Update Detail</h3>
            <p class="text-muted mb-0">Detail pemasangan paket update.</p>
        </div>
        <a href="{{ route('system.update.history') }}" class="btn btn-outline-secondary rounded-pill">
            <i class="fa-solid fa-arrow-left me-1"></i> Back
        </a>
    </div>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4">
            <div class="row g-3">
                <div class="col-6"><p class="text-muted mb-0 small">ID</p><p class="fw-bold mb-0">{{ $update->id }}</p></div>
                <div class="col-6"><p class="text-muted mb-0 small">Version</p><p class="fw-bold mb-0">{{ $update->version ?? $update->versi_baru }}</p></div>
                <div class="col-6"><p class="text-muted mb-0 small">Previous Version</p><p class="fw-bold mb-0">{{ $update->previous_version ?? $update->versi_lama ?? '-' }}</p></div>
                <div class="col-6"><p class="text-muted mb-0 small">Status</p>
                    <p class="mb-0">
                        @if($update->status == 'success')
                            <span class="badge bg-success rounded-pill">Success</span>
                        @elseif($update->status == 'failed')
                            <span class="badge bg-danger rounded-pill">Failed</span>
                        @elseif($update->status == 'installing')
                            <span class="badge bg-warning rounded-pill">Installing</span>
                        @else
                            <span class="badge bg-secondary rounded-pill">{{ ucfirst($update->status) }}</span>
                        @endif
                    </p>
                </div>
                <div class="col-6"><p class="text-muted mb-0 small">Package</p><p class="fw-bold mb-0">{{ $update->package_name ?? '-' }}</p></div>
                <div class="col-6"><p class="text-muted mb-0 small">Installed By</p><p class="fw-bold mb-0">{{ $update->user->name ?? ($update->installed_by ? 'ID: '.$update->installed_by : '-') }}</p></div>
                <div class="col-6"><p class="text-muted mb-0 small">Installed At</p><p class="fw-bold mb-0">{{ optional($update->installed_at ?? $update->created_at)->format('d M Y H:i:s') }}</p></div>
                <div class="col-6"><p class="text-muted mb-0 small">Backup Path</p><p class="fw-bold mb-0 text-break">{{ $update->backup_path ?? '-' }}</p></div>
                <div class="col-12"><p class="text-muted mb-0 small">Description</p><p class="mb-0">{{ $update->description ?? '-' }}</p></div>
                @if($update->log)
                <div class="col-12"><p class="text-muted mb-0 small">Log</p><pre class="bg-light rounded-3 p-3 small mb-0"><code>{{ $update->log }}</code></pre></div>
                @endif
                @if(!empty($update->metadata['health']))
                <div class="col-12">
                    <p class="text-muted mb-0 small">Health Check</p>
                    <ul class="list-unstyled small mb-0">
                        <li>Database: {{ $update->metadata['health']['database'] ? 'OK' : 'FAIL' }}</li>
                        <li>Storage writable: {{ $update->metadata['health']['storage_writable'] ? 'OK' : 'FAIL' }}</li>
                        <li>Bootstrap writable: {{ $update->metadata['health']['bootstrap_writable'] ? 'OK' : 'FAIL' }}</li>
                    </ul>
                </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection