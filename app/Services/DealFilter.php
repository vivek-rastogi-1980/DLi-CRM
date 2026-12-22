<?php

namespace App\Services;

use App\Models\Deal;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Filters of the pipeline board. Used by the board, by its totals and by the export. */
class DealFilter
{
    /** @return Builder<Deal> */
    public function query(Request $request, User $user): Builder
    {
        $source = $request->string('source')->toString();
        $owner = $user->isAdmin() ? $request->integer('owner') : 0;
        $from = $this->date($request, 'close_from');
        $to = $this->date($request, 'close_to');

        return Deal::query()->visibleTo($user)
            ->when($owner, fn ($query) => $query->where('owner_id', $owner))
            ->when($source !== '', fn ($query) => $query->whereHas('client', fn ($client) => $client->where('source', $source)))
            ->when($from, fn ($query) => $query->where('expected_close_date', '>=', $from))
            ->when($to, fn ($query) => $query->where('expected_close_date', '<=', $to));
    }

    private function date(Request $request, string $field): ?string
    {
        $value = $request->string($field)->toString();

        return Carbon::hasFormat($value, 'Y-m-d') ? $value : null;
    }
}
