<?php

namespace App\Http\Requests;

use App\Models\Track;
use Illuminate\Foundation\Http\FormRequest;

class StoreRunRequest extends FormRequest
{
    public function authorize(): bool
    {
        // A missing track is a validation error, not a permission one.
        $track = Track::find($this->input('track_id'));

        return $track === null || $this->user()->can('view', $track);
    }

    public function rules(): array
    {
        // Ranges from F12.
        return [
            'track_id' => ['required', 'integer', 'exists:tracks,id'],
            'population_size' => ['required', 'integer', 'min:10', 'max:50'],
            'hidden_size' => ['required', 'integer', 'min:4', 'max:10'],
            'mutation_rate' => ['required', 'numeric', 'min:0.01', 'max:0.5'],
            'mutation_strength' => ['required', 'numeric', 'min:0.05', 'max:2'],
            'seed' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
        ];
    }
}
