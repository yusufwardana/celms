<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class WaiveDendaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('approve', $this->route('denda'));
    }

    public function rules(): array
    {
        return [
            'alasan_waive' => ['required', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'alasan_waive.required' => 'Alasan waive denda wajib diisi.',
        ];
    }
}
