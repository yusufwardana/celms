<?php

namespace App\Http\Requests\Koleksi\Buku;

use App\Models\Buku;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBukuRequest extends FormRequest
{
    public function authorize(): bool
    {
        $buku = $this->route('buku');

        return $buku instanceof Buku && ($this->user()?->can('update', $buku) ?? false);
    }

    public function rules(): array
    {
        return [
            'judul' => ['required', 'string', 'max:255'],
            'pengarang' => ['required', 'string', 'max:255'],
            'penerbit' => ['required', 'string', 'max:255'],
            'isbn' => ['nullable', 'string', 'max:20', Rule::unique('buku')->ignore($this->route('buku'))],
            'tahun_terbit' => ['required', 'digits:4'],
            'bahasa' => ['required', 'string', 'max:50'],
            'deskripsi' => ['nullable', 'string'],
            'rak_lokasi_id' => ['nullable', 'exists:rak_lokasi,id'],
            'kategori_ids' => ['nullable', 'array'],
            'kategori_ids.*' => ['exists:kategori,id'],
            'cover_image' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:2048'],
            'is_digital' => ['nullable', 'boolean'],
            'file_digital' => ['nullable', 'file', 'mimes:pdf', 'max:15360'],
        ];
    }

    public function messages(): array
    {
        return [
            'judul.required' => 'Judul buku wajib diisi.',
            'pengarang.required' => 'Pengarang wajib diisi.',
            'penerbit.required' => 'Penerbit wajib diisi.',
            'isbn.unique' => 'ISBN sudah terdaftar.',
            'tahun_terbit.required' => 'Tahun terbit wajib diisi.',
            'tahun_terbit.digits' => 'Tahun terbit harus 4 digit.',
            'bahasa.required' => 'Bahasa wajib diisi.',
        ];
    }
}
