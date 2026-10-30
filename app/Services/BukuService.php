<?php

namespace App\Services;

use App\Models\Buku;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class BukuService
{
    /**
     * Build query for DataTables server-side processing.
     */
    public function datatableQuery(Request $request): Builder
    {
        $query = Buku::with(['kategori', 'rakLokasi', 'eksemplar']);

        if ($request->filled('search') && $request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where(function (Builder $q) use ($search) {
                $q->where('judul', 'like', "%{$search}%")
                    ->orWhere('isbn', 'like', "%{$search}%")
                    ->orWhereHas('kategori', fn (Builder $q2) => $q2->where('nama_kategori', 'like', "%{$search}%"))
                    ->orWhere('penerbit', 'like', "%{$search}%")
                    ->orWhere('pengarang', 'like', "%{$search}%");
            });
        }

        // Filter by kategori (many-to-many via buku_kategori pivot)
        if ($request->filled('kategori_id')) {
            $query->whereHas('kategori', fn (Builder $q) => $q->where('kategori.id', $request->input('kategori_id')));
        }

        // Filter by rak_lokasi
        if ($request->filled('rak_lokasi_id')) {
            $query->where('rak_lokasi_id', $request->input('rak_lokasi_id'));
        }

        return $query;
    }

    /**
     * Get all buku with relations for select2/autocomplete.
     */
    public function getAllForSelect(): Collection
    {
        return Buku::select('id', 'judul', 'isbn')
            ->orderBy('judul')
            ->get();
    }

    /**
     * Get a single buku by ID with all relations.
     */
    public function findById(int $id): Buku
    {
        return Buku::with(['kategori', 'rakLokasi', 'eksemplar'])
            ->findOrFail($id);
    }

    /**
     * Store a new buku.
     */
    public function store(array $data): Buku
    {
        $kategoriIds = $data['kategori_ids'] ?? [];
        unset($data['kategori_ids']);

        $data = $this->handleFileUploads($data);

        $buku = Buku::create($data);

        if ($kategoriIds) {
            $buku->kategori()->sync($kategoriIds);
        }

        return $buku;
    }

    /**
     * Update an existing buku.
     */
    public function update(Buku $buku, array $data): Buku
    {
        $kategoriIds = $data['kategori_ids'] ?? [];
        unset($data['kategori_ids']);

        $data = $this->handleFileUploads($data, $buku);

        $buku->update($data);
        $buku->kategori()->sync($kategoriIds);

        return $buku->fresh();
    }

    /**
     * Handle cover_image and file_digital uploads.
     */
    private function handleFileUploads(array $data, ?Buku $existing = null): array
    {
        if (isset($data['cover_image']) && $data['cover_image'] instanceof UploadedFile) {
            if ($existing && $existing->cover_image) {
                Storage::disk('public')->delete($existing->cover_image);
            }
            $data['cover_image'] = $data['cover_image']->store('covers', 'public');
        } else {
            unset($data['cover_image']);
        }

        if (isset($data['file_digital']) && $data['file_digital'] instanceof UploadedFile) {
            if ($existing && $existing->file_digital) {
                Storage::disk('public')->delete($existing->file_digital);
            }
            $data['file_digital'] = $data['file_digital']->store('ebooks', 'public');
        } else {
            unset($data['file_digital']);
        }

        // Checkbox: absent = false
        $data['is_digital'] = (bool) ($data['is_digital'] ?? false);

        return $data;
    }

    /**
     * Delete a buku.
     */
    public function delete(Buku $buku): void
    {
        $count = $buku->eksemplar()->count();

        if ($count > 0) {
            throw new RuntimeException(
                "Buku tidak dapat dihapus karena masih memiliki {$count} eksemplar."
            );
        }

        $buku->delete();
    }

    /**
     * Get buku statistics for dashboard.
     */
    public function getStats(): array
    {
        return [
            'total' => Buku::count(),
            'total_eksemplar' => Buku::withCount('eksemplar')->get()->sum('eksemplar_count'),
        ];
    }
}
