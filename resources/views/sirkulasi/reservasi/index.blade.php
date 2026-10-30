@extends('layouts.app')

@section('title', 'Reservasi Buku')

@section('content')
<div class="fade-in">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">Reservasi Buku</h3>
            <p class="text-muted mb-0">{{ user_can('sirkulasi.reservasi.approve') ? 'Kelola antrian reservasi anggota.' : 'Lihat antrian reservasi anggota.' }}</p>
        </div>
        <form method="GET" class="d-flex gap-2">
            <label for="reservation-status" class="visually-hidden">Filter status reservasi</label>
            <select id="reservation-status" name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                <option value="menunggu" @selected($status === 'menunggu')>Menunggu</option>
                <option value="tersedia" @selected($status === 'tersedia')>Tersedia</option>
                <option value="diambil" @selected($status === 'diambil')>Diambil</option>
                <option value="batal" @selected($status === 'batal')>Batal</option>
            </select>
        </form>
    </div>

    @foreach(['success', 'error'] as $msg)
        @if(session($msg))
        <div class="alert alert-{{ $msg === 'success' ? 'success' : 'danger' }} alert-dismissible fade show" role="alert">
            {{ session($msg) }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup pesan"></button>
        </div>
        @endif
    @endforeach

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4">
            <div class="table-responsive">
                <table class="table table-hover align-middle w-100">
                    <caption class="visually-hidden">Daftar reservasi buku anggota</caption>
                    <thead class="table-light">
                        <tr>
                            <th>Anggota</th>
                            <th>Buku</th>
                            <th>Tgl Reservasi</th>
                            <th>Kadaluarsa</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($reservasi as $r)
                        <tr>
                            <td>{{ $r->anggota?->nama_lengkap ?? $r->anggota?->nomor_anggota ?? '-' }}</td>
                            <td>{{ $r->buku?->judul ?? '-' }}</td>
                            <td>{{ $r->tanggal_reservasi?->format('d/m/Y H:i') ?? '-' }}</td>
                            <td>{{ $r->tanggal_kadaluarsa?->format('d/m/Y') ?? '-' }}</td>
                            <td>
                                @php $statusLabels = ['menunggu' => 'Menunggu', 'tersedia' => 'Tersedia', 'diambil' => 'Diambil', 'batal' => 'Batal']; $badge = ['menunggu' => 'warning', 'tersedia' => 'info', 'diambil' => 'success', 'batal' => 'secondary'][$r->status] ?? 'light'; @endphp
                                <span class="badge bg-{{ $badge }}">{{ $statusLabels[$r->status] ?? ucfirst($r->status) }}</span>
                            </td>
                            <td class="text-end">
                                <div class="reservation-actions">
                                @if($r->status === 'menunggu' && user_can('sirkulasi.reservasi.approve'))
                                <form method="POST" action="{{ route('sirkulasi.reservasi.fulfill', $r) }}" class="d-inline">
                                    @csrf
                                    <button class="btn btn-sm btn-success">Penuhi</button>
                                </form>
                                <form method="POST" action="{{ route('sirkulasi.reservasi.cancel', $r) }}" class="d-inline" onsubmit="return confirm('Batalkan reservasi ini?');">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-danger">Batal</button>
                                </form>
                                @elseif($r->status === 'tersedia' && $r->peminjaman && user_can('sirkulasi.reservasi.approve'))
                                <a href="{{ route('permohonan.admin.handover.form', $r->peminjaman->id) }}" class="btn btn-sm btn-primary">Handover</a>
                                @else
                                <span class="text-muted small">—</span>
                                @endif
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">{{ $status ? 'Tidak ada reservasi dengan status '.(['menunggu' => 'Menunggu', 'tersedia' => 'Tersedia', 'diambil' => 'Diambil', 'batal' => 'Batal'][$status] ?? ucfirst($status)).'.' : 'Belum ada reservasi.' }}</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $reservasi->links() }}
        </div>
    </div>
</div>
@endsection