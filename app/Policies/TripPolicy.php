<?php

namespace App\Policies;

use App\Models\Trip;
use App\Models\User;

class TripPolicy
{
    public function view(?User $user, Trip $trip): bool
    {
        if ($trip->is_public) {
            return true;
        }

        return $user && ($trip->user_id === $user->id || $user->isAdmin());
    }

    public function update(User $user, Trip $trip): bool
    {
        return $trip->user_id === $user->id;
    }

    public function delete(User $user, Trip $trip): bool
    {
        return $trip->user_id === $user->id || $user->isAdmin();
    }
}
