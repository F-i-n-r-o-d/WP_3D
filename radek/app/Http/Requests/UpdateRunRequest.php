<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Renaming a run (F26). Only the owner may do it; the controller checks the policy. */
class UpdateRunRequest extends FormRequest
{
    /** Spaces around the name are not part of it, so "  Jarní test  " means "Jarní test". */
    protected function prepareForValidation(): void
    {
        $this->merge(['name' => trim((string) $this->input('name'))]);
    }

    public function rules(): array
    {
        // The budget can be raised, and lowered down to what the run has already trained
        // or is training right now.
        $run = $this->route('run');
        $trained = max($run->lastGenerationNumber(), $run->target_generation);

        return [
            'name' => ['nullable', 'string', 'max:60'],
            'epochs' => ['integer', 'min:'.max(10, $trained), 'max:1000'],
        ];
    }
}
