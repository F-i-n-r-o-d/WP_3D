<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    public function create(User $user): bool
    {
        return ! $user->is_blocked;
    }

    public function update(User $user, Event $event): bool
    {
        return $user->isAdmin() || $user->id === $event->user_id;
    }

    public function delete(User $user, Event $event): bool
    {
        return $this->update($user, $event);
    }

    /** Seznam účastníků vidí autor a admin. */
    public function viewParticipants(User $user, Event $event): bool
    {
        return $this->update($user, $event);
    }
}
