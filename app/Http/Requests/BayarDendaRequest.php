<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BayarDendaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('approve', $this->route('denda'));
    }

    public function rules(): array
    {
        return [
            'catatan' => ['nullable', 'string', 'max:500'],
        ];
    }
}
