<?php

namespace App\Http\Requests\Koleksi\Eksemplar;

use App\Models\Buku;
use App\Models\Eksemplar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEksemplarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('eksemplar'));
    }

    public function rules(): array
    {
        $bukuId = $this->route('buku') instanceof Buku
            ? $this->route('buku')->id
            : $this->route('buku');

        $eksemplar = $this->route('eksemplar');

        return [
            'nomor_barcode' => [
                'required',
                'string',
                'max:100',
                Rule::unique(Eksemplar::class, 'nomor_barcode')->ignore($eksemplar),
            ],
            'tanggal_pengadaan' => ['nullable', 'date'],
            'asal_pengadaan' => ['nullable', 'string', 'max:255'],
            'harga' => ['nullable', 'numeric', 'min:0'],
            'kondisi' => ['required', 'in:baik,rusak_ringan,rusak_berat,hilang'],
            'status_sirkulasi' => ['required', 'in:tersedia,dipesan,dipinjam,weeding,rusak_ringan,rusak_berat,hilang'],
        ];
    }

    public function messages(): array
    {
        return [
            'nomor_barcode.required' => 'Nomor barcode wajib diisi.',
            'nomor_barcode.unique' => 'Nomor barcode sudah terdaftar.',
            'tanggal_pengadaan.date' => 'Tanggal pengadaan tidak valid.',
            'harga.numeric' => 'Harga harus berupa angka.',
            'kondisi.required' => 'Kondisi wajib diisi.',
            'kondisi.in' => 'Kondisi tidak valid.',
            'status_sirkulasi.required' => 'Status sirkulasi wajib diisi.',
            'status_sirkulasi.in' => 'Status sirkulasi tidak valid.',
        ];
    }
}
