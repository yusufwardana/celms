<?php

namespace App\Http\Controllers\Koleksi;

use App\Http\Controllers\Controller;
use App\Models\Buku;
use App\Models\Eksemplar;
use App\Services\BukuImportAssets;
use App\Services\BukuImportService;
use App\Services\SpreadsheetCatalogRebuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Exception;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class BukuImportController extends Controller
{
    private const IMPORT_TIMEOUT_SECONDS = 600;

    public function __construct(
        private readonly BukuImportService $service,
        private readonly BukuImportAssets $assets,
        private readonly SpreadsheetCatalogRebuilder $catalogRebuilder,
    ) {}

    public function catalogRebuildPreview(): View
    {
        return view('koleksi.buku.rebuild-preview', ['preview' => $this->catalogRebuilder->preview()]);
    }

    public function catalogRebuild(): View
    {
        $result = $this->catalogRebuilder->rebuild();

        return view('koleksi.buku.import-result', compact('result'));
    }

    public function create(): View
    {
        $this->cleanupExpired();

        return view('koleksi.buku.import');
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $workbook = new Spreadsheet;
            $sheet = $workbook->getActiveSheet();
            foreach (BukuImportService::HEADERS as $index => $header) {
                $sheet->setCellValueExplicit([$index + 1, 1], $header, DataType::TYPE_STRING);
                $sheet->getColumnDimensionByColumn($index + 1)->setWidth(24);
                $sheet->getStyle([$index + 1, 2, $index + 1, 1001])->getNumberFormat()->setFormatCode('@');
            }
            $sheet->freezePane('A2');
            (new Xlsx($workbook))->save('php://output');
            $workbook->disconnectWorksheets();
        }, 'template-import-buku.xlsx');
    }

    public function preview(Request $request): View
    {
        $request->validate(['file' => 'required|file|mimes:xlsx,xls,csv|max:10240', 'archive' => 'nullable|file|mimes:zip|max:51200']);
        $this->cleanupExpired();
        $token = Str::random(64);
        $directory = 'buku-imports/'.$token;
        try {
            $file = $request->file('file')->store($directory, 'local');
            $assets = $request->hasFile('archive') ? $this->assets->unpack($request->file('archive')->getRealPath(), $directory) : [];
            $preview = $this->service->preview(Storage::disk('local')->path($file), $assets);
            if ($preview['errors'] === []) {
                $this->authorizeUpdates($preview['rows']);
            }
            if (array_sum(array_column($preview['rows'], 'jumlah_eksemplar')) > 0) {
                Gate::authorize('create', Eksemplar::class);
            }
            $metadata = ['user_id' => $request->user()->id, 'expires_at' => now()->addMinutes(30)->timestamp, 'rows' => $preview['rows'], 'assets' => $assets];
            if (! Storage::disk('local')->put($directory.'/preview.json', json_encode($metadata, JSON_THROW_ON_ERROR))) {
                throw new \RuntimeException('Gagal menyimpan preview.');
            }

            return view('koleksi.buku.import-preview', compact('preview', 'token'));
        } catch (Throwable $exception) {
            Storage::disk('local')->deleteDirectory($directory);
            if ($exception instanceof Exception) {
                throw ValidationException::withMessages(['file' => 'Spreadsheet tidak dapat dibaca.']);
            }
            throw $exception;
        }
    }

    public function confirm(Request $request): View|RedirectResponse
    {
        $request->validate(['token' => ['required', 'regex:/^[a-zA-Z0-9]{64}$/D']]);
        $token = $request->string('token')->toString();
        $directory = 'buku-imports/'.$token;
        $lock = Cache::lock('buku-imports:'.$token, self::IMPORT_TIMEOUT_SECONDS + 60);
        if (! $lock->get()) {
            return back()->withErrors(['token' => 'Import sedang diproses.']);
        }
        $originalExecutionLimit = (int) ini_get('max_execution_time');
        $executionLimitChanged = false;
        try {
            $disk = Storage::disk('local');
            abort_unless($disk->exists($directory.'/preview.json'), 404);
            $metadata = json_decode($disk->get($directory.'/preview.json'), true, 512, JSON_THROW_ON_ERROR);
            abort_unless($metadata['user_id'] === $request->user()->id, 404);
            abort_if($metadata['consumed'] ?? false, 410, 'Preview telah digunakan. Unggah ulang file.');
            if ($metadata['expires_at'] <= now()->timestamp) {
                $disk->deleteDirectory($directory);
                throw ValidationException::withMessages(['token' => 'Preview kedaluwarsa. Unggah ulang file.']);
            }
            if (array_sum(array_column($metadata['rows'], 'jumlah_eksemplar')) > 0) {
                Gate::authorize('create', Eksemplar::class);
            }
            $executionLimitChanged = set_time_limit(self::IMPORT_TIMEOUT_SECONDS);
            if (! $executionLimitChanged) {
                throw ValidationException::withMessages(['token' => 'Server tidak dapat menyesuaikan batas waktu import. Hubungi administrator.']);
            }
            $preview = $this->service->validateRows($metadata['rows'], $metadata['assets']);
            if ($preview['errors']) {
                return view('koleksi.buku.import-preview', compact('preview', 'token'));
            }
            $this->authorizeUpdates($preview['rows']);
            $metadata['consumed'] = true;
            if (! $disk->put($directory.'/preview.json', json_encode($metadata, JSON_THROW_ON_ERROR))) {
                throw ValidationException::withMessages(['token' => 'Gagal mengunci preview. Unggah ulang file.']);
            }
            try {
                $result = $this->service->import($metadata['rows'], $metadata['assets']);
            } catch (ValidationException $exception) {
                $preview['errors'] = Arr::flatten($exception->errors());

                return view('koleksi.buku.import-preview', compact('preview', 'token'));
            } catch (Throwable $exception) {
                report($exception);
                $preview['errors'] = ['Import gagal. Semua perubahan dibatalkan. Unggah ulang dan coba kembali.'];

                return view('koleksi.buku.import-preview', compact('preview', 'token'));
            }
            $disk->deleteDirectory($directory);

            return view('koleksi.buku.import-result', compact('result'));
        } finally {
            $lock->release();
            if ($executionLimitChanged) {
                set_time_limit($originalExecutionLimit);
            }
        }
    }

    private function cleanupExpired(): void
    {
        $disk = Storage::disk('local');
        foreach ($disk->directories('buku-imports') as $directory) {
            if ($disk->lastModified($directory) < now()->subMinutes(35)->timestamp) {
                $disk->deleteDirectory($directory);
            }
        }
    }

    private function authorizeUpdates(array $rows): void
    {
        foreach ($rows as $row) {
            if (($row['action'] ?? null) === 'update') {
                Gate::authorize('update', Buku::where('kode_koleksi', $row['kode_koleksi'])->firstOrFail());
            }
        }
    }
}
