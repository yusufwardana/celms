@extends('installer.layouts.master', ['step' => 6])

@section('content')
<div class="text-center py-4">
    <i class="fa-solid fa-circle-notch fa-spin fa-4x text-primary mb-3" aria-hidden="true"></i>
    <h4 class="fw-bold">Sistem Sedang Bekerja</h4>
    <p class="text-muted">Tunggu beberapa saat, sistem sedang melakukan migrasi database, seeding struktur, dan pembuatan symlink. Jangan tutup browser Anda.</p>
</div>

<div class="progress mb-4">
    <div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" id="progressBar" style="width: 0%;">0%</div>
</div>

<div class="card">
    <div class="card-body p-3">
        <div id="logOutput" style="max-height: 300px; overflow-y: auto; font-family: monospace; font-size: 0.85rem;"></div>
    </div>
</div>

<div class="text-center mt-4 d-none" id="finishArea">
    <a href="{{ route('installer.admin') }}" class="btn btn-primary btn-lg">
        <i class="bi bi-arrow-right me-2"></i> Lanjutkan Setup Admin
    </a>
</div>
@endsection

@push('scripts')
<script>
    const steps = [
        { name: 'Men-generate .env...', url: '{{ route('installer.process.env') }}' },
        { name: 'Men-generate APP_KEY...', url: '{{ route('installer.process.key') }}' },
        { name: 'Membuat Storage Symlink...', url: '{{ route('installer.process.symlink') }}' },
        { name: 'Menjalankan Migrasi Database...', url: '{{ route('installer.process.migrate') }}' },
        { name: 'Menjalankan Seeder...', url: '{{ route('installer.process.seed') }}' },
    ];

    const totalSteps = steps.length;
    let currentStep = 0;

    function logStatus(msg, isError = false) {
        const color = isError ? 'text-danger' : 'text-success';
        const prefix = isError ? '[ERROR]' : '[OK]';
        const el = document.getElementById('logOutput');
        el.innerHTML += `<div class="${color}"> > ${msg}</div>`;
        el.scrollTop = el.scrollHeight;
    }

    function updateProgress(step) {
        const pct = Math.round(((step + 1) / totalSteps) * 100);
        const bar = document.getElementById('progressBar');
        bar.style.width = pct + '%';
        bar.textContent = pct + '%';
    }

    async function runStep() {
        if (currentStep >= totalSteps) {
            logStatus('Instalasi selesai!');
            document.getElementById('finishArea').classList.remove('d-none');
            return;
        }

        const step = steps[currentStep];
        logStatus(step.name.replace('...', '...'));

        try {
            const response = await fetch(step.url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });

            const data = await response.json();

            if (response.ok && data.success) {
                logStatus(data.message || step.name.replace('...', ' selesai.'));
                updateProgress(currentStep);
                currentStep++;
                if (currentStep >= totalSteps) {
                    logStatus('Struktur database siap. Lanjutkan ke setup super admin.');
                    document.getElementById('finishArea').classList.remove('d-none');
                    return;
                }
                runStep();
            } else {
                logStatus(data.message || 'Gagal pada langkah: ' + step.name, true);
            }
        } catch (error) {
            logStatus('Network error: ' + error.message, true);
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        logStatus('Memulai proses instalasi...');
        runStep();
    });
</script>
@endpush