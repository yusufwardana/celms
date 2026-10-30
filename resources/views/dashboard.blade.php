@extends('layouts.app')

@section('title', 'Dashboard - SMAN GUN LIB')

@section('content')
<div class="dashboard-page fade-in">
    <header class="dashboard-heading">
        <div>
            <p class="dashboard-eyebrow">PUSAT OPERASIONAL PERPUSTAKAAN</p>
            <h1 class="dashboard-title">Dashboard</h1>
            <p class="dashboard-subtitle">Selamat datang kembali, {{ Auth::user()->name }}. Pantau sirkulasi dan aktivitas terbaru dari satu tempat.</p>
        </div>
        @if(user_can('permohonan.admin.view'))
            <a href="{{ route('permohonan.admin.index') }}" class="btn btn-primary dashboard-heading-action"><i class="fa-solid fa-plus me-2" aria-hidden="true"></i>Transaksi baru</a>
        @endif
    </header>

    <section class="mb-4" aria-labelledby="metrics-title">
        <div class="dashboard-section-label" id="metrics-title">Ringkasan operasional</div>
        <div class="dashboard-stat-grid">
            @foreach([
                ['Eksemplar tercatat', $stats['totalEksemplar'], '+'.number_format($stats['eksemplarBulanIni']).' ditambahkan bulan ini', 'fa-book', 'primary'],
                ['Anggota aktif', $stats['totalAnggota'], '+'.number_format($stats['anggotaBulanIni']).' terdaftar bulan ini', 'fa-users', 'success'],
                ['Sedang dipinjam', $stats['bukuDipinjam'], 'Eksemplar dalam sirkulasi', 'fa-hand-holding-hand', 'warning'],
                ['Perlu ditindak', $stats['bukuTerlambat'], 'Eksemplar melewati jatuh tempo', 'fa-clock-rotate-left', 'danger'],
            ] as $card)
                <div class="dashboard-stat-card {{ $card[4] === 'danger' ? 'dashboard-stat-card-alert' : '' }}">
                    <div class="dashboard-stat-icon dashboard-stat-icon-{{ $card[4] }}"><i class="fa-solid {{ $card[3] }}" aria-hidden="true"></i></div>
                    <div><p class="dashboard-stat-label">{{ $card[0] }}</p><p class="dashboard-stat-value">{{ number_format($card[1]) }}</p><p class="dashboard-stat-note">{{ $card[2] }}</p></div>
                </div>
            @endforeach
        </div>
    </section>

    <div class="row g-4 mb-4">
        <div class="col-xl-8">
            <section class="dashboard-panel h-100" aria-labelledby="loan-chart-title">
                <div class="dashboard-panel-header"><div><p class="dashboard-panel-kicker">TREN HISTORIS</p><h2 id="loan-chart-title" class="dashboard-panel-title">Peminjaman per bulan</h2><p class="dashboard-panel-description">Jumlah transaksi berdasarkan tanggal pinjam.</p></div>
                    @if(array_sum($peminjamanChart) > 0)<label class="visually-hidden" for="yearFilter">Pilih tahun statistik</label><select id="yearFilter" class="form-select form-select-sm dashboard-year-filter">@foreach($availableYears as $year)<option value="{{ $year }}" @selected($year == $currentYear)>{{ $year }}</option>@endforeach</select>@endif
                </div>
                <div class="dashboard-panel-body">@if(array_sum($peminjamanChart) > 0)@php $monthLabels = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember']; $chartTotal = array_sum($peminjamanChart); $chartPeak = max($peminjamanChart); $chartPeakMonth = $monthLabels[array_search($chartPeak, $peminjamanChart, true)]; @endphp<span id="loan-chart-summary" class="visually-hidden">Total {{ number_format($chartTotal) }} transaksi pada {{ $currentYear }}. Bulan tertinggi: {{ $chartPeakMonth }} dengan {{ number_format($chartPeak) }} transaksi.</span><div class="chart-container chart-container-lg" aria-describedby="loan-chart-summary"><canvas id="peminjamanChart" role="img" aria-label="Grafik peminjaman bulanan"></canvas></div><span id="chart-status" class="visually-hidden" role="status" aria-live="polite"></span>@else<div class="dashboard-empty-state"><i class="fa-solid fa-chart-line" aria-hidden="true"></i><strong>Belum ada histori peminjaman</strong><span>Grafik akan muncul setelah transaksi tercatat.</span></div>@endif</div>
            </section>
        </div>
        <div class="col-xl-4">
            <section class="dashboard-panel h-100" aria-labelledby="visitor-title"><div class="dashboard-panel-header"><div><p class="dashboard-panel-kicker">HARI INI</p><h2 id="visitor-title" class="dashboard-panel-title">Pengunjung</h2><p class="dashboard-panel-description">Buku tamu berdasarkan tipe pengunjung.</p></div></div><div class="dashboard-panel-body dashboard-visitor-body">@if($pengunjung['total'] > 0)<div class="chart-container chart-container-sm"><canvas id="pengunjungChart" role="img" aria-label="Komposisi pengunjung hari ini"></canvas></div><div class="dashboard-visitor-total"><strong>{{ number_format($pengunjung['total']) }}</strong><span>pengunjung hari ini</span></div>@else<div class="dashboard-empty-state dashboard-empty-state-compact"><i class="fa-solid fa-users" aria-hidden="true"></i><strong>Belum ada kunjungan</strong><span>Belum ada entri buku tamu hari ini.</span></div>@endif</div></section>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            <section class="dashboard-panel" aria-labelledby="recent-loans-title"><div class="dashboard-panel-header"><div><p class="dashboard-panel-kicker">AKTIVITAS SIRKULASI</p><h2 id="recent-loans-title" class="dashboard-panel-title">Transaksi terbaru</h2><p class="dashboard-panel-description">Sepuluh transaksi terakhir yang tercatat.</p></div><a href="{{ route('permohonan.admin.index') }}" class="dashboard-panel-link">Kelola sirkulasi <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div><div class="table-responsive dashboard-table-wrap"><table id="tabelPeminjaman" class="table dashboard-table align-middle w-100"><caption class="visually-hidden">Transaksi peminjaman terbaru</caption><thead><tr><th>No. transaksi</th><th>Peminjam</th><th>Judul</th><th>Tanggal</th><th>Status</th></tr></thead><tbody>
                @forelse($peminjamanTerbaru as $trx)
                    @php $detail = $trx->detailPeminjaman->first(); $buku = $detail?->eksemplar?->buku; $late = $detail?->status === 'dipinjam' && $trx->due_date?->isPast(); $label = $detail?->status === 'dikembalikan' ? 'Dikembalikan' : ($late ? 'Terlambat' : 'Dipinjam'); $badge = $detail?->status === 'dikembalikan' ? 'dashboard-badge-success' : ($late ? 'dashboard-badge-danger' : 'dashboard-badge-primary'); @endphp
                    <tr><td><span class="dashboard-transaction-id">{{ $trx->nomor_transaksi }}</span></td><td>{{ $trx->anggota?->user?->name ?? '-' }}<small>{{ ucfirst($trx->anggota?->tipe_anggota ?? '') }}</small></td><td>{{ $buku?->judul ?? '-' }}<small>{{ $buku?->penulis ?? 'Penulis tidak tersedia' }}</small></td><td>{{ $trx->tanggal_pinjam?->format('d M Y') ?? '-' }}</td><td><span class="dashboard-badge {{ $badge }}">{{ $label }}</span></td></tr>
                @empty
                    <tr><td colspan="5"><div class="dashboard-table-empty"><i class="fa-solid fa-inbox" aria-hidden="true"></i>Belum ada transaksi peminjaman.</div></td></tr>
                @endforelse
            </tbody></table></div></section>
        </div>
        <div class="col-xl-4"><section class="dashboard-panel" aria-labelledby="activity-title"><div class="dashboard-panel-header"><div><p class="dashboard-panel-kicker">JEJAK SISTEM</p><h2 id="activity-title" class="dashboard-panel-title">Aktivitas terbaru</h2></div></div><div class="dashboard-activity-list">
            @forelse($aktivitasTerbaru->take(5) as $log)
                @php $style = $log->action === 'deleted' ? 'danger' : ($log->action === 'updated' ? 'warning' : 'primary'); $icon = $log->action === 'deleted' ? 'fa-trash' : ($log->action === 'updated' ? 'fa-pen' : 'fa-plus'); @endphp
                <div class="dashboard-activity-item"><span class="dashboard-activity-icon dashboard-activity-{{ $style }}"><i class="fa-solid {{ $icon }}" aria-hidden="true"></i></span><div><strong>{{ str_contains($log->model_type, 'Denda') ? 'Denda diperbarui' : (str_contains($log->model_type, 'Peminjaman') ? 'Peminjaman diperbarui' : ucfirst($log->action).' data') }}</strong><p>{{ $log->after_data['action'] ?? class_basename($log->model_type) }}</p><time datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->diffForHumans() }}</time></div></div>
            @empty
                <div class="dashboard-empty-state dashboard-empty-state-compact"><i class="fa-solid fa-clock" aria-hidden="true"></i><strong>Belum ada aktivitas</strong><span>Jejak aktivitas akan tampil di sini.</span></div>
            @endforelse
        </div></section></div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const themeColor = (name, fallback) => getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback;
    const primary = themeColor('--primary-color', '#1195AD'); const success = themeColor('--success-color', '#2BB673'); const warning = themeColor('--warning-color', '#F4A261'); const text = themeColor('--text-color', '#1B2A2F');
    const canvas = document.getElementById('peminjamanChart'); const visitor = document.getElementById('pengunjungChart'); const status = document.getElementById('chart-status'); const summary = document.getElementById('loan-chart-summary');
    const monthLabels = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    const updateSummary = (data, year) => { const total = data.reduce((sum, value) => sum + Number(value), 0); const peak = Math.max(...data); const peakMonth = monthLabels[data.indexOf(peak)]; if (summary) summary.textContent = `Total ${total.toLocaleString('id-ID')} transaksi pada ${year}. Bulan tertinggi: ${peakMonth} dengan ${peak.toLocaleString('id-ID')} transaksi.`; };
    if (canvas && typeof Chart !== 'undefined') { const context = canvas.getContext('2d'); const fill = context.createLinearGradient(0, 0, 0, 320); fill.addColorStop(0, primary + '55'); fill.addColorStop(1, primary + '00'); const chart = new Chart(context, { type: 'line', data: { labels: ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'], datasets: [{ label: 'Transaksi peminjaman', data: @json($peminjamanChart), borderColor: primary, backgroundColor: fill, borderWidth: 2, pointBackgroundColor: primary, fill: true, tension: .35 }] }, options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { callbacks: { label: item => item.raw + ' transaksi' } } }, scales: { y: { beginAtZero: true, ticks: { precision: 0, color: text } }, x: { ticks: { color: text } } } } }); document.getElementById('yearFilter')?.addEventListener('change', function () { const year = this.value; this.disabled = true; if (status) status.textContent = `Memuat data peminjaman tahun ${year}.`; fetch(`{{ route('dashboard.chart-data') }}?year=${encodeURIComponent(year)}`, { headers: { Accept: 'application/json' } }).then(response => { if (!response.ok) throw new Error('Gagal memuat data'); return response.json(); }).then(response => { if (!Array.isArray(response.data) || response.data.length !== 12) throw new Error('Format data tidak valid'); chart.data.datasets[0].data = response.data; chart.update(); updateSummary(response.data, year); if (status) status.textContent = `Data peminjaman tahun ${year} berhasil dimuat.`; }).catch(() => { if (status) status.textContent = `Data peminjaman tahun ${year} gagal dimuat. Silakan coba lagi.`; }).finally(() => { this.disabled = false; }); }); }
    if (visitor && typeof Chart !== 'undefined') new Chart(visitor.getContext('2d'), { type: 'doughnut', data: { labels: ['Siswa', 'Guru', 'Umum'], datasets: [{ data: [{{ $pengunjung['siswa'] }}, {{ $pengunjung['guru'] }}, {{ $pengunjung['umum'] }}], backgroundColor: [primary, success, warning], borderWidth: 0 }] }, options: { responsive: true, maintainAspectRatio: false, cutout: '72%', plugins: { legend: { position: 'bottom', labels: { color: text, usePointStyle: true } } } } });
});
</script>
@endpush