<?php

namespace App\Services\Import;

use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Models\Activity;
use App\Models\Client;
use App\Models\Deal;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reverses an import. Clients it created are moved to the deleted list, and clients it
 * updated get their old values back. Clients that were changed since are left alone.
 */
class ImportUndoer
{
    /** @return array{undone: int, left: int} */
    public function undo(Import $import, User $user): array
    {
        return DB::transaction(function () use ($import, $user) {
            $import = Import::lockForUpdate()->findOrFail($import->id);
            abort_unless($import->status === ImportStatus::Completed, 409, 'This import cannot be undone.');

            $undone = $left = 0;
            $clientIds = $import->rows()->whereNotNull('client_id')->distinct()->orderBy('client_id')->pluck('client_id');

            foreach ($clientIds->chunk(500) as $ids) {
                $clients = Client::withTrashed()->whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');
                $lastDeals = Deal::withTrashed()->whereIn('client_id', $ids)->groupBy('client_id')->selectRaw('client_id, max(id) as last_id')->toBase()->pluck('last_id', 'client_id');
                $lastActivities = Activity::whereIn('client_id', $ids)->groupBy('client_id')->selectRaw('client_id, max(id) as last_id')->toBase()->pluck('last_id', 'client_id');
                $rowsByClient = $import->rows()->whereIn('client_id', $ids)->orderBy('row_number')->get()->groupBy('client_id');

                $kept = [];
                $created = [];

                foreach ($rowsByClient as $clientId => $rows) {
                    $client = $clients[$clientId];
                    $reason = $this->reasonToKeep($client, $rows, $lastDeals[$clientId] ?? 0, $lastActivities[$clientId] ?? 0);

                    if ($reason !== null) {
                        $kept[$reason][] = $clientId;
                    } elseif ($rows->first()->status === ImportRowStatus::Created) {
                        $created[] = $clientId;
                    } else {
                        ClientSnapshot::restore($client, $rows->first()->previous_data);
                    }
                }

                // Whole groups at a time, so that undoing 5,000 rows fits in one request.
                Client::whereIn('id', $created)->delete();
                foreach ($kept as $reason => $keptIds) {
                    $import->rows()->whereIn('client_id', $keptIds)->update(['error_message' => $reason]);
                }
                $keptIds = array_merge(...array_values($kept));
                $import->rows()->whereIn('client_id', $ids->diff($keptIds))->update(['status' => ImportRowStatus::Undone]);

                $left += count($keptIds);
                $undone += $ids->count() - count($keptIds);
            }

            $import->update(['status' => ImportStatus::Undone, 'undone_at' => now(), 'undone_by' => $user->id]);

            return ['undone' => $undone, 'left' => $left];
        }, attempts: 3);
    }

    /** @param Collection<int, ImportRow> $rows Every row of this import that touched the client */
    private function reasonToKeep(Client $client, Collection $rows, int $lastDealId, int $lastActivityId): ?string
    {
        $applied = $rows->last()->applied_data;

        return match (true) {
            $client->trashed() => 'Deleted since the import.',
            // JSON columns do not keep the order of the keys, so compare without it.
            ClientSnapshot::of($client) != $applied['client'] => 'Edited since the import.',
            $lastDealId > $applied['last_deal_id'] => 'A deal was added since the import.',
            $lastActivityId > $applied['last_activity_id'] => 'An activity was added since the import.',
            default => null,
        };
    }
}
