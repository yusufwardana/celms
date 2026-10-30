<?php

namespace App\Http\Requests\Koleksi\Penerbit;

use App\Models\Penerbit;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePenerbitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('penerbit'));
    }

    public function rules(): array
    {
        $penerbit = $this->route('penerbit');
        $id = $penerbit instanceof \App\Models\Penerbit ? $penerbit->id : $penerbit;

        return [
            'nama' => 'required|string|max:255|unique:penerbit,nama,' . $id,
        ];
    }
}