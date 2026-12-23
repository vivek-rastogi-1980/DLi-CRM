<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ClientReassigner
{
    /**
     * Gives clients to another user, together with their open deals.
     * Won and lost deals stay with the user who closed them.
     *
     * @param  iterable<int>  $clientIds
     * @return int Number of clients that changed owner
     */
    public function reassign(iterable $clientIds, User $newOwner): int
    {
        return DB::transaction(function () use ($clientIds, $newOwner) {
            $changed = 0;

            foreach (collect($clientIds)->chunk(500) as $ids) {
                $changed += Client::whereIn('id', $ids)
                    ->where('owner_id', '!=', $newOwner->id)
                    ->update(['owner_id' => $newOwner->id]);

                Deal::whereIn('client_id', $ids)->open()->update(['owner_id' => $newOwner->id]);
            }

            return $changed;
        });
    }
}
