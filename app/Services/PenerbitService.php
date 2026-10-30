<?php

namespace App\Services;

use App\Models\Penerbit;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class PenerbitService
{
    public function getDatatable()
    {
        $query = Penerbit::query();

        return DataTables::of($query)
            ->addIndexColumn()
            ->addColumn('action', function (Penerbit $penerbit): string {
                $buttons = user_can('koleksi.penerbit.edit')
                    ? '<button type="button" class="btn btn-sm btn-warning edit-btn" data-id="'.$penerbit->id.'"><i class="fa-solid fa-pen"></i></button> '
                    : '';
                $buttons .= user_can('koleksi.penerbit.delete')
                    ? '<button type="button" class="btn btn-sm btn-danger delete-btn" data-id="'.$penerbit->id.'"><i class="fa-solid fa-trash"></i></button>'
                    : '';

                return $buttons ?: '<span class="text-muted">—</span>';
            })
            ->rawColumns(['action'])
            ->make(true);
    }

    public function store(array $data): Penerbit
    {
        return DB::transaction(function () use ($data) {
            return Penerbit::create($data);
        });
    }

    public function update(Penerbit $penerbit, array $data): bool
    {
        return DB::transaction(function () use ($penerbit, $data) {
            return $penerbit->update($data);
        });
    }

    public function destroy(Penerbit $penerbit): bool
    {
        return DB::transaction(function () use ($penerbit) {
            return $penerbit->delete();
        });
    }
}
