<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    public function view(?User $user, Event $event): bool
    {
        if ($event->verification_status === Event::STATUS_APPROVED) {
            return true;
        }

        if (! $user) {
            return false;
        }

        return $event->contributor_id === $user->id || $user->isModerator();
    }

    public function create(User $user): bool
    {
        return $user->status === 'active' && $user->isContributor();
    }

    public function update(User $user, Event $event): bool
    {
        return $event->contributor_id === $user->id || $user->isModerator();
    }

    public function delete(User $user, Event $event): bool
    {
        return $event->contributor_id === $user->id || $user->isAdmin();
    }
}
