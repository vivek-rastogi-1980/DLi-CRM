<?php

namespace App\Services;

use App\Enums\ClientStatus;
use App\Models\Client;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Search, filters and sorting of the client list. Used by the list and by the export. */
class ClientFilter
{
    public const SORTS = ['name', 'company', 'city', 'status', 'created_at'];

    /** @return Builder<Client> */
    public function query(Request $request, User $user): Builder
    {
        $query = Client::query()->visibleTo($user);

        if ($user->isAdmin() && $request->boolean('deleted')) {
            $query->onlyTrashed();
        }

        $search = trim($request->string('q')->limit(100, ''));
        if ($search !== '') {
            $this->search($query, $search);
        }

        $query->when(ClientStatus::tryFrom($request->string('status')), fn ($query, $status) => $query->where('status', $status));
        $query->when($request->string('source')->toString(), fn ($query, $source) => $query->where('source', $source));
        $query->when($user->isAdmin() && $request->integer('owner'), fn ($query) => $query->where('owner_id', $request->integer('owner')));

        return $query->orderBy($this->sort($request), $this->direction($request))->orderBy('id', 'desc');
    }

    public function sort(Request $request): string
    {
        $sort = $request->string('sort')->toString();

        return in_array($sort, self::SORTS, true) ? $sort : 'created_at';
    }

    public function direction(Request $request): string
    {
        $direction = $request->string('direction')->toString();

        return in_array($direction, ['asc', 'desc'], true)
            ? $direction
            : ($this->sort($request) === 'created_at' ? 'desc' : 'asc');
    }

    private function search(Builder $query, string $search): void
    {
        $like = '%'.addcslashes($search, '\\%_').'%';
        $digits = preg_replace('/\D/', '', $search);
        $looksLikePhone = strlen($digits) >= 4 && preg_match('/^[\d\s+().\-]+$/', $search);

        $query->where(function (Builder $query) use ($like, $digits, $looksLikePhone) {
            $query->where('name', 'like', $like)
                ->orWhere('company', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like)
                ->orWhere('whatsapp', 'like', $like);

            if ($looksLikePhone) {
                $number = '%'.ltrim($digits, '0').'%';
                $query->orWhere('phone_normalized', 'like', $number)->orWhere('whatsapp_normalized', 'like', $number);
            }
        });
    }
}
