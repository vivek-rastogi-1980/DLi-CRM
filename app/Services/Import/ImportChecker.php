<?php

namespace App\Services\Import;

use App\Enums\ImportStatus;
use App\Models\Client;
use App\Models\Import;
use App\Support\PhoneNumber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Reads the rows of an uploaded file and marks each one as valid, duplicate or invalid. */
class ImportChecker
{
    public function __construct(private SheetReader $reader, private RowMapper $mapper) {}

    /** @param array<int, string> $fields Field for each matched column */
    public function check(Import $import, ?string $sheetName, array $fields): void
    {
        $sheet = $this->reader->read(
            Storage::disk('local')->path($import->stored_path),
            pathinfo($import->stored_path, PATHINFO_EXTENSION),
            $sheetName,
        );

        $mapped = array_map(fn (array $cells) => $this->mapper->map($cells, $fields), $sheet['rows']);
        $existing = $this->existingClients($mapped);
        $seen = [];
        $records = [];

        foreach ($mapped as $number => ['data' => $data, 'errors' => $errors]) {
            [$result, $message] = $errors !== []
                ? ['invalid', implode(' ', $errors)]
                : $this->findDuplicate($data, $existing, $seen, $import);

            if ($errors === []) {
                foreach ($this->keys($data) as $key) {
                    $seen[$key] ??= $number;
                }
            }

            $records[] = [
                'import_id' => $import->id,
                'row_number' => $number,
                'raw_data' => json_encode($sheet['rows'][$number], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'check_result' => $result,
                'error_message' => $message === null ? null : mb_substr($message, 0, 500),
                'status' => 'pending',
            ];
        }

        DB::transaction(function () use ($import, $sheetName, $sheet, $fields, $records) {
            // The user may go back and match the columns again.
            $import->rows()->delete();
            foreach (array_chunk($records, 500) as $chunk) {
                DB::table('import_rows')->insert($chunk);
            }

            $import->update([
                'sheet_name' => $sheetName,
                'column_mapping' => ['headers' => $sheet['headers'], 'fields' => $fields],
                'total' => count($records),
                'status' => ImportStatus::Checked,
            ]);
        });
    }

    /**
     * @param  array<string, string>  $data
     * @param  array<string, Collection<int, Client>>  $existing
     * @param  array<string, int>  $seen
     * @return array{string, ?string}
     */
    private function findDuplicate(array $data, array $existing, array $seen, Import $import): array
    {
        $matches = collect($this->keys($data))->flatMap(fn (string $key) => $existing[$key] ?? [])->unique('id');

        if ($matches->isNotEmpty()) {
            return ['duplicate', self::describe($matches, $import)];
        }

        foreach ($this->keys($data) as $key) {
            if (isset($seen[$key])) {
                return ['duplicate', "Same phone or email as row {$seen[$key]} in this file."];
            }
        }

        return ['valid', null];
    }

    /**
     * Explains a match. A rep is never told whose client it is.
     *
     * @param  Collection<int, Client>  $matches
     */
    public static function describe(Collection $matches, Import $import): string
    {
        $user = $import->user;

        return $matches->every(fn (Client $client) => $user->can('view', $client))
            ? 'Same phone or email as '.$matches->first()->name.'.'
            : 'This client already exists. Please contact the admin.';
    }

    /**
     * @param  array<string, string>  $data
     * @return list<string>
     */
    private function keys(array $data): array
    {
        return array_values(array_filter([
            PhoneNumber::normalize($data['phone'] ?? null),
            $data['email'] ?? null,
        ]));
    }

    /**
     * Loads every saved client that shares a phone or email with the file.
     *
     * @param  array<int, array{data: array<string, string>, errors: list<string>}>  $mapped
     * @return array<string, Collection<int, Client>>
     */
    private function existingClients(array $mapped): array
    {
        $found = [];
        $keys = collect($mapped)->flatMap(fn (array $row) => $this->keys($row['data']))->unique();

        foreach ($keys->chunk(1000) as $chunk) {
            $clients = Client::query()->select(['id', 'name', 'owner_id', 'phone_normalized', 'email'])
                ->where(fn ($query) => $query->whereIn('phone_normalized', $chunk)->orWhereIn('email', $chunk))
                ->get();

            foreach ($clients as $client) {
                foreach (array_filter([$client->phone_normalized, $client->email]) as $key) {
                    ($found[$key] ??= collect())->put($client->id, $client);
                }
            }
        }

        return $found;
    }
}
