<?php

namespace App\Services;

use App\Models\Client;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Collection;

class DuplicateFinder
{
    /**
     * Finds saved clients with the same phone or email. Deleted clients are ignored.
     *
     * @return Collection<int, Client>
     */
    public function find(?string $phone, ?string $email, ?int $exceptId = null): Collection
    {
        $phone = PhoneNumber::normalize($phone);
        $email = Client::normalizeEmail($email);

        if (! $phone && ! $email) {
            return new Collection;
        }

        return Client::query()
            ->where(fn ($query) => $query
                ->when($phone, fn ($query) => $query->orWhere('phone_normalized', $phone))
                ->when($email, fn ($query) => $query->orWhere('email', $email)))
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->orderBy('id')
            ->get();
    }

    /**
     * Describes the matches for a warning. A rep is told only that a match exists
     * when it belongs to someone else, and must ask the admin.
     *
     * @param  Collection<int, Client>  $matches
     * @return array{message: string, can_save: bool, clients: list<array{name: string, url: string}>}
     */
    public function describe(Collection $matches, User $user): array
    {
        $visible = $matches->filter(fn (Client $client) => $user->can('view', $client));
        $hidden = $visible->count() < $matches->count();

        return [
            'message' => $hidden
                ? 'This client already exists. Please contact the admin.'
                : 'A client with this phone or email already exists.',
            'can_save' => ! $hidden,
            'clients' => $visible->take(5)->map(fn (Client $client) => [
                'name' => $client->company ? "{$client->name} ({$client->company})" : $client->name,
                'url' => route('clients.show', $client),
            ])->values()->all(),
        ];
    }
}
