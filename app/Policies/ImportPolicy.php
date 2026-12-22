<?php

namespace App\Policies;

use App\Models\Import;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ImportPolicy
{
    public function view(User $user, Import $import): Response
    {
        return $user->isAdmin() || $import->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /** Only the person who uploaded the file can continue the import. */
    public function process(User $user, Import $import): Response
    {
        if ($import->user_id === $user->id) {
            return Response::allow();
        }

        return $user->isAdmin()
            ? Response::deny('Only the person who uploaded this file can continue the import.')
            : Response::denyAsNotFound();
    }

    public function undo(User $user): bool
    {
        return $user->isAdmin();
    }
}
