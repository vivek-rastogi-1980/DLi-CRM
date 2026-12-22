<?php

namespace Database\Factories;

use App\Enums\DealStage;
use App\Models\Client;
use App\Models\Deal;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Deal> */
class DealFactory extends Factory
{
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            // An open deal always belongs to the owner of its client.
            'owner_id' => fn (array $attributes) => Client::withTrashed()->find($attributes['client_id'])->owner_id,
            'title' => ucfirst(fake()->words(3, true)),
            'value' => 100000,
            'stage' => DealStage::New,
            'expected_close_date' => now()->addMonth()->toDateString(),
            'next_action' => 'Call the client',
            'next_action_at' => now()->addDays(2),
        ];
    }

    public function closed(DealStage $stage, mixed $closedAt = null): static
    {
        return $this->state([
            'stage' => $stage,
            'closed_at' => $closedAt ?? now(),
            'lost_reason' => $stage === DealStage::Lost ? 'Price' : null,
            'next_action' => null,
            'next_action_at' => null,
        ]);
    }
}
