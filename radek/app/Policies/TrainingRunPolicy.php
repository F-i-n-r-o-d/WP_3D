<?php

namespace App\Policies;

use App\Models\TrainingRun;
use App\Models\User;

/**
 * Who may do what with a training run (docs/architektura.md, "Práva").
 */
class TrainingRunPolicy
{
    /**
     * A campaign's run is driven only from the campaign page: it follows a plan that was
     * fixed before training, so nobody may update it here, admins included.
     * Otherwise admins may do everything; null lets the normal rules decide.
     */
    public function before(User $user, string $ability, mixed $run = null): ?bool
    {
        if ($ability === 'update' && $run instanceof TrainingRun && $run->campaign()->exists()) {
            return false;
        }

        return $user->is_admin ? true : null;
    }

    public function view(User $user, TrainingRun $run): bool
    {
        return $run->user_id === $user->id;
    }

    public function update(User $user, TrainingRun $run): bool
    {
        return $run->user_id === $user->id;
    }

    public function delete(User $user, TrainingRun $run): bool
    {
        return $run->user_id === $user->id;
    }
}
