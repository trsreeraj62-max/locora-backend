<?php

namespace App\Policies;

use App\Models\Place;
use App\Models\User;

class PlacePolicy
{
    public function view(?User $user, Place $place): bool
    {
        if ($place->verification_status === Place::STATUS_APPROVED) {
            return true;
        }

        if (! $user) {
            return false;
        }

        return $place->contributor_id === $user->id || $user->isModerator();
    }

    public function create(User $user): bool
    {
        return $user->status === 'active' && $user->isContributor();
    }

    public function update(User $user, Place $place): bool
    {
        return $place->contributor_id === $user->id || $user->isModerator();
    }

    public function delete(User $user, Place $place): bool
    {
        return $place->contributor_id === $user->id || $user->isAdmin();
    }
}
