<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePermohonanStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        $action = $this->route()->getActionMethod();

        return match ($action) {
            'reject' => [
                'rejected_reason' => 'required|string|max:255',
            ],
            'handover' => [
                'details' => 'required|array',
                'details.*.eksemplar_id' => 'required|exists:eksemplar,id',
                'details.*.barcode' => 'nullable|string',
            ],
            'return' => [
                'detail' => 'required|array',
                'detail.*.kembalikan' => 'nullable|in:1',
                'detail.*.kondisi_kembali' => 'required_with:detail.*.kembalikan|in:baik,rusak,hilang',
            ],
            default => [],
        };
    }

    public function messages(): array
    {
        return [
            'rejected_reason.required' => 'Alasan penolakan wajib diisi.',
            'details.required' => 'Data buku wajib diisi.',
            'details.*.eksemplar_id.required' => 'Eksemplar wajib dipilih untuk setiap buku.',
            'details.*.eksemplar_id.exists' => 'Eksemplar tidak valid.',
            'detail.required' => 'Data pengembalian wajib diisi.',
            'detail.*.kondisi_kembali.required_with' => 'Kondisi buku wajib dipilih.',
        ];
    }
}
