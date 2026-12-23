<?php

namespace App\Policies;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ActivityPolicy
{
    /** Reps can correct what they logged, on clients they still own. */
    public function update(User $user, Activity $activity): Response
    {
        if ($user->isAdmin()) {
            return Response::allow();
        }

        if ($activity->client?->owner_id !== $user->id) {
            return Response::denyAsNotFound();
        }

        return $activity->user_id === $user->id
            ? Response::allow()
            : Response::deny('Only the person who logged this activity can change it.');
    }

    public function delete(User $user): bool
    {
        return $user->isAdmin();
    }
}
