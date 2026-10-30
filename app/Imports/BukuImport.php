<?php

namespace App\Imports;

use App\Models\Buku;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class BukuImport implements ToModel, WithHeadingRow
{
    public function model(array $row): ?Buku
    {
        if (empty($row['judul'])) {
            return null;
        }

        return new Buku([
            'judul' => $row['judul'],
            'pengarang' => $row['pengarang'] ?? '-',
            'penerbit' => $row['penerbit'] ?? '-',
            'isbn' => $row['isbn'] ?? null,
            'tahun_terbit' => $row['tahun_terbit'] ?? date('Y'),
            'bahasa' => $row['bahasa'] ?? 'Indonesia',
            'deskripsi' => $row['deskripsi'] ?? null,
        ]);
    }
}