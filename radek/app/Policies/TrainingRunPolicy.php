<?php

namespace App\Policies;

use App\Models\TrainingRun;
use App\Models\User;

/**
 * Who may do what with a training run (docs/architektura.md, "Práva").
 */
class TrainingRunPolicy
{
    /** Admins may do everything. Returning null lets the normal rules decide. */
    public function before(User $user): ?bool
    {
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
}
