@extends('layouts.app')

@section('title', 'Preview Update')

@section('content')
<div class="fade-in">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0"><i class="fa-solid fa-eye me-2 text-primary"></i>Preview Update</h3>
            <p class="text-muted mb-0">Tinjau detail paket sebelum dipasang.</p>
        </div>
        <a href="{{ route('system.update') }}" class="btn btn-outline-secondary rounded-pill">
            <i class="fa-solid fa-arrow-left me-1"></i> Back
        </a>
    </div>

    @if(session('error'))
        <div class="alert alert-danger border-0 shadow-sm"><i class="fa-solid fa-triangle-exclamation me-2"></i> {{ session('error') }}</div>
    @endif

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-4 mb-4">
                <div class="card-header bg-white border-0 pt-4 pb-0">
                    <h6 class="fw-bold"><i class="fa-solid fa-circle-info me-2 text-info"></i> Package Details</h6>
                </div>
                <div class="card-body p-4">
                    <div class="row g-3">
                        <div class="col-6"><p class="text-muted mb-0 small">Current Version</p><p class="fw-bold mb-0">{{ $preview['current_version'] }}</p></div>
                        <div class="col-6"><p class="text-muted mb-0 small">Uploaded Version</p><p class="fw-bold text-primary mb-0">{{ $preview['manifest']['version'] }}</p></div>
                        <div class="col-6"><p class="text-muted mb-0 small">Previous Version</p><p class="fw-bold mb-0">{{ $preview['manifest']['previous_version'] ?? '-' }}</p></div>
                        <div class="col-6"><p class="text-muted mb-0 small">Package Size</p><p class="fw-bold mb-0">{{ $preview['package_size'] }}</p></div>
                        <div class="col-6"><p class="text-muted mb-0 small">Files Changed</p><p class="fw-bold mb-0">{{ $preview['file_count'] }}</p></div>
                        <div class="col-6"><p class="text-muted mb-0 small">Migration Required</p>
                            <p class="mb-0">
                                @if(($preview['manifest']['migrations'] ?? false) === true)
                                    <span class="badge bg-warning text-dark rounded-pill">Yes</span>
                                @else
                                    <span class="badge bg-success rounded-pill">No</span>
                                @endif
                            </p>
                        </div>
                        <div class="col-12"><p class="text-muted mb-0 small">Description</p><p class="mb-0">{{ $preview['manifest']['description'] ?? '-' }}</p></div>
                    </div>
                    @if(($preview['manifest']['migrations'] ?? false) === true)
                    <div class="alert alert-warning border-0 mt-3 mb-0 small">
                        <i class="fa-solid fa-triangle-exclamation me-1"></i> Paket ini memerlukan migrasi database. Database production akan dipertahankan (hanya <code>migrate --force</code>).
                    </div>
                    @endif
                </div>
            </div>

            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-white border-0 pt-4 pb-0">
                    <h6 class="fw-bold"><i class="fa-solid fa-file-circle-check me-2 text-success"></i> Files Changed</h6>
                </div>
                <div class="card-body p-4">
                    <div class="table-responsive" style="max-height: 320px; overflow-y: auto;">
                        <table class="table table-sm table-hover align-middle">
                            <thead class="table-light sticky-top">
                                <tr><th>#</th><th>File</th></tr>
                            </thead>
                            <tbody>
                                @foreach($preview['files'] as $i => $file)
                                <tr><td>{{ $i + 1 }}</td><td><code class="small">{{ $file }}</code></td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body p-4 text-center">
                    <div class="alert alert-info border-0 small text-start mb-3">
                        <i class="fa-solid fa-database me-1"></i> Backup status: file yang akan ditimpa akan di-backup otomatis ke <code>storage/app/updates/backups/</code> sebelum instalasi.
                    </div>
                    <form action="{{ route('system.update.install') }}" method="POST" onsubmit="confirmInstall(event)">
                        @csrf
                        <p class="text-danger small mb-3"><i class="fa-solid fa-triangle-exclamation me-1"></i>Pastikan Anda sudah memiliki cadangan database.</p>
                        <button type="submit" class="btn btn-danger rounded-pill px-4 fw-bold w-100">
                            <i class="fa-solid fa-rocket me-2"></i> Install Update
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function confirmInstall(e) {
    if (!confirm('Yakin ingin memasang update ini?')) {
        e.preventDefault();
    }
}
</script>
@endpush