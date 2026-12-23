<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Deal;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use RuntimeException;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    public function test_demo_data_fits_together(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertSame(5, User::count());
        $this->assertSame(61, Client::count());
        $this->assertSame(0, Deal::open()->where(fn ($query) => $query->whereNull('next_action')->orWhereNull('next_action_at'))->count());
        $this->assertSame(0, Deal::open()->join('clients', 'clients.id', '=', 'deals.client_id')->whereColumn('clients.owner_id', '!=', 'deals.owner_id')->count());

        $this->seed(DemoSeeder::class);
        $this->assertSame(5, User::count());
    }

    public function test_demo_data_is_refused_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->expectException(RuntimeException::class);
        $this->app->make(DemoSeeder::class)->run();
    }

    public function test_the_default_seeder_adds_nothing(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(0, User::count());
    }
}
