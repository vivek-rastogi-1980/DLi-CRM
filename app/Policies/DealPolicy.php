<?php

namespace App\Policies;

use App\Models\Deal;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class DealPolicy
{
    /** Reps see their own deals, and the earlier deals of a client that was handed to them. */
    public function view(User $user, Deal $deal): Response
    {
        return $user->isAdmin() || $deal->owner_id === $user->id || $deal->client?->owner_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /** After a client is handed over, its closed deals can only be read by both reps. */
    public function update(User $user, Deal $deal): Response
    {
        if ($user->isAdmin() || ($deal->owner_id === $user->id && $deal->client?->owner_id === $user->id)) {
            return Response::allow();
        }

        return $this->view($user, $deal)->allowed()
            ? Response::deny('You can view this deal, but only the admin can change it.')
            : Response::denyAsNotFound();
    }

    public function delete(User $user): bool
    {
        return $user->isAdmin();
    }

    public function restore(User $user): bool
    {
        return $user->isAdmin();
    }

    public function export(User $user): bool
    {
        return $user->isAdmin();
    }
}
