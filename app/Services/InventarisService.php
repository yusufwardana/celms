<?php

namespace App\Services;

use App\Models\Inventaris;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class InventarisService
{
    public function getDataTable()
    {
        $query = Inventaris::latest();

        return DataTables::of($query)
            ->addIndexColumn()
            ->editColumn('jumlah', function ($row) {
                return number_format($row->jumlah, 0, ',', '.');
            })
            ->editColumn('tahun_pengadaan', function ($row) {
                return $row->tahun_pengadaan ?? '-';
            })
            ->addColumn('action', function ($row) {
                $btn = '<div class="btn-group btn-group-sm">';
                if (user_can('koleksi.inventaris.edit')) {
                    $btn .= '<button type="button" class="btn btn-warning btn-edit" data-id="'.$row->id.'" title="Edit"><i class="bi bi-pencil"></i></button>';
                }
                if (user_can('koleksi.inventaris.delete')) {
                    $btn .= '<button type="button" class="btn btn-danger btn-delete" data-id="'.$row->id.'" title="Hapus"><i class="bi bi-trash"></i></button>';
                }
                $btn .= '</div>';

                return $btn;
            })
            ->rawColumns(['action'])
            ->make(true);
    }

    public function create(array $data): Inventaris
    {
        return DB::transaction(fn () => Inventaris::create($data));
    }

    public function update(Inventaris $inventaris, array $data): Inventaris
    {
        return DB::transaction(function () use ($inventaris, $data) {
            $inventaris->update($data);

            return $inventaris->fresh();
        });
    }

    public function delete(Inventaris $inventaris): bool
    {
        return DB::transaction(fn () => (bool) $inventaris->delete());
    }
}
