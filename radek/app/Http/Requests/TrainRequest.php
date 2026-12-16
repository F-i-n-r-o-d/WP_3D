<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TrainRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('run'));
    }

    public function rules(): array
    {
        // The request only plans the generations; TrainRunJob trains them in the background (N7).
        // The track to train on is optional; the controller checks that the user may see it.
        return [
            'count' => ['required', 'integer', 'min:1', 'max:100'],
            'track' => ['nullable', 'integer'],
        ];
    }
}
