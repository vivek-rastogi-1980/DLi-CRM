<?php

namespace App\Policies;

use App\Models\Client;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** A record that a rep may not see is reported as "not found", so its existence is not revealed. */
class ClientPolicy
{
    public function view(User $user, Client $client): Response
    {
        return $user->isAdmin() || $client->owner_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, Client $client): Response
    {
        return $this->view($user, $client);
    }

    public function delete(User $user): bool
    {
        return $user->isAdmin();
    }

    public function restore(User $user): bool
    {
        return $user->isAdmin();
    }

    public function reassign(User $user): bool
    {
        return $user->isAdmin();
    }

    public function export(User $user): bool
    {
        return $user->isAdmin();
    }
}
