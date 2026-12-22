<?php

namespace Database\Seeders;

use App\Enums\ActivityType;
use App\Enums\DealStage;
use App\Enums\Role;
use App\Models\Activity;
use App\Models\Client;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Fictional users, clients and deals for trying out the CRM. Never for a live site.
 *
 * Run it with: php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    private const REPS = ['Asha Kulkarni', 'Ravi Menon', 'Kiran Bhatia', 'Dev Sharma'];

    private const FIRST_NAMES = ['Anita', 'Suresh', 'Pooja', 'Imran', 'Lakshmi', 'Gurpreet', 'Neha', 'Thomas', 'Farah', 'Vijay', 'Meenal', 'Arjun', 'Sunita', 'Rohit', 'Divya'];

    private const LAST_NAMES = ['Patil', 'Iyer', 'Khan', 'Singh', 'Deshmukh', 'Nair', 'Gupta', 'Reddy', 'Shah', 'Das', 'Joshi', 'Pillai'];

    private const BUSINESSES = ['Textiles', 'Foods', 'Interiors', 'Logistics', 'Steel', 'Clinic', 'Traders', 'Academy'];

    private const CITIES = ['Mumbai', 'Pune', 'Bengaluru', 'Jaipur', 'Kochi', 'Surat', 'Indore', 'Chennai'];

    private const DEALS = ['Office fit-out', 'Annual maintenance', 'CCTV upgrade', 'Warehouse racking', 'Staff uniforms', 'Website redesign', 'Billing software', 'Solar panels'];

    private const NEXT_ACTIONS = ['Call to confirm budget', 'Send the quotation', 'Visit the site', 'Share samples', 'Follow up on the proposal'];

    private const OUTCOMES = ['Interested, wants a quotation.', 'Asked to call back next week.', 'Discussed scope and timing.', 'Shared the brochure.', 'Comparing with another supplier.'];

    private const LOST_REASONS = ['Price was too high', 'Chose a competitor', 'Project was postponed'];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data cannot be added to a live site.');
        }
        if (User::where('email', 'admin@demo.example')->exists()) {
            $this->command?->warn('The demo data is already there.');

            return;
        }

        $password = Str::password(14, symbols: false);
        mt_srand(2026);

        DB::transaction(function () use ($password) {
            $admin = $this->user('Meera Admin', 'admin@demo.example', Role::Admin, $password);
            $reps = array_map(fn (string $name) => $this->user($name, Str::before(strtolower($name), ' ').'@demo.example', Role::Rep, $password), self::REPS);

            for ($i = 0; $i < 60; $i++) {
                $this->client($i, $reps[$i % count($reps)]);
            }
            $this->client(60, $admin);
        });

        $this->command?->info('Demo data added. Log in as admin@demo.example or asha@demo.example.');
        $this->command?->info("Password for all demo users: {$password}");
    }

    private function user(string $name, string $email, Role $role, string $password): User
    {
        return User::create(['name' => $name, 'email' => $email, 'role' => $role, 'password' => $password, 'is_active' => true]);
    }

    private function client(int $number, User $owner): void
    {
        $last = $this->pick(self::LAST_NAMES);
        $client = new Client([
            'name' => $this->pick(self::FIRST_NAMES).' '.$last,
            'company' => "{$last} ".$this->pick(self::BUSINESSES),
            // Numbers beginning with 5 are not in use for Indian mobiles, so nobody real is called.
            'phone' => '55500 '.sprintf('%05d', 10000 + $number),
            'email' => $number % 3 ? "client{$number}@demo.example" : null,
            'city' => $this->pick(self::CITIES),
            'source' => $this->pick(config('crm.sources')),
            'status' => $number % 4 === 0 ? 'Active' : 'Lead',
        ]);
        $client->owner_id = $owner->id;
        $client->created_at = now()->subDays(mt_rand(10, 120));
        $client->save();

        $deal = $number % 5 === 4 ? null : $this->deal($client, $number);

        foreach (range(1, mt_rand(1, 4)) as $ignored) {
            $activity = new Activity([
                'type' => $this->pick(ActivityType::cases()),
                'outcome' => $this->pick(self::OUTCOMES),
                'activity_at' => now()->subMinutes(mt_rand(60, 40 * 1440)),
            ]);
            $activity->client_id = $client->id;
            $activity->deal_id = $deal?->id;
            $activity->user_id = $owner->id;
            $activity->save();
        }
    }

    private function deal(Client $client, int $number): Deal
    {
        $stage = $this->pick(DealStage::cases());
        $created = now()->subDays(mt_rand(30, 60));

        $deal = new Deal([
            'title' => $this->pick(self::DEALS),
            'value' => mt_rand(4, 160) * 12500,
            'expected_close_date' => now()->addDays(mt_rand(5, 75))->toDateString(),
        ]);
        $deal->client_id = $client->id;
        $deal->owner_id = $client->owner_id;
        $deal->stage = $stage;
        $deal->board_position = $number * 1024;
        $deal->created_at = $created;

        if ($stage->isOpen()) {
            $deal->next_action = $this->pick(self::NEXT_ACTIONS);
            $deal->next_action_at = now()->addHours(mt_rand(-60, 200));
        } else {
            $deal->closed_at = now()->subDays(mt_rand(0, 25));
            $deal->lost_reason = $stage === DealStage::Lost ? $this->pick(self::LOST_REASONS) : null;
        }
        $deal->save();

        $this->history($deal, $created);

        return $deal;
    }

    /** Walks the deal through every stage up to its current one. */
    private function history(Deal $deal, mixed $created): void
    {
        $path = $deal->stage->isOpen()
            ? array_slice(DealStage::cases(), 0, array_search($deal->stage, DealStage::cases(), true) + 1)
            : [DealStage::New, DealStage::Contacted, DealStage::Qualified, $deal->stage];
        $from = null;

        foreach ($path as $index => $to) {
            $deal->stageHistory()->create([
                'from_stage' => $from,
                'to_stage' => $to,
                'user_id' => $deal->owner_id,
                'changed_at' => $to->isOpen() ? $created->copy()->addDays($index) : $deal->closed_at,
            ]);
            $from = $to;
        }
    }

    private function pick(array $items): mixed
    {
        return $items[mt_rand(0, count($items) - 1)];
    }
}
