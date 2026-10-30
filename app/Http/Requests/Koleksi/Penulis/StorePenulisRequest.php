<?php

namespace App\Http\Requests\Koleksi\Penulis;

use App\Models\Penulis;
use Illuminate\Foundation\Http\FormRequest;

class StorePenulisRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Penulis::class);
    }

    public function rules(): array
    {
        return [
            'nama_penulis' => 'required|string|max:255|unique:penulis,nama_penulis',
        ];
    }
}