@extends('layouts.app')

@section('title', 'Manajemen Role')

@section('content')
<div class="fade-in">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">Manajemen Role</h3>
            <p class="text-muted mb-0">Kelola role dan permission.</p>
        </div>
        @if(user_can('sistem.role.create') || user_can('sistem.role.manage'))
        <a href="{{ route('system.roles.create') }}" class="btn btn-primary rounded-pill px-4 fw-bold"><i class="fa-solid fa-plus me-2"></i>Tambah Role</a>
        @endif
    </div>

    @if(session('success'))
        <div class="alert alert-success border-0 shadow-sm"><i class="fa-solid fa-check-circle me-2"></i> {{ session('success') }}</div>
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
                            <th>Jumlah User</th>
                            <th>Jumlah Permission</th>
                            <th>Dibuat</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($roles as $role)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $roleLabels[$role->name] ?? ucwords(str_replace('_', ' ', $role->name)) }}</div>
                                @if(isset($roleDescriptions[$role->name]))
                                    <small class="text-muted">{{ $roleDescriptions[$role->name] }}</small>
                                @endif
                                @if(\App\Services\PermissionService::isProtectedRole($role))
                                    <span class="badge bg-secondary-subtle text-secondary ms-1">Role sistem</span>
                                @endif
                            </td>
                            <td>{{ $role->users_count }}</td>
                            <td>
                                @if($role->name === 'super_admin')
                                    <span class="badge bg-warning-subtle text-warning">Akses penuh / bypass</span>
                                    <small class="d-block text-muted">{{ $role->permissions->count() }} permission langsung</small>
                                @else
                                    {{ $role->permissions->count() }} langsung
                                @endif
                            </td>
                            <td>{{ $role->created_at?->format('d M Y') }}</td>
                            <td class="text-end">
                                @if(user_can('sistem.role.edit') || user_can('sistem.role.manage'))
                                @if(! \App\Services\PermissionService::isProtectedRole($role))
                                <a href="{{ route('system.roles.edit', $role->id) }}" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-pen"></i></a>
                                @endif
                                @endif
                                @if(user_can('sistem.role.delete') || user_can('sistem.role.manage'))
                                @if(! \App\Services\PermissionService::isProtectedRole($role))
                                <form action="{{ route('system.roles.destroy', $role->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Hapus role ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
                                </form>
                                @endif
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada role.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $roles->links() }}
        </div>
    </div>
</div>
@endsection