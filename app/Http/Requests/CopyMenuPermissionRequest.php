<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Spatie\Permission\Models\Role;

/**
 * Validasi request untuk copy permission dari role lain.
 */
class CopyMenuPermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate check dilakukan di controller
    }

    public function rules(): array
    {
        $role = $this->route('role');

        return [
            'source_role_id' => [
                'required',
                'integer',
                'exists:roles,id',
                $role instanceof Role ? 'different:'.$role->id : '',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'source_role_id.different' => 'Role sumber tidak boleh sama dengan role tujuan.',
        ];
    }
}
