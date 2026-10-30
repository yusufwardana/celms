<?php

namespace App\Http\Requests\Koleksi\Penerbit;

use App\Models\Penerbit;
use Illuminate\Foundation\Http\FormRequest;

class StorePenerbitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Penerbit::class);
    }

    public function rules(): array
    {
        return [
            'nama' => 'required|string|max:255|unique:penerbit,nama',
        ];
    }
}