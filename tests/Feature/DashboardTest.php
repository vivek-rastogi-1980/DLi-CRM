<?php

namespace Tests\Feature;

use App\Enums\DealStage;
use App\Models\Activity;
use App\Models\Client;
use App\Models\Deal;
use App\Models\User;
use Tests\TestCase;

/** Checks the dashboard against a small set of deals and activities with known totals. */
class DashboardTest extends TestCase
{
    private User $asha;

    private User $ravi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 10:00:00');
        $this->asha = $this->rep(['name' => 'Asha']);
        $this->ravi = $this->rep(['name' => 'Ravi']);

        // Asha: 3 open deals (2 overdue), 3 won and 1 lost in December, 1 won in November.
        $client = Client::factory()->for($this->asha, 'owner')->create();
        $deal = Deal::factory()->for($client);
        $deal->create(['stage' => DealStage::New, 'value' => 100000, 'next_action_at' => now()->subDay()]);
        $deal->create(['stage' => DealStage::New, 'value' => 50000.50, 'next_action_at' => now()->subMinute()]);
        $deal->create(['stage' => DealStage::Negotiation, 'value' => 200000]);
        $deal->closed(DealStage::Won, '2026-12-01 05:00')->create(['value' => 300000]);
        $deal->closed(DealStage::Won, '2026-12-20 05:00')->create(['value' => 100000]);
        // 12:30 AM on 1 December in India, although it is still November in UTC.
        $deal->closed(DealStage::Won, '2026-11-30 19:00')->create(['value' => 10000]);
        $deal->closed(DealStage::Won, '2026-11-30 18:00')->create(['value' => 77000]);
        $deal->closed(DealStage::Lost, '2026-12-05 05:00')->create();
        $deal->create(['value' => 999999, 'next_action_at' => now()->subDay(), 'deleted_at' => now()]);
        Activity::factory()->count(3)->for($client)->create(['type' => 'Call', 'activity_at' => '2026-12-10 05:00']);
        Activity::factory()->for($client)->create(['type' => 'Meeting', 'activity_at' => '2026-12-11 05:00']);
        Activity::factory()->for($client)->create(['type' => 'Call', 'activity_at' => '2026-11-10 05:00']);

        // Ravi: 1 open deal, 1 lost in December, 1 activity.
        $client = Client::factory()->for($this->ravi, 'owner')->create();
        Deal::factory()->for($client)->create(['stage' => DealStage::New, 'value' => 40000]);
        Deal::factory()->for($client)->closed(DealStage::Lost, '2026-12-06 05:00')->create();
        Activity::factory()->for($client)->create(['type' => 'WhatsApp', 'activity_at' => '2026-12-12 05:00']);
    }

    public function test_the_admin_sees_team_totals_for_this_month(): void
    {
        $page = $this->actingAs($this->admin())->get('/dashboard')->assertOk();

        $this->assertSame(['New' => 190000.5, 'Contacted' => 0.0, 'Qualified' => 0.0, 'Proposal Sent' => 0.0, 'Negotiation' => 200000.0],
            collect($page->viewData('stages'))->pluck('value', 'stage')->all());
        $this->assertSame(4, $page->viewData('openCount'));
        $this->assertSame(['won' => 3, 'won_value' => 410000.0, 'lost' => 2, 'win_rate' => 60.0], $page->viewData('closed'));
        $this->assertSame(2, $page->viewData('overdue'));
        $this->assertSame(['Asha' => 4, 'Ravi' => 1], collect($page->viewData('activities'))->pluck('total', 'name')->all());
        $this->assertSame(3, $page->viewData('activities')[0]['types']['Call']);
        $page->assertSee('₹3,90,000.50')->assertSee('60%');
    }

    public function test_the_date_range_changes_closed_deals_and_activities_only(): void
    {
        $page = $this->actingAs($this->admin())->get('/dashboard?from=2026-11-01&to=2026-11-30');

        $this->assertSame(['won' => 1, 'won_value' => 77000.0, 'lost' => 0, 'win_rate' => 100.0], $page->viewData('closed'));
        $this->assertSame(['Asha' => 1, 'Ravi' => 0], collect($page->viewData('activities'))->pluck('total', 'name')->all());
        $this->assertSame(4, $page->viewData('openCount'));
        $this->assertSame(2, $page->viewData('overdue'));

        $empty = $this->get('/dashboard?from=2025-01-01&to=2025-01-31')->assertOk()->assertSee('No data');
        $this->assertNull($empty->viewData('closed')['win_rate']);
        $this->get('/dashboard?from=nonsense&to=2026-02-31')->assertOk();
    }

    public function test_the_admin_can_filter_by_rep(): void
    {
        $page = $this->actingAs($this->admin())->get("/dashboard?owner={$this->ravi->id}");

        $this->assertSame(1, $page->viewData('openCount'));
        $this->assertSame(['won' => 0, 'won_value' => 0.0, 'lost' => 1, 'win_rate' => 0.0], $page->viewData('closed'));
        $this->assertSame(0, $page->viewData('overdue'));
        $this->assertSame(['Ravi' => 1], collect($page->viewData('activities'))->pluck('total', 'name')->all());
    }

    public function test_a_rep_sees_only_their_own_numbers(): void
    {
        $page = $this->actingAs($this->ravi)->get("/dashboard?owner={$this->asha->id}");

        $this->assertSame(40000, (int) $page->viewData('openValue'));
        $this->assertSame(0, $page->viewData('closed')['won']);
        $this->assertSame(['Ravi' => 1], collect($page->viewData('activities'))->pluck('total', 'name')->all());
        $page->assertDontSee('Asha');
    }
}
