<?php

namespace App\Http\Controllers;

use App\Services\AnggotaImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AnggotaImportController extends Controller
{
    private const TTL_MINUTES = 30;

    public function __construct(private readonly AnggotaImportService $service) {}

    public function create(): View
    {
        return view('anggota.import');
    }

    public function preview(Request $request): View|RedirectResponse
    {
        $request->validate(['file' => 'required|file|mimes:xlsx,xls,csv|max:10240']);
        $token = Str::random(64);
        $filePath = $request->file('file')->store('anggota-imports');
        $metadata = ['user_id' => $request->user()->id, 'file' => $filePath, 'expires_at' => now()->addMinutes(self::TTL_MINUTES)->timestamp, 'consumed' => false];
        Storage::disk('local')->put($this->metadataPath($token), json_encode($metadata, JSON_THROW_ON_ERROR));
        $preview = $this->service->preview(Storage::disk('local')->path($filePath));

        return view('anggota.import-preview', compact('preview', 'token'));
    }

    public function confirm(Request $request): View|RedirectResponse
    {
        $request->validate(['token' => 'required|string|size:64']);
        $token = $request->string('token')->toString();
        $lock = Cache::lock('anggota-import:'.$token, 60);
        if (! $lock->get()) {
            return back()->withErrors(['token' => 'Import sedang diproses.']);
        }
        try {
            $metadata = $this->metadata($token);
            abort_unless($metadata !== null && $metadata['user_id'] === $request->user()->id, 404);
            if ($metadata['consumed'] || now()->timestamp > $metadata['expires_at']) {
                $this->remove($token, $metadata);

                return back()->withErrors(['token' => 'Preview sudah kedaluwarsa atau telah digunakan.']);
            }
            $path = Storage::disk('local')->path($metadata['file']);
            $preview = $this->service->preview($path);
            if (! $preview->isValid()) {
                return view('anggota.import-preview', compact('preview', 'token'))->with('importErrors', ['Data berubah atau tidak lagi valid.']);
            }
            $result = $this->service->import($preview);
            $metadata['consumed'] = true;
            Storage::disk('local')->put($this->metadataPath($token), json_encode($metadata, JSON_THROW_ON_ERROR));
            $this->remove($token, $metadata);

            return view('anggota.import-result', compact('result'));
        } finally {
            optional($lock)->release();
        }
    }

    private function metadataPath(string $token): string
    {
        return 'anggota-imports/'.$token.'.json';
    }

    private function metadata(string $token): ?array
    {
        $disk = Storage::disk('local');
        if (! $disk->exists($this->metadataPath($token))) {
            return null;
        }

        return json_decode($disk->get($this->metadataPath($token)), true, 512, JSON_THROW_ON_ERROR);
    }

    private function remove(string $token, array $metadata): void
    {
        $disk = Storage::disk('local');
        $disk->delete([$this->metadataPath($token), $metadata['file']]);
    }
}
