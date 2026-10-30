@extends('layouts.app')

@section('title', 'Update History')

@section('content')
<div class="fade-in">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0"><i class="fa-solid fa-clock-rotate-left me-2 text-secondary"></i>Update History</h3>
            <p class="text-muted mb-0">Riwayat pemasangan paket update sistem.</p>
        </div>
        <a href="{{ route('system.update') }}" class="btn btn-outline-secondary rounded-pill">
            <i class="fa-solid fa-arrow-left me-1"></i> Back
        </a>
    </div>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Version</th>
                            <th>Previous</th>
                            <th>Status</th>
                            <th>Installed By</th>
                            <th>Date</th>
                            <th>Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($history as $item)
                        <tr>
                            <td>{{ $item->id }}</td>
                            <td><span class="badge bg-primary rounded-pill">{{ $item->version ?? $item->versi_baru }}</span></td>
                            <td>{{ $item->previous_version ?? $item->versi_lama ?? '-' }}</td>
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
                                <a href="{{ route('system.update.detail', $item->id) }}" class="btn btn-sm btn-outline-primary rounded-pill">
                                    <i class="fa-solid fa-eye me-1"></i> Detail
                                </a>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">Belum ada riwayat update.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $history->links() }}
        </div>
    </div>
</div>
@endsection