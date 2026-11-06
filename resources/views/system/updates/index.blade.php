@extends('layouts.app')

@section('title', 'System Update')

@section('content')
<div class="fade-in">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0"><i class="fa-solid fa-rotate me-2 text-primary"></i>System Update</h3>
            <p class="text-muted mb-0">Unggah paket update resmi untuk memperbarui aplikasi.</p>
            <a href="{{ route('system.landing-package.index') }}" class="btn btn-outline-primary btn-sm mt-3">Pembaruan konten beranda</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success border-0 shadow-sm"><i class="fa-solid fa-circle-check me-2"></i> {{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger border-0 shadow-sm"><i class="fa-solid fa-triangle-exclamation me-2"></i> {{ session('error') }}</div>
    @endif

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm rounded-4 mb-4">
                <div class="card-body p-4 text-center">
                    <p class="text-muted mb-1">Current Version</p>
                    <h2 class="fw-bold text-primary mb-0">{{ $currentVersion }}</h2>
                    <a href="{{ route('system.update.history') }}" class="btn btn-outline-secondary btn-sm rounded-pill mt-3">
                        <i class="fa-solid fa-clock-rotate-left me-1"></i> History
                    </a>
                </div>
            </div>

            @if(user_can('sistem.update.upload'))<div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-white border-0 pt-4 pb-0">
                    <h6 class="fw-bold"><i class="fa-solid fa-cloud-arrow-up me-2 text-primary"></i> Upload Update Package</h6>
                </div>
                <div class="card-body p-4">
                    <div class="alert alert-warning border-0 small">
                        <i class="fa-solid fa-triangle-exclamation me-1"></i>
                        Paket WAJIB berformat ZIP berisi <code>update.json</code>. File <code>.env</code>, <code>storage/</code>, dan installer tidak akan diterima.
                    </div>
                    <form action="{{ route('system.update.upload.post') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label fw-bold">Update Package (.zip)</label>
                            <input type="file" name="package" class="form-control" accept=".zip" required>
                            @error('package')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                        </div>
                        <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold w-100">
                            <i class="fa-solid fa-magnifying-glass me-2"></i> Preview Update
                        </button>
                    </form>
                </div>
            </div>@endif
        </div>

        <div class="col-lg-7">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-header bg-white border-0 pt-4 pb-0 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold mb-0"><i class="fa-solid fa-clock-rotate-left me-2 text-secondary"></i> History</h6>
                </div>
                <div class="card-body p-4">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Version</th>
                                    <th>Status</th>
                                    <th>Installed By</th>
                                    <th>Date</th>
                                    <th>Detail</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($history as $item)
                                <tr>
                                    <td><span class="badge bg-primary rounded-pill">{{ $item->version ?? $item->versi_baru }}</span></td>
                                    <td>
                                        @if($item->status == 'success')
                                            <span class="badge bg-success rounded-pill">Success</span>
                                        @elseif($item->status == 'failed')
                                            <span class="badge bg-danger rounded-pill">Failed</span>
                                        @elseif($item->status == 'installing')
                                            <span class="badge bg-warning rounded-pill">Installing</span>
                                        @else
                                            <span class="badge bg-secondary rounded-pill">{{ ucfirst($item->status) }}</span>
                                        @endif
                                    </td>
                                    <td>{{ $item->user->name ?? ($item->installed_by ? 'ID: '.$item->installed_by : '-') }}</td>
                                    <td>{{ optional($item->installed_at ?? $item->created_at)->format('d M Y H:i') }}</td>
                                    <td>
                                        <a href="{{ route('system.update.show', $item->id) }}" class="btn btn-sm btn-outline-primary rounded-pill">
                                            <i class="fa-solid fa-eye me-1"></i> Detail
                                        </a>
                                    </td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">Belum ada riwayat update.</td>
                                </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    {{ $history->links() }}
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
