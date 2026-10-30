<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi request untuk update permission sebuah role.
 */
class UpdateMenuPermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate check dilakukan di controller
    }

    public function rules(): array
    {
        return [
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['required', 'string', 'max:120'],
        ];
    }
}
