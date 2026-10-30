@extends('layouts.app')

@section('title', $role ? 'Edit Role: ' . $role->name : 'Tambah Role')

@section('content')
<div class="fade-in">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">{{ $role ? 'Edit Role' : 'Tambah Role' }}</h3>
            <a href="{{ route('system.roles.index') }}" class="text-muted small"><i class="fa-solid fa-arrow-left me-1"></i>Kembali</a>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger border-0 shadow-sm">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4">
            <form action="{{ $role ? route('system.roles.update', $role->id) : route('system.roles.store') }}" method="POST">
                @csrf
                @if($role) @method('PUT') @endif

                <div class="col-md-6 mb-4">
                    <label class="form-label">Nama Role</label>
                    <input type="text" name="name" value="{{ old('name', $role?->name) }}" class="form-control @error('name') is-invalid @enderror" required @if($role && $role->name === 'super_admin') disabled @endif>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <h6 class="fw-bold mb-3">Permissions</h6>
                @foreach($permissions as $group => $groupPermissions)
                <div class="border rounded-3 p-3 mb-3">
                    <h6 class="fw-semibold text-primary text-capitalize mb-2">{{ $group }}</h6>
                    <div class="row">
                        @foreach($groupPermissions as $permission)
                        <div class="col-md-4 mb-1">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $permission->id }}" id="perm-{{ $permission->id }}"
                                    @checked(in_array($permission->id, $rolePermissionIds))>
                                <label class="form-check-label" for="perm-{{ $permission->id }}">{{ $permission->name }}</label>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>
                @endforeach

                <div class="mt-4">
                    <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold">Simpan</button>
                    <a href="{{ route('system.roles.index') }}" class="btn btn-light rounded-pill px-4">Batal</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection