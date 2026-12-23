<?php

namespace App\Services\Import;

use App\Models\Client;

/** The saved values of a client, stored with an import row so the import can be undone. */
class ClientSnapshot
{
    private const FIELDS = [
        'name', 'company', 'phone', 'phone_normalized', 'whatsapp', 'whatsapp_normalized',
        'email', 'city', 'address', 'source', 'status', 'notes', 'owner_id',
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

    /**
     * True when the client still has these values. A field that did not exist yet when the
     * snapshot was stored counts as empty.
     *
     * @param  array<string, string|null>  $snapshot
     */
    public static function matches(Client $client, array $snapshot): bool
    {
        // JSON columns do not keep the order of the keys, so compare without it.
        return self::of($client) == $snapshot + array_fill_keys(self::FIELDS, null);
    }

    /** @param array<string, string|null> $snapshot */
    public static function restore(Client $client, array $snapshot): void
    {
        $client->forceFill($snapshot)->save();
    }
}
