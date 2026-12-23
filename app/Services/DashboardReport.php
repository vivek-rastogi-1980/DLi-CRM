<?php

namespace App\Services;

use App\Enums\ActivityType;
use App\Enums\DealStage;
use App\Models\Activity;
use App\Models\Deal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The numbers on the dashboard. Open deals and overdue follow-ups show the position now.
 * Won deals, win rate and activities cover the chosen dates, in local time.
 */
class DashboardReport
{
    private CarbonImmutable $start;

    private CarbonImmutable $end;

    /** @param int|null $ownerId Limits the numbers to one user. Always set for a rep. */
    public function __construct(private ?int $ownerId, CarbonImmutable $from, CarbonImmutable $to)
    {
        $this->start = $from->startOfDay()->utc();
        $this->end = $to->endOfDay()->utc();
    }

    /** @return list<array{stage: string, count: int, value: float}> */
    public function openByStage(): array
    {
        $rows = $this->deals()->open()->toBase()
            ->groupBy('stage')->selectRaw('stage, count(*) as deal_count, sum(value) as deal_value')
            ->get()->keyBy('stage');

        return array_map(fn (DealStage $stage) => [
            'stage' => $stage->value,
            'count' => (int) ($rows[$stage->value]->deal_count ?? 0),
            'value' => (float) ($rows[$stage->value]->deal_value ?? 0),
        ], DealStage::open());
    }

    /** @return array{won: int, won_value: float, lost: int, win_rate: float|null} */
    public function closed(): array
    {
        $rows = $this->deals()->whereIn('stage', DealStage::closed())
            ->whereBetween('closed_at', [$this->start, $this->end])->toBase()
            ->groupBy('stage')->selectRaw('stage, count(*) as deal_count, sum(value) as deal_value')
            ->get()->keyBy('stage');

        $won = (int) ($rows['Won']->deal_count ?? 0);
        $lost = (int) ($rows['Lost']->deal_count ?? 0);

        return [
            'won' => $won,
            'won_value' => (float) ($rows['Won']->deal_value ?? 0),
            'lost' => $lost,
            'win_rate' => $won + $lost > 0 ? round($won / ($won + $lost) * 100, 1) : null,
        ];
    }

    public function overdue(): int
    {
        return $this->deals()->open()->where('next_action_at', '<', now())->count();
    }

    /** @return list<array{name: string, total: int, types: array<string, int>}> Most active first */
    public function activitiesByRep(): array
    {
        $counts = Activity::query()
            ->when($this->ownerId, fn ($query) => $query->where('user_id', $this->ownerId))
            ->whereBetween('activity_at', [$this->start, $this->end])->toBase()
            ->groupBy('user_id', 'type')->selectRaw('user_id, type, count(*) as total')
            ->get()->groupBy('user_id');

        // Active reps are listed even with no activities. Others are listed only if they have some.
        $users = User::query()
            ->when($this->ownerId, fn ($query) => $query->whereKey($this->ownerId))
            ->when(! $this->ownerId, fn ($query) => $query
                ->where(fn ($query) => $query->where('role', 'rep')->where('is_active', true)->orWhereIn('id', $counts->keys())))
            ->orderBy('name')->get();

        return $users->map(function (User $user) use ($counts) {
            $byType = $counts->get($user->id, collect())->pluck('total', 'type');

            return [
                'name' => $user->name,
                'total' => (int) $byType->sum(),
                'types' => collect(ActivityType::cases())->mapWithKeys(fn ($type) => [$type->value => (int) ($byType[$type->value] ?? 0)])->all(),
            ];
        })->sortByDesc('total')->values()->all();
    }

    /** @return Builder<Deal> */
    private function deals(): Builder
    {
        return Deal::query()->when($this->ownerId, fn ($query) => $query->where('owner_id', $this->ownerId));
    }
}
