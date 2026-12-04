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
        // At most 10 generations per request, so one request stays short (N7).
        return [
            'count' => ['required', 'integer', 'min:1', 'max:10'],
        ];
    }
}
