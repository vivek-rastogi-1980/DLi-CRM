<?php

namespace Database\Factories;

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Activity> */
class ActivityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'user_id' => fn (array $attributes) => Client::withTrashed()->find($attributes['client_id'])->owner_id,
            'type' => ActivityType::Call,
            'outcome' => fake()->sentence(),
            'activity_at' => now(),
        ];
    }
}
