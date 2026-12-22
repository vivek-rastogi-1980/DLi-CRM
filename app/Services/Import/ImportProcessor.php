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
use App\Services\DuplicateFinder;
use App\Support\Format;
use Illuminate\Database\DeadlockException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Saves the rows of an import in small batches.
 *
 * A batch is one database transaction that first locks the import, and it only takes rows
 * that are still pending. Repeating a batch, or sending two at once, never saves a row twice.
 */
class ImportProcessor
{
    /** @var array<string, int|null> */
    private array $ownersByEmail = [];

    public function __construct(private RowMapper $mapper, private DuplicateFinder $duplicates) {}

    public function runBatch(Import $import): Import
    {
        $import = DB::transaction(function () use ($import) {
            $import = Import::with('user')->lockForUpdate()->findOrFail($import->id);
            if ($import->status !== ImportStatus::Importing) {
                return $import;
            }

            $rows = $import->rows()->where('status', ImportRowStatus::Pending)
                ->orderBy('row_number')->limit(config('crm.import.batch_size'))->get();

            foreach ($rows as $row) {
                $this->process($import, $row);
            }

            if (! $import->rows()->where('status', ImportRowStatus::Pending)->exists()) {
                $import->status = ImportStatus::Completed;
            }
            $import->save();

            return $import;
        }, attempts: 3);

        if ($import->status === ImportStatus::Completed && $import->stored_path) {
            Storage::disk('local')->delete($import->stored_path);
            $import->update(['stored_path' => null]);
        }

        return $import;
    }

    private function process(Import $import, ImportRow $row): void
    {
        try {
            // Each row has its own savepoint, so a row that fails leaves the others alone.
            [$status, $message] = DB::transaction(fn () => $this->save($import, $row));
        } catch (DeadlockException $error) {
            throw $error; // The database has already cancelled the whole batch.
        } catch (Throwable $error) {
            report($error);
            $row->discardChanges();
            [$status, $message] = [ImportRowStatus::Failed, 'This row could not be saved.'];
        }

        $row->status = $status;
        $row->error_message = $message;
        $row->save();

        match ($status) {
            ImportRowStatus::Created => $import->created++,
            ImportRowStatus::Updated => $import->updated++,
            ImportRowStatus::Skipped => $import->skipped++,
            default => $import->failed++,
        };
    }

    /** @return array{ImportRowStatus, ?string} */
    private function save(Import $import, ImportRow $row): array
    {
        ['data' => $data, 'errors' => $errors] = $this->mapper->map($row->raw_data, $import->column_mapping['fields']);
        if ($errors !== []) {
            return [ImportRowStatus::Failed, mb_substr(implode(' ', $errors), 0, 500)];
        }

        $user = $import->user;
        $matches = $this->duplicates->find($data['phone'] ?? null, $data['email'] ?? null);

        if ($matches->isNotEmpty()) {
            $choice = $import->options['duplicates'];
            $allOwn = $matches->every(fn (Client $client) => $user->can('update', $client));

            if ($choice === 'skip' || ! $allOwn) {
                return [ImportRowStatus::Skipped, ImportChecker::describe($matches, $import)];
            }
            if ($choice === 'update') {
                return $matches->count() > 1
                    ? [ImportRowStatus::Skipped, 'The phone and email match more than one client, so nothing was updated.']
                    : $this->update($row, $matches->first(), $data);
            }
        }

        $ownerId = $this->ownerFor($import, $data);
        if ($ownerId === null) {
            return [ImportRowStatus::Failed, "No active user has the owner email \"{$data['owner_email']}\"."];
        }

        return $this->create($import, $row, $data, $ownerId);
    }

    /**
     * @param  array<string, string>  $data
     * @return array{ImportRowStatus, null}
     */
    private function create(Import $import, ImportRow $row, array $data, int $ownerId): array
    {
        $client = new Client(collect($data)->except(['created_on', 'owner_email'])->all());
        $client->owner_id = $ownerId;
        $client->import_id = $import->id;
        if (isset($data['created_on'])) {
            $client->created_at = Format::parseLocal(Format::parseSheetDate($data['created_on'])->format('Y-m-d').' 12:00')->min(now());
        }
        $client->save();

        $this->remember($row, $client);

        return [ImportRowStatus::Created, null];
    }

    /**
     * Fills in only what the file has. An empty cell never clears a saved value.
     *
     * @param  array<string, string>  $data
     * @return array{ImportRowStatus, ?string}
     */
    private function update(ImportRow $row, Client $client, array $data): array
    {
        $client = Client::lockForUpdate()->findOrFail($client->id);
        $row->previous_data = ClientSnapshot::of($client);
        $client->fill(collect($data)->except(['created_on', 'owner_email'])->all());

        if ($client->isClean()) {
            $row->previous_data = null;

            return [ImportRowStatus::Skipped, "{$client->name} already has these details."];
        }

        $client->save();
        $this->remember($row, $client);

        return [ImportRowStatus::Updated, null];
    }

    /** Records what was saved, so that undo can tell whether the client was changed afterwards. */
    private function remember(ImportRow $row, Client $client): void
    {
        $row->client_id = $client->id;
        $row->applied_data = [
            'client' => ClientSnapshot::of($client),
            'last_deal_id' => (int) Deal::withTrashed()->where('client_id', $client->id)->max('id'),
            'last_activity_id' => (int) Activity::where('client_id', $client->id)->max('id'),
        ];
    }

    /** @param array<string, string> $data */
    private function ownerFor(Import $import, array $data): ?int
    {
        if (! $import->user->isAdmin()) {
            return $import->user_id;
        }

        $options = $import->options;

        return match ($options['assign']) {
            'split' => $options['owner_ids'][$import->created % count($options['owner_ids'])],
            'column' => isset($data['owner_email']) ? $this->ownerByEmail($data['owner_email']) : $import->user_id,
            default => $options['owner_id'],
        };
    }

    private function ownerByEmail(string $email): ?int
    {
        return $this->ownersByEmail[$email] ??= User::active()->where('email', $email)->value('id');
    }
}
