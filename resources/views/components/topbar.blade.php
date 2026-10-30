<header class="topbar">
    <div class="d-flex align-items-center">
        <button type="button" class="btn btn-link text-decoration-none fs-5 d-md-none" id="menu-toggle" aria-label="Buka navigasi" aria-controls="sidebar" aria-expanded="false">
            <i class="fa-solid fa-bars"></i>
        </button>
    </div>
    
    <div class="d-flex align-items-center gap-4">
        <!-- Notifikasi -->
        @php
            $currentUser = \Illuminate\Support\Facades\Auth::user();
            if ($currentUser && ! $currentUser->can('sirkulasi.peminjaman.view')) {
                app(\App\Services\LoanNotificationService::class)->syncForUser($currentUser);
            }
            $unreadLaravelNotifications = $currentUser?->unreadNotifications()->latest()->limit(10)->get() ?? collect();
            $topbarNotificationTotal = $currentUser?->unreadNotifications()->count() ?? 0;
        @endphp
        <div class="dropdown">
            <button type="button" class="btn btn-link position-relative text-decoration-none" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Buka notifikasi">
                <i class="fa-regular fa-bell fs-5"></i>
                @if($topbarNotificationTotal > 0)
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger topbar-badge">
                        {{ $topbarNotificationTotal }}
                    </span>
                @endif
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 mt-3 topbar-dropdown-wide">
                <li class="px-3 py-2 fw-bold border-bottom d-flex justify-content-between align-items-center">
                    <span>Notifikasi</span>
                    @if($topbarNotificationTotal > 0)
                        <button type="button" id="mark-notifications-read" class="btn btn-link p-0 text-decoration-none small">Tandai dibaca</button>
                    @endif
                </li>
                <div style="max-height: 300px; overflow-y: auto;">
                    @forelse($unreadLaravelNotifications->take(10) as $notif)
                        @php
                            $data = $notif->data;
                            $url = $data['url'] ?? '#';
                            $title = $data['title'] ?? 'Notifikasi';
                            $message = $data['message'] ?? '';
                        @endphp
                        <li>
                            <div class="dropdown-item py-2">
                                <div class="d-flex align-items-start">
                                    <i class="fa-solid fa-circle-info text-primary me-2 mt-1"></i>
                                    <div class="flex-grow-1">
                                        <div class="fw-bold small">{{ $title }}</div>
                                        <div class="small text-muted">{{ $message }}</div>
                                        <div class="small text-secondary">{{ $notif->created_at->diffForHumans() }} · Belum dibaca</div>
                                        <div class="mt-1 d-flex gap-2">
                                            @if($url !== '#')
                                                <a href="{{ $url }}" class="small">Lihat detail</a>
                                            @endif
                                            <form action="{{ route('notifications.read', $notif->id) }}" method="POST">
                                                @csrf
                                                <button type="submit" class="btn btn-link p-0 small">Tandai dibaca</button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </li>
                    @empty
                        @if($topbarNotificationTotal === 0)
                            <li><span class="dropdown-item py-2 text-muted">Tidak ada notifikasi baru</span></li>
                        @endif
                    @endforelse
                </div>
                <li><hr class="dropdown-divider"></li>
                <li class="text-center"><a class="dropdown-item small" href="{{ route('notifications.index') }}">Lihat semua notifikasi</a></li>
                @if($topbarNotificationTotal > 0)
                    <li><hr class="dropdown-divider"></li>
                    <li class="text-center">
                        <span class="dropdown-item small text-muted">{{ $topbarNotificationTotal }} notifikasi belum dibaca</span>
                    </li>
                @endif
            </ul>
        </div>
        @push('scripts')
        <script>
        document.getElementById('mark-notifications-read')?.addEventListener('click', function(e) {
            e.preventDefault();
            fetch('{{ route('notifications.markAllRead') }}', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Content-Type': 'application/json' }
            }).then(() => window.location.reload());
        });
        </script>
        @endpush

        @php
            $user = Auth::user();
            $userName = $user?->name ?? 'Pengguna';
            $roleName = $user?->roles?->first()?->name ?? 'Pengguna';
            $userInitials = collect(preg_split('/\s+/', trim($userName)))
                ->filter()
                ->take(2)
                ->map(fn (string $namePart): string => mb_strtoupper(mb_substr($namePart, 0, 1)))
                ->implode('');
        @endphp

        <!-- User Profile -->
        <div class="dropdown">
            <button type="button" class="btn btn-link d-flex align-items-center text-decoration-none dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Buka menu profil">
                <span class="topbar-avatar" aria-hidden="true">{{ $userInitials }}</span>
                <span class="visually-hidden">Profil {{ $userName }}</span>
                <div class="ms-2 d-none d-lg-block">
                    <span class="d-block fw-bold topbar-user-name">{{ $userName }}</span>
                    <span class="d-block text-muted text-capitalize topbar-user-role">{{ str_replace('_', ' ', $roleName) }}</span>
                </div>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0 mt-3 topbar-dropdown-rounded">
                <li>
                    <a class="dropdown-item" href="{{ route('dashboard') }}">
                        <i class="fa-solid fa-gauge-high me-2"></i> Dashboard Saya
                    </a>
                </li>

                @if($user?->anggota)
                    <li><a class="dropdown-item" href="{{ route('profile.edit') }}"><i class="fa-solid fa-user-pen me-2"></i> Profil Saya</a></li>
                @endif
                <li><a class="dropdown-item" href="{{ route('password.change') }}"><i class="fa-solid fa-key me-2"></i> Ganti Password</a></li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <button type="submit" form="logout-form-topbar" class="dropdown-item text-danger">
                        <i class="fa-solid fa-arrow-right-from-bracket me-2"></i> Logout
                    </button>
                    <form id="logout-form-topbar" action="{{ route('logout') }}" method="POST" class="d-none">
                        @csrf
                    </form>
                </li>
            </ul>
        </div>
    </div>
</header>