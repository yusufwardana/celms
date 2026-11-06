<?php

namespace App\Services;

use App\Http\Controllers\SystemSettingsController;
use App\Http\Requests\StoreLandingContentRequest;
use App\Models\LandingContent;
use App\Models\LandingMenu;
use App\Models\MediaAsset;
use App\Models\Setting;
use App\Support\LandingHtml;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

class LandingContentPackage
{
    private const FORMAT = 'celms-landing-content-v1';

    private const MAX_BYTES = 52428800;

    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'mp4'];

    public function allowedSettings(): array
    {
        $keys = [];
        foreach (['school', 'landing', 'contact', 'footer'] as $group) {
            foreach (SystemSettingsController::ALLOWED_KEYS[$group] as $key) {
                if (! in_array($key, ['buku_populer_list', 'buku_populer_aktif'], true)) {
                    $keys[] = $group.'.'.$key;
                }
            }
        }

        return array_merge($keys, ['library.nama_perpustakaan', 'library.jam_operasional', 'library.hari_operasional', 'library.info_libur', 'seo.meta_title', 'seo.meta_description', 'seo.meta_keyword', 'seo.og_image', 'app.footer_text', 'app.copyright']);
    }

    private function canonical(mixed $value): string
    {
        $sort = function (mixed $item) use (&$sort): mixed {
            if (! is_array($item)) {
                return $item;
            }
            if (! array_is_list($item)) {
                ksort($item, SORT_STRING);
            }

            return array_map($sort, $item);
        };

        return json_encode($sort($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    private function mediaPath(string $path): string
    {
        $path = preg_replace('#^public/#', '', $path);
        if ($path === '' || preg_match('~(^/|\\\\|:|[\x00-\x1f])~', $path)
            || collect(explode('/', $path))->contains(fn (string $part): bool => $part === '' || str_starts_with($part, '.'))
            || ! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
            throw new RuntimeException('Path media beranda tidak valid: '.$path);
        }

        return $path;
    }

    private function portableUrl(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);
        if ($host && ($host === parse_url(config('app.url'), PHP_URL_HOST) || in_array($host, ['127.0.0.1', 'localhost'], true))) {
            return (parse_url($url, PHP_URL_PATH) ?: '/').(($q = parse_url($url, PHP_URL_QUERY)) ? '?'.$q : '').(($f = parse_url($url, PHP_URL_FRAGMENT)) ? '#'.$f : '');
        }

        return $url;
    }

    private function textMedia(string $text, callable $map): string
    {
        return preg_replace_callback('~(?:https?://[^/\s"\'<>]+)?/(?:storage|media)/([^\s"\'<>?#]+)~i', function (array $match) use ($map): string {
            $host = parse_url($match[0], PHP_URL_HOST);
            if ($host && $host !== parse_url(config('app.url'), PHP_URL_HOST) && ! in_array($host, ['127.0.0.1', 'localhost'], true)) {
                return $match[0];
            }

            return $map($this->mediaPath(rawurldecode($match[1])));
        }, $text);
    }

    private function imageSetting(string $key): bool
    {
        return (bool) preg_match('/(?:logo_sekolah|logo_perpustakaan|favicon|hero_image|literasi_image|profile_photo|og_image)$/', $key);
    }

    private function exportMediaReference(string $value, array &$paths): string
    {
        $portable = $this->portableUrl($value);
        if (preg_match('~^/(?:storage|media)/([^?#]+)~', $portable, $match)) {
            $value = rawurldecode($match[1]);
        } elseif (filter_var($value, FILTER_VALIDATE_URL)) {
            $this->safeUrl($value);

            return $value;
        }
        $value = $this->mediaPath($value);
        $paths[$value] = true;

        return $value;
    }

    public function export(string $destination, string $privateKeyPath, string $description = ''): array
    {
        return DB::transaction(fn (): array => $this->exportSnapshot($destination, $privateKeyPath, $description));
    }

    private function exportSnapshot(string $destination, string $privateKeyPath, string $description): array
    {
        $key = openssl_pkey_get_private((string) file_get_contents($privateKeyPath));
        $details = $key ? openssl_pkey_get_details($key) : false;
        if (! $details || $details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] < 2048) {
            throw new RuntimeException('Private key RSA minimal 2048 bit diperlukan.');
        }
        $origin = Setting::firstOrCreate(['key' => 'landing_sync.origin'], ['value' => (string) Str::uuid(), 'type' => 'string'])->value;
        if (! Str::isUuid($origin)) {
            throw new RuntimeException('Identitas sumber konten tidak valid. Periksa landing_sync.origin.');
        }
        $paths = [];
        $add = function (string $path) use (&$paths): string {
            $path = $this->mediaPath($path);
            $paths[$path] = true;

            return '/storage/'.$path;
        };
        $contents = LandingContent::orderBy('id')->get()->map(function (LandingContent $model) use ($add, &$paths): array {
            $data = Arr::only($model->attributesToArray(), $model->getFillable());
            $data['content_date'] = $model->content_date?->format('Y-m-d');
            $data['published_at'] = $model->getRawOriginal('published_at') ? Carbon::parse($model->getRawOriginal('published_at'), config('app.timezone'))->toIso8601String() : null;
            foreach (['image', 'attachment'] as $field) {
                if (! empty($data[$field])) {
                    $data[$field] = $this->exportMediaReference($data[$field], $paths);
                }
            }
            if (! empty($data['body'])) {
                $data['body'] = $this->textMedia($data['body'], $add);
            }
            if (! empty($data['button_url'])) {
                $data['button_url'] = $this->portableUrl($data['button_url']);
            }

            return ['source_id' => $model->id, 'data' => $data];
        })->all();
        $menus = LandingMenu::orderBy('id')->get()->map(fn (LandingMenu $menu): array => ['source_id' => $menu->id, 'parent_source_id' => $menu->parent_id, 'data' => array_merge(Arr::except(Arr::only($menu->attributesToArray(), $menu->getFillable()), ['parent_id']), ['url' => $this->portableUrl($menu->url)])])->all();
        $settings = [];
        foreach (Setting::whereIn('key', $this->allowedSettings())->orderBy('key')->get() as $setting) {
            $value = $setting->value;
            if ($value && $this->imageSetting($setting->key)) {
                $value = $this->exportMediaReference($value, $paths);
            }
            $settings[$setting->key] = ['value' => $value, 'type' => $setting->type];
        }
        if (count($contents) > 1000 || count($menus) > 100 || count($paths) > 1000) {
            throw new RuntimeException('Jumlah konten atau media melebihi batas paket beranda.');
        }
        $zip = new ZipArchive;
        if (file_exists($destination) || $zip->open($destination, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('File paket tujuan sudah ada atau tidak dapat dibuat.');
        }
        $open = true;
        try {
            $media = [];
            $total = 0;
            $root = realpath(Storage::disk('public')->path(''));
            foreach (array_keys($paths) as $path) {
                $resolved = realpath(Storage::disk('public')->path($path));
                if (! $root || ! $resolved || ! str_starts_with($resolved, $root.DIRECTORY_SEPARATOR) || ! is_file($resolved)) {
                    throw new RuntimeException('Media beranda tidak ditemukan: '.$path);
                }
                $bytes = file_get_contents($resolved, false, null, 0, 20971521);
                if ($bytes === false) {
                    throw new RuntimeException('Media tidak dapat dibaca: '.$path);
                }
                $size = strlen($bytes);
                $total += $size;
                if ($size > 20971520 || $total > self::MAX_BYTES || ! $zip->addFromString('media/'.$path, $bytes)) {
                    throw new RuntimeException('Media melebihi batas atau tidak dapat dibaca: '.$path);
                }
                $media[$path] = ['sha256' => hash('sha256', $bytes), 'bytes' => $size];
            }
            $manifest = ['format' => self::FORMAT, 'origin' => $origin, 'created_at' => now()->toIso8601String(), 'app_version' => app(SystemUpdateService::class)->currentVersion(), 'description' => mb_substr($description, 0, 1000), 'contents' => $contents, 'menus' => $menus, 'settings' => $settings, 'media' => $media];
            if (! openssl_sign($this->canonical($manifest), $signature, $key, OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Penandatanganan paket gagal.');
            }
            $manifest['signature'] = base64_encode($signature);
            if (! $zip->addFromString('content.json', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)) || ! $zip->close()) {
                throw new RuntimeException('Paket beranda gagal diselesaikan.');
            }
            $open = false;
            if (filesize($destination) > self::MAX_BYTES) {
                throw new RuntimeException('ZIP beranda melebihi 50 MB.');
            }

            return ['origin' => $origin, 'createdAt' => $manifest['created_at'], 'contents' => count($contents), 'menus' => count($menus), 'settings' => count($settings), 'media' => count($media), 'bytes' => filesize($destination), 'sha256' => hash_file('sha256', $destination)];
        } catch (Throwable $exception) {
            if ($open) {
                @$zip->close();
            }
            @unlink($destination);
            throw $exception;
        }
    }

    private function validate(string $path): array
    {
        if (! is_file($path) || filesize($path) > self::MAX_BYTES) {
            throw new RuntimeException('ZIP konten tidak tersedia atau melebihi 50 MB.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('ZIP konten tidak dapat dibaca.');
        }
        try {
            if ($zip->numFiles > 1001 || ($zip->statName('content.json')['size'] ?? PHP_INT_MAX) > 5242880) {
                throw new RuntimeException('Manifest atau jumlah file paket tidak valid.');
            }
            $manifest = json_decode((string) $zip->getFromName('content.json'), true, 512, JSON_THROW_ON_ERROR);
            $signature = base64_decode($manifest['signature'] ?? '', true);
            unset($manifest['signature']);
            $publicKey = config('version.update_public_key');
            if (! $publicKey && is_file(storage_path('app/update-public.pem'))) {
                $publicKey = file_get_contents(storage_path('app/update-public.pem'));
            }
            if (! $signature || ! $publicKey || openssl_verify($this->canonical($manifest), $signature, $publicKey, OPENSSL_ALGO_SHA256) !== 1) {
                throw new RuntimeException('Tanda tangan paket tidak cocok dengan public key tepercaya.');
            }
            if (($manifest['format'] ?? '') !== self::FORMAT || ! Str::isUuid($manifest['origin'] ?? '')) {
                throw new RuntimeException('Format paket konten beranda tidak valid.');
            }
            if (array_diff(array_keys($manifest), ['format', 'origin', 'created_at', 'app_version', 'description', 'contents', 'menus', 'settings', 'media'])) {
                throw new RuntimeException('Bagian di luar cakupan beranda ditolak.');
            }
            Validator::make($manifest, ['created_at' => 'required|date', 'description' => 'present|string|max:1000'])->validate();
            foreach (['contents' => 1000, 'menus' => 100, 'settings' => 200, 'media' => 1000] as $field => $limit) {
                if (! is_array($manifest[$field] ?? null) || count($manifest[$field]) > $limit) {
                    throw new RuntimeException('Data '.$field.' tidak valid atau melebihi batas.');
                }
            }
            $allowedFiles = ['content.json'];
            $total = 0;
            foreach ($manifest['media'] as $name => $info) {
                $this->mediaPath($name);
                $stat = $zip->statName('media/'.$name);
                if (! $stat || $stat['size'] > 20971520 || ($info['bytes'] ?? -1) !== $stat['size'] || ! preg_match('/^[a-f0-9]{64}$/', $info['sha256'] ?? '')) {
                    throw new RuntimeException('Media paket tidak valid: '.$name);
                }
                $total += $stat['size'];
                if ($total > self::MAX_BYTES || hash('sha256', (string) $zip->getFromName('media/'.$name)) !== $info['sha256']) {
                    throw new RuntimeException('Isi media rusak atau melebihi batas.');
                }
                if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'svg' && preg_match('/<script|<foreignObject|<!DOCTYPE|<!ENTITY|\bon\w+\s*=|javascript:/i', (string) $zip->getFromName('media/'.$name))) {
                    throw new RuntimeException('SVG berisi konten yang tidak diizinkan.');
                }
                $allowedFiles[] = 'media/'.$name;
            }
            $seen = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                $zip->getExternalAttributesIndex($i, $opsys, $attributes);
                if (! in_array($name, $allowedFiles, true) || isset($seen[strtolower($name)]) || (($attributes >> 16) & 0170000) === 0120000) {
                    throw new RuntimeException('File tambahan, symlink, atau nama ganda ditolak.');
                }
                $seen[strtolower($name)] = true;
            }
            if (count($seen) !== count($allowedFiles)) {
                throw new RuntimeException('File media paket tidak lengkap.');
            }
            foreach (['contents', 'menus'] as $kind) {
                $ids = [];
                foreach ($manifest[$kind] as $row) {
                    if (! is_int($row['source_id'] ?? null) || $row['source_id'] < 1 || isset($ids[$row['source_id']]) || ! is_array($row['data'] ?? null)) {
                        throw new RuntimeException('Identitas konten duplikat atau tidak valid.');
                    }
                    $ids[$row['source_id']] = true;
                }
            }
            $this->menuOrder($manifest['menus']);

            return $manifest;
        } finally {
            $zip->close();
        }
    }

    private function menuOrder(array $rows): array
    {
        $byId = array_column($rows, null, 'source_id');
        $visited = [];
        $ordered = [];
        $visit = function (int $id) use (&$visit, &$visited, &$ordered, $byId): void {
            if (($visited[$id] ?? 0) === 1 || ! isset($byId[$id])) {
                throw new RuntimeException('Hubungan induk menu tidak lengkap atau membentuk siklus.');
            }
            if (($visited[$id] ?? 0) === 2) {
                return;
            }
            $visited[$id] = 1;
            $parent = $byId[$id]['parent_source_id'] ?? null;
            if ($parent !== null) {
                if (! is_int($parent)) {
                    throw new RuntimeException('Identitas induk menu tidak valid.');
                }
                $visit($parent);
            }
            $visited[$id] = 2;
            $ordered[] = $byId[$id];
        };
        foreach (array_keys($byId) as $id) {
            $visit($id);
        }

        return $ordered;
    }

    private function mediaTarget(string $path, array $manifest): string
    {
        $path = $this->mediaPath($path);
        if (! isset($manifest['media'][$path])) {
            throw new RuntimeException('Referensi media tidak ditemukan dalam paket: '.$path);
        }

        return 'landing-sync/'.$manifest['media'][$path]['sha256'].'.'.strtolower(pathinfo($path, PATHINFO_EXTENSION));
    }

    private function safeUrl(?string $url): void
    {
        if ($url && preg_match('/[\x00-\x1f]/', html_entity_decode($url))) {
            throw new RuntimeException('Karakter kontrol pada URL ditolak.');
        }
        if ($url && preg_match('/^([a-z][a-z0-9+.-]*):/i', trim(html_entity_decode($url)), $match) && ! in_array(strtolower($match[1]), ['http', 'https', 'mailto', 'tel'], true)) {
            throw new RuntimeException('Skema URL tidak diizinkan.');
        }
    }

    private function digest(string $origin): string
    {
        return hash('sha256', $this->canonical([
            LandingContent::withTrashed()->orderBy('id')->get()->toArray(),
            LandingMenu::withTrashed()->orderBy('id')->get()->toArray(),
            Setting::whereIn('key', array_merge($this->allowedSettings(), ['landing_sync.map.'.$origin]))->orderBy('key')->get()->toArray(),
        ]));
    }

    private function plan(array $manifest): array
    {
        $map = Setting::get('landing_sync.map.'.$manifest['origin'], ['contents' => [], 'menus' => []]);
        $rows = [];
        $parentMap = $map['menus'] ?? [];
        foreach (['contents' => $manifest['contents'], 'menus' => $this->menuOrder($manifest['menus'])] as $kind => $items) {
            foreach ($items as $row) {
                $class = $kind === 'contents' ? LandingContent::class : LandingMenu::class;
                $data = $row['data'];
                $allowed = (new $class)->getFillable();
                if (array_diff(array_keys($data), $allowed) || array_key_exists('parent_id', $data)) {
                    throw new RuntimeException('Kolom di luar cakupan konten ditolak.');
                }
                if ($kind === 'contents') {
                    $rules = (new StoreLandingContentRequest)->rules();
                    $rules['image'] = $rules['attachment'] = ['nullable', 'string', 'max:500'];
                    Validator::make($data, $rules)->validate();
                    if (! empty($data['published_at'])) {
                        $data['published_at'] = Carbon::parse($data['published_at'])->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
                    }
                    foreach (['image', 'attachment'] as $field) {
                        if (! empty($data[$field])) {
                            if (filter_var($data[$field], FILTER_VALIDATE_URL)) {
                                $this->safeUrl($data[$field]);
                            } else {
                                $data[$field] = $this->mediaTarget($data[$field], $manifest);
                            }
                        }
                    }
                    if (! empty($data['body'])) {
                        $data['body'] = LandingHtml::render($this->textMedia($data['body'], fn (string $path): string => asset('storage/'.$this->mediaTarget($path, $manifest))));
                    }
                    $this->safeUrl($data['button_url'] ?? null);
                    $this->safeUrl($data['video_url'] ?? null);
                    $query = $class::withTrashed()->where('type', $data['type']);
                    $query->where(! empty($data['slug']) ? 'slug' : 'title', ! empty($data['slug']) ? $data['slug'] : ($data['title'] ?? null));
                } else {
                    Validator::make($data, ['name' => 'required|string|max:255', 'url' => 'required|string|max:255', 'icon' => 'nullable|string|max:255', 'sort_order' => 'required|integer|min:0', 'is_active' => 'required|boolean'])->validate();
                    $this->safeUrl($data['url']);
                    $parent = $row['parent_source_id'] ?? null;
                    $data['parent_id'] = $parent === null ? null : ($parentMap[$parent] ?? -1);
                    $query = $class::withTrashed()->where('name', $data['name'])->where('url', $data['url'])->where('parent_id', $data['parent_id']);
                }
                $model = isset($map[$kind][$row['source_id']]) ? $class::withTrashed()->find($map[$kind][$row['source_id']]) : null;
                if (! $model) {
                    $matches = $query->limit(2)->get();
                    if ($matches->count() > 1) {
                        throw new RuntimeException('Identitas konten tujuan ambigu. Rapikan data ganda sebelum impor.');
                    }
                    $model = $matches->first();
                }
                if ($model) {
                    $model->fill($data);
                }
                $action = ! $model ? 'create' : ($model->trashed() ? 'restore' : ($model->isDirty() ? 'update' : (! isset($map[$kind][$row['source_id']]) ? 'link' : 'skip')));
                if ($kind === 'menus') {
                    $parentMap[$row['source_id']] = $model?->id ?? -1;
                }
                $rows[] = ['kind' => $kind, 'source_id' => $row['source_id'], 'parent_source_id' => $row['parent_source_id'] ?? null, 'model' => $model, 'data' => $data, 'action' => $action, 'label' => $data['title'] ?? $data['name'] ?? $data['type'] ?? 'Konten'];
            }
        }
        foreach ($manifest['settings'] as $key => $data) {
            if (! in_array($key, $this->allowedSettings(), true)) {
                throw new RuntimeException('Pengaturan di luar cakupan beranda ditolak: '.$key);
            }
            Validator::make($data, ['value' => 'nullable|string|max:100000', 'type' => 'required|in:string,integer,boolean,json'])->validate();
            if (! empty($data['value']) && $this->imageSetting($key) && ! filter_var($data['value'], FILTER_VALIDATE_URL)) {
                $data['value'] = $this->mediaTarget($data['value'], $manifest);
            }
            $model = Setting::where('key', $key)->first();
            if ($model) {
                $model->fill($data);
            }
            $rows[] = ['kind' => 'settings', 'key' => $key, 'model' => $model, 'data' => $data, 'action' => ! $model ? 'create' : ($model->isDirty() ? 'update' : 'skip'), 'label' => $key];
        }

        return [$rows, $map];
    }

    public function preview(string $path): array
    {
        $manifest = $this->validate($path);
        [$rows] = $this->plan($manifest);

        return ['origin' => $manifest['origin'], 'created_at' => $manifest['created_at'], 'description' => $manifest['description'], 'target_digest' => $this->digest($manifest['origin']), 'counts' => array_count_values(array_column($rows, 'action')), 'rows' => array_map(fn (array $row): array => Arr::only($row, ['kind', 'label', 'action']), $rows), 'media_count' => count($manifest['media'])];
    }

    public function apply(string $path, string $expectedDigest): array
    {
        $lock = fopen(storage_path('framework/landing-content-import.lock'), 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            throw new RuntimeException('Pembaruan konten lain sedang berjalan.');
        }
        $createdFiles = [];
        try {
            $manifest = $this->validate($path);

            return DB::transaction(function () use ($path, $manifest, $expectedDigest, &$createdFiles): array {
                LandingContent::withTrashed()->lockForUpdate()->get();
                LandingMenu::withTrashed()->lockForUpdate()->get();
                Setting::whereIn('key', array_merge($this->allowedSettings(), ['landing_sync.map.'.$manifest['origin']]))->lockForUpdate()->get();
                if (! hash_equals($this->digest($manifest['origin']), $expectedDigest)) {
                    throw new RuntimeException('Konten tujuan berubah sejak preview. Unggah dan tinjau ulang paket.');
                }
                [$rows, $map] = $this->plan($manifest);
                $counts = array_count_values(array_column($rows, 'action'));
                $needsMedia = false;
                foreach (array_keys($manifest['media']) as $source) {
                    $needsMedia = $needsMedia || ! Storage::disk('public')->exists($this->mediaTarget($source, $manifest));
                }
                if (count($rows) === ($counts['skip'] ?? 0) && ! $needsMedia) {
                    return ['counts' => $counts, 'backup' => null];
                }
                $original = config('backup.path');
                config(['backup.path' => storage_path('app/landing-sync/backups/'.Str::uuid())]);
                try {
                    $backup = (new BackupService)->backupDatabase();
                    if (! is_file($backup['path']) || filesize($backup['path']) === 0) {
                        throw new RuntimeException('Backup database sebelum impor gagal.');
                    }
                    $archive = new ZipArchive;
                    if ($archive->open($backup['path']) !== true) {
                        throw new RuntimeException('Backup database tidak dapat diverifikasi.');
                    }
                    try {
                        $metadata = json_decode((string) $archive->getFromName('backup.json'), true, 512, JSON_THROW_ON_ERROR);
                        $sql = $archive->getFromName($metadata['sql_file'] ?? '');
                        if (! is_string($sql) || $sql === '' || ($metadata['database'] ?? '') !== DB::connection()->getDatabaseName() || ! hash_equals($metadata['sql_sha256'] ?? '', hash('sha256', $sql))) {
                            throw new RuntimeException('Backup database tidak lengkap atau checksum tidak cocok.');
                        }
                    } finally {
                        $archive->close();
                    }
                } finally {
                    config(['backup.path' => $original]);
                }
                $zip = new ZipArchive;
                if ($zip->open($path) !== true) {
                    throw new RuntimeException('Paket tidak dapat dibaca ulang.');
                }
                try {
                    foreach ($manifest['media'] as $source => $info) {
                        $target = $this->mediaTarget($source, $manifest);
                        if (Storage::disk('public')->exists($target)) {
                            if (hash_file('sha256', Storage::disk('public')->path($target)) !== $info['sha256']) {
                                throw new RuntimeException('Media tujuan rusak; periksa file sebelum melanjutkan.');
                            }

                            continue;
                        }
                        $createdFiles[] = $target;
                        if (! Storage::disk('public')->put($target, $zip->getFromName('media/'.$source)) || hash_file('sha256', Storage::disk('public')->path($target)) !== $info['sha256']) {
                            throw new RuntimeException('Media konten tidak dapat disimpan.');
                        }
                        MediaAsset::firstOrCreate(['disk' => 'public', 'path' => $target], ['name' => basename($source), 'category' => 'Beranda', 'folder' => 'landing-sync', 'mime_type' => Storage::disk('public')->mimeType($target), 'size' => $info['bytes'], 'uploaded_by' => auth()->id()]);
                    }
                } finally {
                    $zip->close();
                }
                foreach ($rows as $row) {
                    if ($row['action'] === 'skip') {
                        continue;
                    }
                    $data = $row['data'];
                    if ($row['kind'] === 'settings') {
                        Setting::updateOrCreate(['key' => $row['key']], $data);

                        continue;
                    }
                    if ($row['kind'] === 'menus' && $row['parent_source_id'] !== null) {
                        $data['parent_id'] = $map['menus'][$row['parent_source_id']];
                    }
                    $class = $row['kind'] === 'contents' ? LandingContent::class : LandingMenu::class;
                    $model = $row['model'] ?? new $class;
                    $model->fill($data);
                    if ($model->trashed()) {
                        $model->deleted_at = null;
                    }
                    $model->save();
                    $map[$row['kind']][$row['source_id']] = $model->id;
                }
                Setting::set('landing_sync.map.'.$manifest['origin'], $map, 'json');
                ActivityLogger::log('import_landing_content', 'landing-package', 0, null, ['origin' => $manifest['origin'], 'counts' => $counts, 'backup' => $backup['path']]);

                return ['counts' => $counts, 'backup' => $backup['path']];
            });
        } catch (Throwable $exception) {
            foreach ($createdFiles as $file) {
                Storage::disk('public')->delete($file);
            }
            throw $exception;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
