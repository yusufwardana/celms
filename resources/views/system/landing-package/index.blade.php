@extends('layouts.app')
@section('title', 'Pembaruan Konten Beranda')
@section('content')
<div class="fade-in">
    <div class="d-flex flex-wrap gap-3 justify-content-between align-items-start mb-4">
        <div><h3 class="fw-bold">Pembaruan konten beranda</h3><p class="text-muted mb-0">Unggah ZIP konten dari Dev Center, tinjau perubahannya, lalu terapkan.</p></div>
        <a href="{{ route('system.update') }}" class="btn btn-outline-secondary">System Update</a>
    </div>
    <div class="alert alert-info">Paket mencakup konten, menu, informasi publik, dan media beranda. Konten tujuan yang tidak ada di paket tetap disimpan. Versi kode aplikasi tidak berubah.</div>
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    @if(session('landing_content_result'))
        @php($result = session('landing_content_result'))
        <div class="alert alert-success" role="status">
            Konten berhasil diproses: {{ $result['counts']['create'] ?? 0 }} ditambahkan, {{ $result['counts']['update'] ?? 0 }} diperbarui, {{ $result['counts']['restore'] ?? 0 }} dipulihkan, {{ $result['counts']['link'] ?? 0 }} data lama dicocokkan, {{ $result['counts']['skip'] ?? 0 }} tetap sama.
            @if($result['backup'])<div class="small mt-2">Backup database sebelum perubahan tersimpan di <code class="text-break">{{ $result['backup'] }}</code>. ZIP ini dapat diambil melalui File Manager cPanel.</div>@endif
        </div>
    @endif
    @if(user_can('sistem.update.upload'))
    <div class="card border-0 shadow-sm rounded-4 mb-4"><div class="card-body p-4">
        <h5>Unggah paket konten</h5>
        <form method="POST" action="{{ route('system.landing-package.preview') }}" enctype="multipart/form-data">
            @csrf
            <label for="landing-package" class="form-label">ZIP beranda bertanda tangan · maksimal 50 MB</label>
            <input id="landing-package" name="package" type="file" class="form-control mb-3" accept=".zip" required>
            <button class="btn btn-primary" type="submit">Validasi dan tinjau perubahan</button>
        </form>
    </div></div>
    @endif
    @if($preview)
    <div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
        <h5>Preview pembaruan</h5><p>{{ $preview['description'] }}</p>
        <p class="text-muted small">Dibuat {{ $preview['created_at'] }} · {{ $preview['media_count'] }} media · preview berlaku 30 menit.</p>
        <p><strong>{{ $preview['counts']['create'] ?? 0 }}</strong> tambahan · <strong>{{ $preview['counts']['update'] ?? 0 }}</strong> pembaruan · <strong>{{ $preview['counts']['restore'] ?? 0 }}</strong> pemulihan · <strong>{{ $preview['counts']['link'] ?? 0 }}</strong> data lama dicocokkan · <strong>{{ $preview['counts']['skip'] ?? 0 }}</strong> tetap sama.</p>
        <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Bagian</th><th>Konten</th><th>Tindakan</th></tr></thead><tbody>
            @foreach($preview['rows'] as $row)
            <tr><td>{{ ['contents' => 'Konten', 'menus' => 'Menu', 'settings' => 'Informasi publik'][$row['kind']] }}</td><td class="text-break">{{ $row['label'] }}</td><td>{{ ['create' => 'Tambahkan', 'update' => 'Perbarui', 'restore' => 'Pulihkan', 'link' => 'Cocokkan data lama', 'skip' => 'Tetap sama'][$row['action']] }}</td></tr>
            @endforeach
        </tbody></table></div>
        @if(user_can('sistem.update.upload'))
        <p class="small text-muted">Sebelum menerapkan perubahan, sistem membuat backup database. Jika konten tujuan berubah setelah preview, impor dihentikan agar dapat ditinjau ulang.</p>
        <form method="POST" action="{{ route('system.landing-package.apply') }}">@csrf<input type="hidden" name="token" value="{{ $preview['token'] }}"><button type="submit" class="btn btn-primary">Terapkan konten beranda</button></form>
        @endif
    </div></div>
    @endif
</div>
@endsection
