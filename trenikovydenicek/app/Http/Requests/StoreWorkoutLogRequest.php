<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreWorkoutLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'exercise_name' => ['required', 'string', 'max:100'],
            'sets' => ['required', 'integer', 'min:1', 'max:100'],
            'reps' => ['required', 'integer', 'min:1', 'max:1000'],
            'weight' => ['required', 'numeric', 'min:0', 'max:2000'],
            'performed_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'exercise_name.required' => 'Vyplňte název cviku.',
            'sets.required' => 'Zadejte počet sérií.',
            'sets.min' => 'Počet sérií musí být alespoň 1.',
            'reps.required' => 'Zadejte počet opakování.',
            'reps.min' => 'Počet opakování musí být alespoň 1.',
            'weight.required' => 'Zadejte váhu v kg.',
            'weight.numeric' => 'Váha musí být číslo.',
            'performed_at.required' => 'Vyberte datum tréninku.',
            'performed_at.date' => 'Zadejte platné datum.',
        ];
    }
}
