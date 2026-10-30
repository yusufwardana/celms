<?php

namespace App\Http\Requests\Koleksi\Penulis;

use App\Models\Penulis;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePenulisRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('penulis'));
    }

    public function rules(): array
    {
        $penulis = $this->route('penulis');
        $id = $penulis instanceof \App\Models\Penulis ? $penulis->id : $penulis;

        return [
            'nama_penulis' => 'required|string|max:255|unique:penulis,nama_penulis,' . $id,
        ];
    }
}