<?php

namespace Tests\Feature;

use App\Enums\DealStage;
use App\Models\Client;
use App\Models\Deal;
use App\Models\DealStageHistory;
use App\Models\User;
use App\Services\DealService;
use App\Support\Format;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PipelineTest extends TestCase
{
    public function test_moving_a_deal_saves_the_stage_and_the_history(): void
    {
        $rep = $this->rep();
        $deal = $this->dealFor($rep, ['value' => 1250000]);
        $this->actingAs($rep);

        $this->move($deal, 'Contacted')->assertOk()
            ->assertJsonPath('totals.New.count', 0)
            ->assertJsonPath('totals.Contacted.count', 1)
            ->assertJsonPath('totals.Contacted.value', '₹12,50,000');

        $this->assertSame(DealStage::Contacted, $deal->fresh()->stage);
        $change = DealStageHistory::sole();
        $this->assertSame([DealStage::New, DealStage::Contacted, $rep->id], [$change->from_stage, $change->to_stage, $change->user_id]);
        $this->assertNotNull($change->changed_at);
    }

    public function test_reordering_inside_a_column_is_not_a_stage_change(): void
    {
        $rep = $this->rep();
        [$a, $b, $c] = array_map(fn ($position) => $this->dealFor($rep, ['board_position' => $position]), [10, 20, 30]);
        $this->actingAs($rep);

        $this->move($c, 'New', ['after_id' => $a->id, 'before_id' => $b->id])->assertOk();
        $this->assertOrder([$a, $c, $b]);
        $this->move($b, 'New', ['before_id' => $a->id])->assertOk();
        $this->assertOrder([$b, $a, $c]);

        $this->assertDatabaseCount('deal_stage_history', 0);
    }

    public function test_cards_keep_their_order_when_there_is_no_space_between_positions(): void
    {
        $rep = $this->rep();
        [$a, $b, $c, $d] = array_map(fn ($position) => $this->dealFor($rep, ['board_position' => $position]), [1, 2, 3, 3]);
        $this->actingAs($rep);

        $this->move($d, 'New', ['after_id' => $a->id])->assertOk();
        $this->assertOrder([$a, $d, $b, $c]);
        $this->move($c, 'New', ['after_id' => $a->id])->assertOk();
        $this->assertOrder([$a, $c, $d, $b]);
    }

    public function test_moving_to_lost_needs_a_reason(): void
    {
        $rep = $this->rep();
        $deal = $this->dealFor($rep);
        $this->actingAs($rep);

        $this->move($deal, 'Lost')->assertJsonValidationErrors('lost_reason');
        $this->assertSame(DealStage::New, $deal->fresh()->stage);
        $this->assertDatabaseCount('deal_stage_history', 0);

        $this->move($deal, 'Lost', ['lost_reason' => 'Chose a competitor'])->assertOk();
        $deal->refresh();
        $this->assertSame('Chose a competitor', $deal->lost_reason);
        $this->assertNotNull($deal->closed_at);
        $this->assertNull($deal->next_action_at);
    }

    public function test_moving_to_won_needs_the_final_value_and_closing_date(): void
    {
        $this->travelTo('2026-12-22 06:00:00');
        $rep = $this->rep();
        $deal = $this->dealFor($rep);
        $this->actingAs($rep);

        $this->move($deal, 'Won')->assertJsonValidationErrors(['value', 'closed_on']);
        $this->move($deal, 'Won', ['value' => 100, 'closed_on' => '2026-12-23'])->assertJsonValidationErrors('closed_on');
        $this->move($deal, 'Won', ['value' => '98000.50', 'closed_on' => '2026-12-20'])->assertOk();

        $deal->refresh();
        $this->assertSame('98000.50', $deal->value);
        $this->assertSame('2026-12-20', Format::localDate($deal->closed_at, 'Y-m-d'));
    }

    public function test_reopening_a_deal_needs_a_next_action(): void
    {
        $rep = $this->rep();
        $deal = Deal::factory()->for(Client::factory()->for($rep, 'owner'))->closed(DealStage::Lost)->create();
        $this->actingAs($rep);

        $this->move($deal, 'Qualified')->assertJsonValidationErrors(['next_action', 'next_action_at']);
        $this->move($deal, 'Qualified', ['next_action' => 'Call again', 'next_action_at' => '2027-01-10 10:00'])->assertOk();

        $deal->refresh();
        $this->assertSame([null, null, 'Call again'], [$deal->closed_at, $deal->lost_reason, $deal->next_action]);
    }

    public function test_an_unknown_stage_is_refused(): void
    {
        $rep = $this->rep();
        $this->actingAs($rep);

        $this->move($this->dealFor($rep), 'Sold')->assertJsonValidationErrors('stage');
    }

    public function test_a_rep_cannot_reach_another_reps_deal(): void
    {
        $deal = $this->dealFor($this->rep(), ['title' => 'Secret deal']);
        $this->actingAs($this->rep());

        $this->get("/deals/{$deal->id}")->assertNotFound();
        $this->get("/deals/{$deal->id}/edit")->assertNotFound();
        $this->put("/deals/{$deal->id}", ['title' => 'Mine'])->assertNotFound();
        $this->move($deal, 'Contacted')->assertNotFound();
        $this->get("/clients/{$deal->client_id}/deals/create")->assertNotFound();
        $this->post("/clients/{$deal->client_id}/deals", ['title' => 'X'])->assertNotFound();
        $this->get('/pipeline')->assertOk()->assertDontSee('Secret deal');
        $this->get("/pipeline?owner={$deal->owner_id}")->assertDontSee('Secret deal');

        $this->assertSame(DealStage::New, $deal->fresh()->stage);
        $this->assertSame(1, Deal::count());
    }

    public function test_a_rep_cannot_delete_or_restore_a_deal(): void
    {
        $rep = $this->rep();
        $deal = $this->dealFor($rep);
        $this->actingAs($rep);

        $this->delete("/deals/{$deal->id}")->assertForbidden();
        $this->assertNotSoftDeleted($deal);
        $deal->delete();
        $this->post("/deals/{$deal->id}/restore")->assertForbidden();
        $this->get("/clients/{$deal->client_id}")->assertDontSee('Deleted deals');
    }

    public function test_after_a_handover_both_reps_can_only_read_a_closed_deal(): void
    {
        [$before, $after] = [$this->rep(), $this->rep()];
        $deal = Deal::factory()->for(Client::factory()->for($after, 'owner'))->closed(DealStage::Won)->create(['owner_id' => $before->id]);

        foreach ([$before, $after] as $rep) {
            $this->actingAs($rep);
            $this->get("/deals/{$deal->id}")->assertOk()->assertSee('only the admin can change it');
            $this->put("/deals/{$deal->id}", ['title' => 'Changed'])->assertForbidden();
            $this->move($deal, 'New', ['next_action' => 'x', 'next_action_at' => '2027-01-01 10:00'])->assertForbidden();
        }

        // When the admin reopens it, it goes to the client's owner.
        $this->actingAs($this->admin());
        $this->move($deal, 'New', ['next_action' => 'x', 'next_action_at' => '2027-01-01 10:00'])->assertOk();
        $this->assertSame($after->id, $deal->fresh()->owner_id);
    }

    public function test_the_board_shows_totals_and_overdue_cards(): void
    {
        $rep = $this->rep();
        $this->dealFor($rep, ['title' => 'Late one', 'value' => 100000, 'next_action_at' => now()->subHour()]);
        $this->dealFor($rep, ['title' => 'On time', 'value' => 50000]);

        $this->actingAs($rep)->get('/pipeline')->assertOk()
            ->assertSeeInOrder(['New', 'Contacted', 'Qualified', 'Proposal Sent', 'Negotiation', 'Won', 'Lost'])
            ->assertSee('₹1,50,000')->assertSee('Overdue:');
    }

    public function test_board_filters(): void
    {
        $rep = $this->rep();
        $web = Client::factory()->for($rep, 'owner')->create(['source' => 'Website']);
        Deal::factory()->for($web)->create(['title' => 'Web deal', 'expected_close_date' => '2027-01-15']);
        Deal::factory()->for(Client::factory()->for($rep, 'owner')->create(['source' => 'Referral']))->create(['title' => 'Referred deal', 'expected_close_date' => '2027-03-01']);
        $this->dealFor($this->rep(), ['title' => 'Other rep deal']);
        $this->actingAs($this->admin());

        $this->get("/pipeline?owner={$rep->id}")->assertSee('Web deal')->assertSee('Referred deal')->assertDontSee('Other rep deal');
        $this->get('/pipeline?source=Website')->assertSee('Web deal')->assertDontSee('Referred deal');
        $this->get('/pipeline?close_from=2027-02-01&close_to=2027-03-01')->assertSee('Referred deal')->assertDontSee('Web deal');
        $this->get('/pipeline?close_from=rubbish&owner=abc')->assertOk();
    }

    public function test_a_long_column_shows_part_of_the_cards_but_all_of_the_total(): void
    {
        config(['crm.board_cards_per_stage' => 2]);
        $rep = $this->rep();
        foreach (range(1, 3) as $ignored) {
            $this->dealFor($rep, ['value' => 1000]);
        }

        $this->actingAs($rep)->get('/pipeline')->assertSee('Showing 2 of 3')->assertSee('₹3,000');
    }

    public function test_deals_are_added_and_edited(): void
    {
        $rep = $this->rep();
        $client = Client::factory()->for($rep, 'owner')->create();
        $this->actingAs($rep);
        $data = ['title' => 'Kitchen', 'value' => '250000', 'expected_close_date' => '2027-02-01', 'next_action' => 'Measure', 'next_action_at' => '2027-01-05 10:00'];

        $this->get("/clients/{$client->id}/deals/create")->assertOk();
        $this->post("/clients/{$client->id}/deals", ['title' => 'Kitchen'])->assertSessionHasErrors(['next_action', 'next_action_at']);
        $this->post("/clients/{$client->id}/deals", $data)->assertSessionHasNoErrors()->assertRedirect();

        $deal = Deal::sole();
        $this->assertSame($rep->id, $deal->owner_id);
        $this->assertSame('New', $deal->stageHistory()->sole()->to_stage->value);
        $this->get("/deals/{$deal->id}")->assertOk()->assertSee('₹2,50,000')->assertSee('01/02/2027');
        $this->get("/deals/{$deal->id}/edit")->assertOk();

        // The stage and the owner cannot be changed through the edit form.
        $this->put("/deals/{$deal->id}", ['title' => 'Kitchen 2', 'stage' => 'Won', 'owner_id' => 999, 'next_action' => ''] + $data)->assertSessionHasErrors('next_action');
        $this->put("/deals/{$deal->id}", ['title' => 'Kitchen 2', 'stage' => 'Won', 'owner_id' => 999] + $data)->assertSessionHasNoErrors()->assertRedirect();
        $deal->refresh();
        $this->assertSame(['Kitchen 2', DealStage::New, $rep->id], [$deal->title, $deal->stage, $deal->owner_id]);
    }

    public function test_a_closed_deal_can_be_corrected(): void
    {
        $this->travelTo('2026-12-22 06:00:00');
        $rep = $this->rep();
        $deal = Deal::factory()->for(Client::factory()->for($rep, 'owner'))->closed(DealStage::Lost)->create();
        $closedAt = $deal->closed_at;
        $this->actingAs($rep);
        $this->get("/deals/{$deal->id}/edit")->assertOk();
        $data = ['title' => 'T', 'value' => 5, 'lost_reason' => 'Budget', 'closed_on' => '2026-12-22'];

        $this->put("/deals/{$deal->id}", $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue($closedAt->equalTo($deal->fresh()->closed_at));
        $this->put("/deals/{$deal->id}", ['closed_on' => '2026-11-30'] + $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('2026-11-30', $deal->fresh()->closed_at->toDateString());
    }

    public function test_the_admin_can_delete_and_restore_a_deal(): void
    {
        $deal = $this->dealFor($this->rep());
        $newOwner = $this->rep();
        $this->actingAs($this->admin());

        $this->delete("/deals/{$deal->id}")->assertRedirect("/clients/{$deal->client_id}");
        $this->assertSoftDeleted($deal);
        $deal->client->forceFill(['owner_id' => $newOwner->id])->save();
        $this->get("/clients/{$deal->client_id}")->assertSee('Deleted deals');
        $this->post("/deals/{$deal->id}/restore")->assertRedirect("/clients/{$deal->client_id}");

        $this->assertNotSoftDeleted($deal);
        $this->assertSame($newOwner->id, $deal->fresh()->owner_id);
    }

    public function test_new_deals_go_to_the_top_of_the_column(): void
    {
        $rep = $this->rep();
        $client = Client::factory()->for($rep, 'owner')->create();
        $data = ['title' => 'T', 'next_action' => 'x', 'next_action_at' => now()];
        $first = app(DealService::class)->create($client, $data, $rep);
        $second = app(DealService::class)->create($client, $data, $rep);

        $this->assertOrder([$second, $first]);
    }

    private function dealFor(User $rep, array $attributes = []): Deal
    {
        return Deal::factory()->for(Client::factory()->for($rep, 'owner'))->create($attributes);
    }

    private function move(Deal $deal, string $stage, array $data = []): TestResponse
    {
        return $this->postJson("/deals/{$deal->id}/move", ['stage' => $stage] + $data);
    }

    /** @param list<Deal> $expected */
    private function assertOrder(array $expected): void
    {
        $this->assertSame(
            array_map(fn (Deal $deal) => $deal->id, $expected),
            Deal::orderBy('board_position')->orderBy('id')->pluck('id')->all(),
        );
    }
}
