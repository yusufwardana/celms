<?php

namespace App\Services;

use App\Models\Anggota;
use App\Models\Buku;
use App\Models\DetailPeminjaman;
use App\Models\Eksemplar;
use App\Models\Kategori;
use App\Models\LandingContent;
use App\Models\LandingMenu;
use App\Models\Peminjaman;
use App\Models\ProgramLiterasi;
use App\Models\Setting;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LandingPageDataService
{
    private const CONTENT_LIMITS = [
        'announcement' => 3,
        'banner' => 5,
        'slider' => 5,
        'service' => 6,
        'literacy_program' => 5,
        'news' => 3,
        'faq' => 10,
        'calendar_event' => 3,
        'download' => 2,
        'gallery' => 12,
        'achievement' => 8,
        'testimonial' => 6,
        'book_highlight' => 8,
        'stat' => 12,
        'book_category' => 8,
    ];

    public function getForRequest(Request $request): array
    {
        $tracker = app(VisitorTracker::class);
        $tracker->track($request);

        return [
            'latestBooks' => $this->latestBooks(),
            'popularBooks' => $this->popularBooks(),
            'settings' => $this->settings(),
            'menus' => $this->menus(),
            'contents' => $this->contents(),
            'statistics' => $this->statistics(),
            'categories' => $this->categories(),
            'categorizedTitleCount' => Buku::query()->whereHas('kategori')->count(),
            'literacyPrograms' => $this->literacyPrograms(),
            'visitorStats' => [
                'today' => $tracker->todayCount(),
                'total' => $tracker->totalCount(),
            ],
        ];
    }

    private function latestBooks()
    {
        return Buku::query()
            ->with('kategori')
            ->withCount([
                'eksemplar as available_eksemplar_count' => fn ($query) => $query->where('status_sirkulasi', 'tersedia'),
            ])
            ->latest('created_at')
            ->limit(8)
            ->get();
    }

    private function popularBooks()
    {
        $legitimateStatuses = [
            Peminjaman::STATUS_BORROWED,
            Peminjaman::STATUS_RETURNED,
            Peminjaman::STATUS_OVERDUE,
            Peminjaman::STATUS_LEGACY_DIPINJAM,
            Peminjaman::STATUS_LEGACY_DIKEMBALIKAN,
            Peminjaman::STATUS_LEGACY_TERLAMBAT,
        ];

        $ranked = DetailPeminjaman::query()
            ->join('peminjaman', 'peminjaman.id', '=', 'detail_peminjaman.peminjaman_id')
            ->leftJoin('eksemplar', 'eksemplar.id', '=', 'detail_peminjaman.eksemplar_id')
            ->whereIn('peminjaman.status', $legitimateStatuses)
            ->whereNull('peminjaman.deleted_at')
            ->whereNull('detail_peminjaman.deleted_at')
            ->selectRaw('COALESCE(detail_peminjaman.buku_id, eksemplar.buku_id) as resolved_buku_id')
            ->selectRaw('COUNT(detail_peminjaman.id) as circulation_count')
            ->whereRaw('COALESCE(detail_peminjaman.buku_id, eksemplar.buku_id) IS NOT NULL')
            ->groupBy(DB::raw('COALESCE(detail_peminjaman.buku_id, eksemplar.buku_id)'))
            ->orderByDesc('circulation_count')
            ->orderBy('resolved_buku_id')
            ->limit(8)
            ->get();

        if ($ranked->isEmpty()) {
            return collect();
        }

        $books = Buku::query()
            ->with('kategori')
            ->withCount([
                'eksemplar as available_eksemplar_count' => fn ($query) => $query->where('status_sirkulasi', 'tersedia'),
            ])
            ->whereIn('id', $ranked->pluck('resolved_buku_id'))
            ->get()
            ->keyBy('id');

        return $ranked
            ->map(fn ($row) => $books->get((int) $row->resolved_buku_id))
            ->filter()
            ->values();
    }

    private function settings(): array
    {
        try {
            return Setting::query()->pluck('value', 'key')->toArray();
        } catch (QueryException $exception) {
            Log::warning('Landing settings query gagal: '.$exception->getMessage());

            return [];
        }
    }

    private function menus()
    {
        try {
            return LandingMenu::query()
                ->where('is_active', true)
                ->whereNull('parent_id')
                ->with('children')
                ->orderBy('sort_order')
                ->limit(8)
                ->get();
        } catch (QueryException $exception) {
            Log::warning('Landing menus query gagal: '.$exception->getMessage());

            return collect();
        }
    }

    private function contents()
    {
        $contents = collect();

        foreach (self::CONTENT_LIMITS as $type => $limit) {
            try {
                $contents[$type] = LandingContent::query()
                    ->active()
                    ->where('type', $type)
                    ->orderBy('sort_order')
                    ->orderByDesc('published_at')
                    ->limit($limit)
                    ->get();
            } catch (QueryException $exception) {
                Log::warning("Landing content query gagal untuk {$type}: ".$exception->getMessage());
                $contents[$type] = collect();
            }
        }

        return $contents;
    }

    private function statistics(): array
    {
        $legitimateStatuses = [
            Peminjaman::STATUS_BORROWED,
            Peminjaman::STATUS_RETURNED,
            Peminjaman::STATUS_OVERDUE,
            Peminjaman::STATUS_LEGACY_DIPINJAM,
            Peminjaman::STATUS_LEGACY_DIKEMBALIKAN,
            Peminjaman::STATUS_LEGACY_TERLAMBAT,
        ];

        return [
            'total_titles' => Buku::query()->count(),
            'total_copies' => Eksemplar::query()->count(),
            'available_copies' => Eksemplar::query()->where('status_sirkulasi', 'tersedia')->count(),
            'active_members' => Anggota::query()->where('status', 'aktif')->count(),
            'current_loans' => DetailPeminjaman::query()
                ->where('status', 'dipinjam')
                ->whereHas('peminjaman', fn ($query) => $query->whereIn('status', [Peminjaman::STATUS_BORROWED, Peminjaman::STATUS_LEGACY_DIPINJAM]))
                ->count(),
            'loans_this_year' => Peminjaman::query()
                ->whereIn('status', $legitimateStatuses)
                ->whereYear('tanggal_pinjam', Carbon::now()->year)
                ->count(),
        ];
    }

    private function categories()
    {
        return Kategori::query()
            ->withCount(['buku' => fn ($query) => $query->select(DB::raw('COUNT(DISTINCT buku.id)'))])
            ->having('buku_count', '>', 0)
            ->orderByDesc('buku_count')
            ->orderBy('nama_kategori')
            ->limit(8)
            ->get();
    }

    private function literacyPrograms()
    {
        return ProgramLiterasi::query()
            ->aktif()
            ->withCount(['peserta as active_participant_count' => fn ($query) => $query->whereIn('status', ['aktif', 'lulus'])])
            ->orderBy('periode_mulai')
            ->limit(3)
            ->get();
    }
}
