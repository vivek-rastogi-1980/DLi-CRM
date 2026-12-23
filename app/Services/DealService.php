<?php

namespace App\Services;

use App\Enums\DealStage;
use App\Models\Activity;
use App\Models\Client;
use App\Models\Deal;
use App\Models\User;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** Creates deals and moves them on the pipeline board. Input is validated by the controllers. */
class DealService
{
    /** Space left between two cards, so that most moves change only one row. */
    private const GAP = 1024;

    /** @param array<string, mixed> $data */
    public function create(Client $client, array $data, User $user): Deal
    {
        return DB::transaction(function () use ($client, $data, $user) {
            $deal = new Deal($data);
            $deal->client()->associate($client);
            $deal->owner_id = $client->owner_id;
            $deal->stage = DealStage::New;
            $deal->board_position = $this->topPosition(DealStage::New);
            $deal->save();

            $this->record($deal, null, DealStage::New, $user);

            return $deal;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Deal $deal, array $data): void
    {
        $deal->fill(Arr::except($data, ['closed_on', 'lost_reason']));

        if (! $deal->stage->isOpen()) {
            $deal->lost_reason = $data['lost_reason'] ?? null;
            if ($data['closed_on'] !== Format::localDate($deal->closed_at, 'Y-m-d')) {
                $deal->closed_at = $this->closingTime($data['closed_on']);
            }
        }

        $deal->save();
    }

    /**
     * Logs the finished action as an activity and replaces it with the next one.
     *
     * @param  array{type: string, outcome?: ?string, next_action: string, next_action_at: CarbonImmutable}  $data
     */
    public function completeAction(Deal $deal, array $data, User $user): void
    {
        DB::transaction(function () use ($deal, $data, $user) {
            $activity = new Activity([
                'type' => $data['type'],
                'outcome' => trim("{$deal->next_action}\n".($data['outcome'] ?? '')),
                'activity_at' => now(),
            ]);
            $activity->client_id = $deal->client_id;
            $activity->deal_id = $deal->id;
            $activity->user_id = $user->id;
            $activity->save();

            $deal->update(Arr::only($data, ['next_action', 'next_action_at']));
        });
    }

    /** Brings back a deleted deal. An open deal goes to whoever owns the client now. */
    public function restore(Deal $deal): void
    {
        if ($deal->stage->isOpen()) {
            $deal->owner_id = $deal->client->owner_id;
        }

        $deal->restore();
    }

    /**
     * Moves a deal to a stage and a place in that column.
     *
     * @param  array{after_id?: ?int, before_id?: ?int, lost_reason?: ?string, value?: mixed, closed_on?: ?string, next_action?: ?string, next_action_at?: ?CarbonImmutable}  $data
     */
    public function move(Deal $deal, DealStage $to, User $user, array $data = []): Deal
    {
        return DB::transaction(function () use ($deal, $to, $user, $data) {
            $deal = Deal::whereKey($deal->id)->lockForUpdate()->firstOrFail();
            $from = $deal->stage;

            if ($from !== $to) {
                $deal->stage = $to;

                match (true) {
                    $to === DealStage::Won => $this->close($deal, $data['closed_on'] ?? null, value: $data['value'] ?? $deal->value),
                    $to === DealStage::Lost => $this->close($deal, $data['closed_on'] ?? null, lostReason: $data['lost_reason'] ?? null),
                    ! $from->isOpen() => $this->reopen($deal, $data),
                    default => null,
                };

                $this->record($deal, $from, $to, $user);
            }

            $deal->board_position = $this->positionFor($deal, $to, $data['after_id'] ?? null, $data['before_id'] ?? null);
            $deal->save();

            return $deal;
        });
    }

    private function close(Deal $deal, ?string $closedOn, mixed $value = null, ?string $lostReason = null): void
    {
        $deal->closed_at = $this->closingTime($closedOn);
        $deal->value = $value ?? $deal->value;
        $deal->lost_reason = $lostReason;
        $deal->next_action = null;
        $deal->next_action_at = null;
    }

    private function closingTime(?string $date): CarbonImmutable
    {
        $now = Format::now();

        return $date === null || $date === $now->toDateString()
            ? $now->utc()
            : Format::parseLocal($date.' 12:00');
    }

    /** @param array<string, mixed> $data */
    private function reopen(Deal $deal, array $data): void
    {
        $deal->closed_at = null;
        $deal->lost_reason = null;
        $deal->next_action = $data['next_action'];
        $deal->next_action_at = $data['next_action_at'];
        // An open deal always belongs to the owner of its client.
        $deal->owner_id = $deal->client->owner_id;
    }

    private function record(Deal $deal, ?DealStage $from, DealStage $to, User $user): void
    {
        $deal->stageHistory()->create([
            'from_stage' => $from,
            'to_stage' => $to,
            'user_id' => $user->id,
            'changed_at' => now(),
        ]);
    }

    private function topPosition(DealStage $stage): int
    {
        return (Deal::where('stage', $stage)->min('board_position') ?? 0) - self::GAP;
    }

    /** Works out where a card goes, given the visible card above it or below it. */
    private function positionFor(Deal $deal, DealStage $stage, ?int $afterId, ?int $beforeId): int
    {
        $others = Deal::where('stage', $stage)->whereKeyNot($deal->id)
            ->orderBy('board_position')->orderBy('id')
            ->lockForUpdate()
            ->pluck('board_position', 'id');
        $ids = $others->keys();

        $above = $afterId ? $ids->search($afterId) : false;
        $below = $beforeId ? $ids->search($beforeId) : false;
        $index = match (true) {
            $above !== false => $above + 1,
            $below !== false => $below,
            default => 0,
        };

        $previous = $index > 0 ? $others[$ids[$index - 1]] : null;
        $next = $index < $ids->count() ? $others[$ids[$index]] : null;

        if ($previous === null && $next === null) {
            return 0;
        }
        if ($previous === null) {
            return $next - self::GAP;
        }
        if ($next === null) {
            return $previous + self::GAP;
        }
        if ($next - $previous > 1) {
            return intdiv($previous + $next, 2);
        }

        // No space left between the two cards: spread the whole column out again.
        foreach ($ids as $order => $id) {
            Deal::whereKey($id)->toBase()->update(['board_position' => ($order + ($order >= $index ? 1 : 0)) * self::GAP]);
        }

        return $index * self::GAP;
    }
}
