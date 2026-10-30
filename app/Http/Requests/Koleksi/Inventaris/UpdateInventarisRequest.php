<?php

namespace App\Http\Requests\Koleksi\Inventaris;

use App\Models\Inventaris;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInventarisRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('inventaris'));
    }

    public function rules(): array
    {
        return [
            'nomor_inventaris' => ['required', 'string', 'max:50', Rule::unique('inventaris', 'nomor_inventaris')->ignore($this->route('inventaris'))],
            'nama_barang' => ['required', 'string', 'max:255'],
            'kategori_barang' => ['required', 'string', 'max:100'],
            'jumlah' => ['required', 'integer', 'min:1'],
            'kondisi' => ['required', 'in:baik,rusak_ringan,rusak_berat,tidak_layak'],
            'tahun_pengadaan' => ['nullable', 'integer', 'min:1900', 'max:' . date('Y')],
            'sumber_dana' => ['nullable', 'string', 'max:100'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }
}