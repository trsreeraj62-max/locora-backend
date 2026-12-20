<?php

namespace App\Http\Requests\Auth;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:180', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'phone' => ['nullable', 'string', 'max:25'],
            'district' => ['nullable', 'string', 'max:80'],
            'bio' => ['nullable', 'string', 'max:1000'],
            // Only visitor or contributor roles can be self-selected during public registration.
            'role' => ['nullable', 'string', Rule::in([Role::VISITOR, Role::CONTRIBUTOR])],
            'declaration_accepted' => ['required', 'accepted'],
            'declaration_version' => ['nullable', 'string', 'max:32'],
            'device_name' => ['nullable', 'string', 'max:80'],
        ];
    }
}
