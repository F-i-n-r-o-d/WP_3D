<?php

namespace App\Http\Requests;

use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRunRequest extends FormRequest
{
    public function rules(): array
    {
        $user = $this->user();

        // The track must exist and be usable by this user (TrackPolicy::view): public or own,
        // any track for an admin. A missing track and someone else's private track give the
        // same error, so nobody can probe which private tracks exist.
        $usableTrack = Rule::exists('tracks', 'id');
        if (! $user->is_admin) {
            $usableTrack->where(fn (Builder $query) => $query->where('is_public', true)->orWhere('user_id', $user->id));
        }

        // Ranges from F12.
        return [
            'track_id' => ['required', 'integer', $usableTrack],
            'population_size' => ['required', 'integer', 'min:10', 'max:50'],
            'hidden_size' => ['required', 'integer', 'min:4', 'max:10'],
            'mutation_rate' => ['required', 'numeric', 'min:0.01', 'max:0.5'],
            'mutation_strength' => ['required', 'numeric', 'min:0.05', 'max:2'],
            'seed' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
        ];
    }
}
