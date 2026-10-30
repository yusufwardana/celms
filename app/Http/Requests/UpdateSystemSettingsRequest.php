<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSystemSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route sudah digate `permission:sistem.setting.edit`; request hanya mengecek login.
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'group' => ['required', 'string', 'max:80'],
            'settings' => ['nullable', 'array'],
            'settings.*' => ['nullable', 'max:65535'],
            'settings.website' => ['nullable', 'url'],
            'settings.google_maps' => ['nullable', 'url'],
            'settings.facebook' => ['nullable', 'url'],
            'settings.instagram' => ['nullable', 'url'],
            'settings.youtube' => ['nullable', 'url'],
            'settings.whatsapp' => ['nullable', 'max:255'],
            'uploads' => ['nullable', 'array'],
            'uploads.*' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,ico,pdf'],
        ];
    }
}
