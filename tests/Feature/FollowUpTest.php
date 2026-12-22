<?php

namespace Tests\Feature;

use App\Enums\DealStage;
use App\Models\Activity;
use App\Models\Client;
use App\Models\Deal;
use App\Models\User;
use Tests\TestCase;

class FollowUpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // 3:30 PM on 22 December in India.
        $this->travelTo('2026-12-22 10:00:00');
    }

    public function test_deals_are_grouped_by_local_date(): void
    {
        $rep = $this->rep();
        $this->deal($rep, 'Earlier today', '2026-12-22 09:00');
        $this->deal($rep, 'Tonight', '2026-12-22 18:00');       // 11:30 PM in India
        $this->deal($rep, 'After midnight', '2026-12-22 19:00'); // 12:30 AM on the 23rd in India
        $this->deal($rep, 'Day seven', '2026-12-29 18:00');
        $this->deal($rep, 'Day eight', '2026-12-29 19:00');
        $closed = $this->deal($rep, 'Closed deal', '2026-12-20 09:00');
        $closed->forceFill(['stage' => DealStage::Won])->save();
        $this->deal($this->rep(), 'Someone else', '2026-12-22 09:00');

        $this->actingAs($rep)->get('/follow-ups')->assertOk()
            ->assertViewHas('groups', function ($groups) {
                $titles = $groups->map(fn ($group) => $group['deals']->pluck('title')->all())->all();
                $this->assertSame([
                    'Overdue' => ['Earlier today'],
                    'Today' => ['Tonight'],
                    'Next 7 days' => ['After midnight', 'Day seven'],
                ], $titles);

                return true;
            });
    }

    public function test_the_admin_sees_the_team_and_can_filter(): void
    {
        [$one, $two] = [$this->rep(), $this->rep()];
        $this->deal($one, 'First deal', '2026-12-22 09:00');
        $this->deal($two, 'Second deal', '2026-12-22 09:00');
        $this->actingAs($this->admin());

        $this->get('/follow-ups')->assertSee('First deal')->assertSee('Second deal');
        $this->get("/follow-ups?owner={$two->id}")->assertDontSee('First deal')->assertSee('Second deal');
        $this->actingAs($one)->get("/follow-ups?owner={$two->id}")->assertSee('First deal')->assertDontSee('Second deal');
    }

    public function test_completing_an_action_logs_it_and_asks_for_the_next(): void
    {
        $rep = $this->rep();
        $deal = $this->deal($rep, 'Deal', '2026-12-22 09:00');
        $url = "/deals/{$deal->id}/complete-action";
        $this->actingAs($rep);

        $this->postJson($url, ['type' => 'Call'])->assertJsonValidationErrors(['next_action', 'next_action_at']);
        $this->postJson($url, ['type' => 'Call', 'next_action' => 'Visit', 'next_action_at' => '2026-12-22 15:00'])->assertJsonValidationErrors('next_action_at');
        $this->assertDatabaseCount('activities', 0);

        $this->postJson($url, ['type' => 'Call', 'outcome' => 'Said yes', 'next_action' => 'Visit', 'next_action_at' => '2026-12-24 11:00'])->assertOk();

        $activity = Activity::sole();
        $this->assertSame("Call the client\nSaid yes", $activity->outcome);
        $this->assertSame([$deal->id, $deal->client_id, $rep->id], [$activity->deal_id, $activity->client_id, $activity->user_id]);
        $this->assertSame(['Visit', '2026-12-24 05:30:00'], [$deal->fresh()->next_action, $deal->fresh()->next_action_at->toDateTimeString()]);
    }

    public function test_other_reps_and_closed_deals_are_refused(): void
    {
        $rep = $this->rep();
        $deal = $this->deal($rep, 'Deal', '2026-12-22 09:00');
        $data = ['type' => 'Call', 'next_action' => 'Visit', 'next_action_at' => '2026-12-24 11:00'];

        $this->actingAs($this->rep())->postJson("/deals/{$deal->id}/complete-action", $data)->assertNotFound();

        $deal->forceFill(['stage' => DealStage::Won, 'closed_at' => now()])->save();
        $this->actingAs($rep)->postJson("/deals/{$deal->id}/complete-action", $data)->assertConflict();
        $this->assertDatabaseCount('activities', 0);
    }

    private function deal(User $rep, string $title, string $nextActionAt): Deal
    {
        return Deal::factory()->for(Client::factory()->for($rep, 'owner'))->create(['title' => $title, 'next_action_at' => $nextActionAt]);
    }
}
