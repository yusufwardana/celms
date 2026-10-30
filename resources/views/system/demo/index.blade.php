@extends('layouts.app')

@section('title', 'Demo Data')

@section('content')
<div class="container-fluid">
    <div class="row mb-3">
        <div class="col">
            <h4 class="mb-0">Demo Data</h4>
            <small class="text-muted">Import paket demo data (ZIP) untuk menguji seluruh fitur aplikasi.</small>
        </div>
    </div>

    @if (session('flash'))
        <div class="alert alert-{{ session('flash')['type'] === 'error' ? 'danger' : session('flash')['type'] }} alert-dismissible fade show" role="alert">
            {{ session('flash')['message'] }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if (session('demo_preview') && user_can('sistem.demo.import'))
        <div class="card mb-3 border-primary">
            <div class="card-header bg-primary text-white">
                <i class="fa-solid fa-flask me-1"></i> Preview Paket: {{ session('demo_preview')['package'] }} v{{ session('demo_preview')['version'] }}
            </div>
            <div class="card-body">
                <table class="table table-sm table-striped mb-3">
                    <thead>
                        <tr><th>Entity</th><th class="text-end">Jumlah Record</th></tr>
                    </thead>
                    <tbody>
                        @foreach (session('demo_preview')['counts'] as $entity => $count)
                            <tr><td>{{ $entity }}</td><td class="text-end">{{ $count }}</td></tr>
                        @endforeach
                        <tr class="fw-bold"><td>Media Files</td><td class="text-end">{{ session('demo_preview')['media_count'] }}</td></tr>
                    </tbody>
                </table>
                <div class="alert alert-warning mb-3">
                    <i class="fa-solid fa-triangle-exclamation me-1"></i>
                    Import membuat data baru. Data production tidak dihapus atau ditimpa. Import ulang tidak akan menggandakan data (idempotent).
                </div>
                <form action="{{ route('system.demo.import') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <label for="package-import" class="form-label">Pilih ulang file ZIP untuk diimpor:</label>
                    <input type="file" class="form-control mb-2" id="package-import" name="package" accept=".zip" required>
                    <button type="submit" class="btn btn-primary" onclick="return confirm('Mulai import demo data?')">
                        <i class="fa-solid fa-download me-1"></i> Import Demo Data
                    </button>
                </form>
            </div>
        </div>
    @endif

    @if (session('demo_result'))
        <div class="alert alert-success">
            <strong>Hasil Import:</strong>
            <ul class="mb-0 mt-2">
                @foreach (session('demo_result')['imported'] as $entity => $count)
                    <li>{{ $entity }}: <strong>{{ $count }}</strong> diimpor</li>
                @endforeach
                @if (session('demo_result')['skipped'])
                    @foreach (session('demo_result')['skipped'] as $entity => $count)
                        <li>{{ $entity }}: <strong>{{ $count }}</strong> dilewati (sudah ada)</li>
                    @endforeach
                @endif
            </ul>
        </div>
    @endif

    @if(user_can('sistem.demo.import'))<div class="card">
        <div class="card-header"><i class="fa-solid fa-file-zipper me-1"></i> Upload Paket Demo</div>
        <div class="card-body">
            <form action="{{ route('system.demo.validate') }}" method="POST" enctype="multipart/form-data" class="row g-3 align-items-end">
                @csrf
                <div class="col-md-6">
                    <label for="package" class="form-label">File ZIP (<code>smangunlib-demo.zip</code>, maks 20 MB)</label>
                    <input type="file" class="form-control @error('package') is-invalid @enderror" id="package" name="package" accept=".zip" required>
                    @error('package')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <button type="submit" class="btn btn-outline-primary">
                        <i class="fa-solid fa-magnifying-glass me-1"></i> Validate Package
                    </button>
                </div>
            </form>
        </div>
    </div>@endif
</div>
@endsection
