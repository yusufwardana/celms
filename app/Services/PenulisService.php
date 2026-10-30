<?php

namespace App\Services;

use App\Models\Penulis;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class PenulisService
{
    public function getDatatable()
    {
        $query = Penulis::query();

        return DataTables::eloquent($query)
            ->addIndexColumn()
            ->addColumn('action', function (Penulis $penulis): string {
                $buttons = user_can('koleksi.penulis.edit')
                    ? '<button type="button" class="btn btn-sm btn-warning btn-edit" data-id="'.$penulis->id.'"><i class="fa-solid fa-pen"></i></button> '
                    : '';
                $buttons .= user_can('koleksi.penulis.delete')
                    ? '<button type="button" class="btn btn-sm btn-danger btn-delete" data-id="'.$penulis->id.'"><i class="fa-solid fa-trash"></i></button>'
                    : '';

                return $buttons ?: '<span class="text-muted">—</span>';
            })
            ->rawColumns(['action'])
            ->toJson();
    }

    public function store(array $data): Penulis
    {
        return DB::transaction(function () use ($data) {
            return Penulis::create($data);
        });
    }

    public function update(Penulis $penulis, array $data): bool
    {
        return DB::transaction(function () use ($penulis, $data) {
            return $penulis->update($data);
        });
    }

    public function destroy(Penulis $penulis): bool
    {
        return DB::transaction(function () use ($penulis) {
            return $penulis->delete();
        });
    }
}
