<?php

namespace App\Http\Requests\Koleksi\Buku;

use App\Models\Buku;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBukuRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Buku::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'judul' => ['required', 'string', 'max:255'],
            'pengarang' => ['required', 'string', 'max:255'],
            'penerbit' => ['required', 'string', 'max:255'],
            'isbn' => ['nullable', 'string', 'max:20', Rule::unique(Buku::class)],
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
            'rak_lokasi_id.exists' => 'Rak lokasi tidak valid.',
            'kategori_ids.*.exists' => 'Kategori tidak valid.',
            'cover_image.image' => 'File harus berupa gambar.',
            'cover_image.max' => 'Ukuran gambar maksimal 2MB.',
            'file_digital.mimes' => 'File digital harus berformat PDF.',
            'file_digital.max' => 'Ukuran file digital maksimal 15MB.',
        ];
    }
}
