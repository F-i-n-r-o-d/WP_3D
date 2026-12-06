<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            // "confirmed" checks the second field, password_confirmation (F1).
            // bcrypt reads only the first 72 bytes, so a longer password is refused.
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ];
    }

    protected function prepareForValidation(): void
    {
        // Tomas@x.cz and tomas@x.cz are the same address.
        $this->merge(['email' => strtolower((string) $this->input('email'))]);
    }
}
