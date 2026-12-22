<?php

namespace App\Services\Import;

use App\Models\Client;

/** The saved values of a client, stored with an import row so the import can be undone. */
class ClientSnapshot
{
    private const FIELDS = [
        'name', 'company', 'phone', 'phone_normalized', 'email', 'city', 'address',
        'source', 'status', 'notes', 'owner_id',
    ];

    /** @return array<string, string|null> */
    public static function of(Client $client): array
    {
        return collect(self::FIELDS)
            ->mapWithKeys(function (string $field) use ($client) {
                $value = $client->getAttributes()[$field] ?? null;

                return [$field => $value === null ? null : (string) $value];
            })
            ->all();
    }

    /** @param array<string, string|null> $snapshot */
    public static function restore(Client $client, array $snapshot): void
    {
        $client->forceFill($snapshot)->save();
    }
}
