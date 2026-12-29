<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateWorkoutPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Zadejte název tréninkového plánu.',
            'name.max' => 'Název plánu může mít maximálně 100 znaků.',
            'notes.max' => 'Poznámka může mít maximálně 1000 znaků.',
        ];
    }
}
