<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Client> */
class ClientFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'company' => fake()->company(),
            'phone' => '9'.fake()->unique()->numerify('#########'),
            'email' => fake()->unique()->safeEmail(),
            'city' => fake()->randomElement(['Mumbai', 'Delhi', 'Pune', 'Bengaluru', 'Chennai', 'Jaipur']),
            'source' => fake()->randomElement(config('crm.sources')),
            'status' => 'Lead',
            'owner_id' => User::factory(),
        ];
    }
}
