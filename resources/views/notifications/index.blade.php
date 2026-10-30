@extends('layouts.app')

@section('title', 'Notifikasi')

@section('content')
<div class="container-fluid py-4">
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <h1 class="h3 mb-1">Notifikasi</h1>
                    <p class="text-muted mb-0">Semua notifikasi yang Anda terima</p>
                </div>
                <form action="{{ route('notifications.markAllRead') }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-outline-primary">
                        <i class="fa-solid fa-check-double me-1"></i> Tandai Semua Dibaca
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-0">
                    @forelse($notifications as $notif)
                        @php
                            $data = $notif->data;
                            $url = $data['url'] ?? '#';
                            $title = $data['title'] ?? 'Notifikasi';
                            $message = $data['message'] ?? '';
                            $isUnread = is_null($notif->read_at);
                        @endphp
                        <div class="border-bottom p-3 {{ $isUnread ? 'bg-light' : '' }}">
                            <div class="d-flex align-items-start gap-3">
                                <div class="flex-shrink-0">
                                    <div class="rounded-circle bg-primary bg-opacity-10 p-2">
                                        <i class="fa-solid fa-bell text-primary"></i>
                                    </div>
                                </div>
                                <div class="flex-grow-1">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <span class="fw-bold">{{ $title }}</span>
                                            @if($isUnread)
                                                <span class="badge bg-primary ms-1">Baru</span>
                                            @endif
                                            <p class="text-muted small mb-0 mt-1">{{ $message }}</p>
                                        </div>
                                        <small class="text-muted text-nowrap">
                                            {{ $notif->created_at->diffForHumans() }}
                                        </small>
                                    </div>
                                    <div class="mt-2 d-flex gap-2">
                                        @if($isUnread)
                                            <form action="{{ route('notifications.read', $notif->id) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-secondary">
                                                    <i class="fa-solid fa-check me-1"></i> Tandai Dibaca
                                                </button>
                                            </form>
                                        @endif
                                        @if($url !== '#')
                                            <a href="{{ $url }}" class="btn btn-sm btn-outline-primary">
                                                <i class="fa-solid fa-eye me-1"></i> Lihat Detail
                                            </a>
                                        @endif
                                        <form action="{{ route('notifications.destroy', $notif->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Hapus notifikasi ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                <i class="fa-solid fa-trash me-1"></i> Hapus
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="text-center py-5">
                            <i class="fa-solid fa-bell-slash text-muted mb-3" style="font-size: 3rem;"></i>
                            <p class="text-muted">Tidak ada notifikasi.</p>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <div class="mt-3">
        {{ $notifications->withQueryString()->links() }}
    </div>
</div>
@endsection