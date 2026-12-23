<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Deal;
use Illuminate\Support\Facades\DB;

/** Deletes and restores a client together with its deals. Nothing is erased from the database. */
class ClientRemover
{
    public function delete(Client $client): void
    {
        DB::transaction(function () use ($client) {
            // The shared time marks which deals were deleted along with the client.
            $now = now()->startOfSecond();
            $client->deals()->update(['deleted_at' => $now]);
            $client->deleted_at = $now;
            $client->save();
        });
    }

    public function restore(Client $client): void
    {
        DB::transaction(function () use ($client) {
            Deal::onlyTrashed()
                ->where('client_id', $client->id)
                ->where('deleted_at', $client->deleted_at)
                ->update(['deleted_at' => null]);
            $client->restore();
        });
    }
}
