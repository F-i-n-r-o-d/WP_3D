<?php

namespace App\Policies;

use App\Models\Track;
use App\Models\User;

/**
 * Who may do what with a track (docs/architektura.md, "Práva"; N10).
 */
class TrackPolicy
{
    /**
     * Circuits are shared fixtures: campaigns train on them and the exam is one of them.
     * Deleting one would cascade away other players' runs, so nobody may, admins included.
     */
    public function before(User $user, string $ability, mixed $track = null): ?bool
    {
        if ($ability === 'delete' && $track instanceof Track && $track->isCircuit()) {
            return false;
        }

        return $user->is_admin ? true : null;
    }

    /** Public tracks (presets are public too) and your own. You can also start a run on them. */
    public function view(?User $user, Track $track): bool
    {
        return $track->is_public || ($user !== null && $track->user_id === $user->id);
    }

    /** Only the owner. Presets have no owner, so only an admin (before()) can edit them (F11). */
    public function update(User $user, Track $track): bool
    {
        return $track->user_id === $user->id;
    }

    public function delete(User $user, Track $track): bool
    {
        return $track->user_id === $user->id;
    }
}
