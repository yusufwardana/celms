@extends('layouts.app')

@section('title', 'Manajemen User')

@section('content')
<div class="fade-in">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">Manajemen User</h3>
            <p class="text-muted mb-0">Kelola akun pengguna dan role.</p>
        </div>
        @if(user_can('sistem.user.create') || user_can('sistem.user.manage'))
        <a href="{{ route('system.users.create') }}" class="btn btn-primary rounded-pill px-4 fw-bold">
            <i class="fa-solid fa-plus me-2"></i>Tambah User
        </a>
        @endif
    </div>

    @if(session('success'))
        <div class="alert alert-success border-0 shadow-sm alert-dismissible fade show" role="alert">
            <i class="fa-solid fa-check-circle me-2" aria-hidden="true"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup pesan"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger border-0 shadow-sm"><i class="fa-solid fa-triangle-exclamation me-2"></i> {{ session('error') }}</div>
    @endif

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Nama</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Dibuat</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($users as $user)
                        <tr>
                            <td class="fw-semibold">{{ $user->name }}</td>
                            <td>{{ $user->email }}</td>
                            <td>
                                @foreach($user->roles as $role)
                                    <span class="badge bg-primary-subtle text-primary">{{ $role->name }}</span>
                                @endforeach
                            </td>
                            <td>
                                @if($user->trashed())
                                    <span class="badge bg-danger-subtle text-danger">Dihapus</span>
                                @else
                                    <span class="badge bg-success-subtle text-success">Aktif</span>
                                @endif
                            </td>
                            <td>{{ $user->created_at?->format('d M Y') }}</td>
                            <td class="text-end">
                                @if(user_can('sistem.user.edit') || user_can('sistem.user.manage'))
                                <a href="{{ route('system.users.edit', $user->id) }}" class="btn btn-sm btn-outline-primary">
                                    <i class="fa-solid fa-pen"></i>
                                </a>
                                @endif
                                @can('sistem.user.manage')
                                <button type="button" class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#resetPassword{{ $user->id }}">
                                    <i class="fa-solid fa-key"></i>
                                </button>
                                @endcan
                                @if(user_can('sistem.user.delete') || user_can('sistem.user.manage'))
                                @if(! $user->hasRole('super_admin'))
                                <form action="{{ route('system.users.destroy', $user->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Hapus user ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
                                </form>
                                @endif
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">Belum ada user.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $users->links() }}
        </div>
    </div>
</div>

@can('sistem.user.manage')
@foreach($users as $user)
<div class="modal fade" id="resetPassword{{ $user->id }}" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" action="{{ route('system.users.reset-password', $user->id) }}" method="POST">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Reset Password: {{ $user->name }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Password Baru</label>
                    <input type="password" name="password" class="form-control @error('password') is-invalid @enderror" required>
                    @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label">Konfirmasi Password</label>
                    <input type="password" name="password_confirmation" class="form-control" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-warning">Reset Password</button>
            </div>
        </form>
    </div>
</div>
@endforeach
@endcan
@endsection
