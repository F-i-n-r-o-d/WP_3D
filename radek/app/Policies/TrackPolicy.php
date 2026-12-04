<?php

namespace App\Policies;

use App\Models\Track;
use App\Models\User;

/**
 * Who may see a track (docs/architektura.md, "Práva"). Editing comes with the editor.
 */
class TrackPolicy
{
    public function before(User $user): ?bool
    {
        return $user->is_admin ? true : null;
    }

    /** Public tracks (presets are public too) and your own. You can also start a run on them. */
    public function view(User $user, Track $track): bool
    {
        return $track->is_public || $track->user_id === $user->id;
    }
}
