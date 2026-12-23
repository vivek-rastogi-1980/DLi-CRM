<?php

namespace Tests\Feature;

use App\Enums\DealStage;
use App\Models\Activity;
use App\Models\Client;
use App\Models\Deal;
use App\Models\User;
use Tests\TestCase;

class ClientTest extends TestCase
{
    public function test_a_rep_cannot_reach_another_reps_client(): void
    {
        $client = Client::factory()->create(['name' => 'Secret Client', 'phone' => '9876500000']);
        $activity = Activity::factory()->for($client)->create();
        $this->actingAs($this->rep());

        $this->get("/clients/{$client->id}")->assertNotFound()->assertDontSee('Secret Client');
        $this->get("/clients/{$client->id}/edit")->assertNotFound();
        $this->put("/clients/{$client->id}", ['name' => 'Taken', 'phone' => '9876500000'])->assertNotFound();
        $this->post("/clients/{$client->id}/activities", ['type' => 'Call'])->assertNotFound();
        $this->get("/activities/{$activity->id}/edit")->assertNotFound();
        $this->put("/activities/{$activity->id}", ['type' => 'Note', 'outcome' => 'x'])->assertNotFound();
        $this->get('/clients?q=Secret')->assertOk()->assertDontSee('Secret Client');
        $this->get("/clients?owner={$client->owner_id}")->assertOk()->assertDontSee('Secret Client');

        $this->assertSame('Secret Client', $client->fresh()->name);
        $this->assertSame(1, $client->activities()->count());
    }

    public function test_a_rep_cannot_delete_restore_or_reassign(): void
    {
        $rep = $this->rep();
        $client = Client::factory()->for($rep, 'owner')->create();
        $activity = Activity::factory()->for($client)->create();
        $this->actingAs($rep);

        $this->get("/clients/{$client->id}")->assertOk()->assertDontSee('Delete client');
        $this->delete("/clients/{$client->id}")->assertForbidden();
        $this->delete("/activities/{$activity->id}")->assertForbidden();
        $this->post("/clients/{$client->id}/restore")->assertForbidden();
        $this->post('/clients/reassign', ['client_ids' => [$client->id], 'owner_id' => $this->rep()->id])->assertForbidden();

        $this->assertNotSoftDeleted($client);
    }

    public function test_a_client_needs_a_name_and_a_phone_or_email(): void
    {
        $this->actingAs($this->rep());

        $this->postJson('/clients', [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'phone', 'email']);
        $this->postJson('/clients', ['name' => 'A', 'phone' => '123'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->postJson('/clients', ['name' => 'A', 'email' => 'nope'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/clients', ['name' => 'A', 'phone' => '98765 43210'])->assertOk();
        $this->postJson('/clients', ['name' => 'B', 'email' => 'b@example.com'])->assertOk();

        $this->assertDatabaseCount('clients', 2);
    }

    public function test_entered_values_are_kept_after_an_error(): void
    {
        $this->actingAs($this->rep())->from('/clients/create')
            ->followingRedirects()
            ->post('/clients', ['name' => 'Kept Name', 'phone' => '12'])
            ->assertSee('value="Kept Name"', false)
            ->assertSee('Enter a full phone number');
    }

    public function test_a_reps_client_belongs_to_that_rep_whatever_is_sent(): void
    {
        $rep = $this->rep();
        $this->actingAs($rep)->postJson('/clients', ['name' => 'A', 'phone' => '+91 98765 43210', 'owner_id' => $this->rep()->id])->assertOk();

        $client = Client::sole();
        $this->assertSame($rep->id, $client->owner_id);
        $this->assertSame('+91 98765 43210', $client->phone);
        $this->assertSame('+919876543210', $client->phone_normalized);

        $this->putJson("/clients/{$client->id}", ['name' => 'A', 'phone' => '9876543210', 'owner_id' => $this->admin()->id])->assertOk();
        $this->assertSame($rep->id, $client->fresh()->owner_id);
    }

    public function test_a_duplicate_is_reported_and_can_be_saved_anyway(): void
    {
        $rep = $this->rep();
        $existing = Client::factory()->for($rep, 'owner')->create(['name' => 'First', 'company' => null, 'phone' => '9876543210', 'email' => 'x@example.com']);
        $this->actingAs($rep);

        $this->postJson('/clients', ['name' => 'Second', 'phone' => '+91-98765-43210'])
            ->assertConflict()
            ->assertJsonPath('duplicate.can_save', true)
            ->assertJsonPath('duplicate.clients.0.url', route('clients.show', $existing));
        $this->postJson('/clients', ['name' => 'Second', 'email' => 'X@Example.com'])->assertConflict();
        $this->assertDatabaseCount('clients', 1);

        $this->postJson('/clients', ['name' => 'Second', 'phone' => '9876543210', 'save_anyway' => 1])->assertOk();
        $this->assertDatabaseCount('clients', 2);
    }

    public function test_a_match_with_another_reps_client_reveals_nothing(): void
    {
        Client::factory()->create(['name' => 'Private Person', 'company' => 'Private Co', 'phone' => '9876543210']);
        $this->actingAs($this->rep());

        $response = $this->postJson('/clients', ['name' => 'Mine', 'phone' => '9876543210', 'save_anyway' => 1])->assertConflict();

        $response->assertExactJson(['duplicate' => [
            'message' => 'This client already exists. Please contact the admin.', 'can_save' => false, 'clients' => [],
        ]]);
        $this->assertDatabaseCount('clients', 1);
    }

    public function test_editing_checks_for_duplicates_only_when_contact_details_change(): void
    {
        $rep = $this->rep();
        Client::factory()->for($rep, 'owner')->create(['phone' => '9876543210']);
        $client = Client::factory()->for($rep, 'owner')->create(['phone' => '9876543210', 'email' => null]);
        $this->actingAs($rep);

        $this->putJson("/clients/{$client->id}", ['name' => 'Renamed', 'phone' => '9876543210'])->assertOk();
        $this->assertSame('Renamed', $client->fresh()->name);

        $other = Client::factory()->for($rep, 'owner')->create(['phone' => '9000000001']);
        $this->putJson("/clients/{$other->id}", ['name' => 'X', 'phone' => '9876543210'])->assertConflict();
        $this->assertSame('9000000001', $other->fresh()->phone);
    }

    public function test_a_first_deal_can_be_created_with_the_client(): void
    {
        $rep = $this->rep();
        $this->actingAs($rep);
        $data = ['name' => 'A', 'phone' => '9876543210', 'create_deal' => 1];

        $this->postJson('/clients', $data)->assertJsonValidationErrors(['deal_title', 'deal_next_action', 'deal_next_action_at']);
        $this->assertDatabaseCount('clients', 0);

        $this->postJson('/clients', $data + [
            'deal_title' => 'Website', 'deal_value' => '1250000.50', 'deal_next_action' => 'Call', 'deal_next_action_at' => '2027-01-05 10:00',
        ])->assertOk();

        $deal = Deal::sole();
        $this->assertSame($rep->id, $deal->owner_id);
        $this->assertSame('1250000.50', $deal->value);
        $this->assertSame('2027-01-05 04:30:00', $deal->next_action_at->toDateTimeString());
        $this->assertSame(DealStage::New, $deal->stageHistory()->sole()->to_stage);
    }

    public function test_the_list_searches_filters_and_sorts(): void
    {
        $rep = $this->rep();
        $make = fn (array $data) => Client::factory()->for($rep, 'owner')->create($data);
        $make(['name' => 'Zoya', 'company' => 'Alpha Traders', 'phone' => '9876543210', 'source' => 'Website', 'status' => 'Active']);
        $make(['name' => 'अनिल', 'company' => 'Beta', 'phone' => '9123456780', 'email' => 'anil@beta.test', 'source' => 'Referral']);
        $this->actingAs($rep);

        $this->get('/clients?q=alpha')->assertSee('Zoya')->assertDontSee('अनिल');
        $this->get('/clients?q=anil@beta')->assertSee('अनिल')->assertDontSee('Zoya');
        $this->get('/clients?q='.urlencode('+91 98765 43210'))->assertSee('Zoya')->assertDontSee('अनिल');
        $this->get('/clients?q=%25')->assertSee('No clients found');
        $this->get('/clients?status=Active')->assertSee('Zoya')->assertDontSee('अनिल');
        $this->get('/clients?source=Referral')->assertSee('अनिल')->assertDontSee('Zoya');
        $this->get('/clients?sort=company&direction=desc')->assertSeeInOrder(['Beta', 'Alpha Traders']);
        $this->get('/clients?sort=password&direction=sideways')->assertOk();
    }

    public function test_the_list_is_split_into_pages(): void
    {
        $rep = $this->rep();
        Client::factory()->count(30)->for($rep, 'owner')->create();

        $this->actingAs($rep)->get('/clients')->assertViewHas('clients', fn ($page) => $page->count() === 25 && $page->total() === 30);
        $this->get('/clients?page=2')->assertViewHas('clients', fn ($page) => $page->count() === 5);
    }

    public function test_the_admin_can_reassign_several_clients_with_their_open_deals(): void
    {
        [$from, $to] = [$this->rep(), $this->rep()];
        $clients = Client::factory()->count(2)->for($from, 'owner')->create();
        $open = Deal::factory()->for($clients[0])->create();
        $lost = Deal::factory()->for($clients[0])->closed(DealStage::Lost)->create();
        $this->actingAs($this->admin());

        $this->post('/clients/reassign', ['owner_id' => $to->id])->assertSessionHasErrors('client_ids');
        $this->post('/clients/reassign', ['client_ids' => $clients->modelKeys(), 'owner_id' => User::factory()->inactive()->create()->id])->assertSessionHasErrors('owner_id');
        $this->post('/clients/reassign', ['client_ids' => $clients->modelKeys(), 'owner_id' => $to->id])->assertSessionHas('success');

        $this->assertSame(2, $to->clients()->count());
        $this->assertSame($to->id, $open->fresh()->owner_id);
        $this->assertSame($from->id, $lost->fresh()->owner_id);
    }

    public function test_history_moves_with_the_client_but_stays_read_only(): void
    {
        [$from, $to] = [$this->rep(), $this->rep()];
        $client = Client::factory()->for($from, 'owner')->create();
        $activity = Activity::factory()->for($client)->create(['outcome' => 'Agreed on the price']);
        Deal::factory()->for($client)->closed(DealStage::Won)->create(['title' => 'Old project']);
        $this->actingAs($this->admin())->post('/clients/reassign', ['client_ids' => [$client->id], 'owner_id' => $to->id]);

        $this->actingAs($to)->get("/clients/{$client->id}")->assertSee('Agreed on the price')->assertSee('Old project');
        $this->put("/activities/{$activity->id}", ['type' => 'Note', 'outcome' => 'changed'])->assertForbidden();

        $this->actingAs($from)->get("/clients/{$client->id}")->assertNotFound();
        $this->put("/activities/{$activity->id}", ['type' => 'Note', 'outcome' => 'changed'])->assertNotFound();
        $this->assertSame('Agreed on the price', $activity->fresh()->outcome);
    }

    public function test_deleting_and_restoring_a_client_includes_its_deals(): void
    {
        $client = Client::factory()->create(['phone' => '9876543210']);
        $deal = Deal::factory()->for($client)->create();
        $removedEarlier = Deal::factory()->for($client)->create(['deleted_at' => now()->subDay()]);
        $this->actingAs($this->admin());

        $this->delete("/clients/{$client->id}")->assertRedirect('/clients');
        $this->assertSoftDeleted($client);
        $this->assertSoftDeleted($deal);
        $this->get("/clients/{$client->id}")->assertNotFound();
        $this->get('/clients?deleted=1')->assertSee($client->name);

        Client::factory()->create(['phone' => '9876543210']);
        $this->post("/clients/{$client->id}/restore")->assertSessionHas('error');
        $this->assertNotSoftDeleted($client);
        $this->assertNotSoftDeleted($deal);
        $this->assertSoftDeleted($removedEarlier);
    }

    public function test_activities_are_logged_and_edited(): void
    {
        $rep = $this->rep();
        $client = Client::factory()->for($rep, 'owner')->create();
        $deal = Deal::factory()->for($client)->create();
        $foreignDeal = Deal::factory()->create();
        $this->actingAs($rep);
        $url = "/clients/{$client->id}/activities";

        $this->post($url, ['type' => 'Note'])->assertSessionHasErrors('outcome');
        $this->post($url, ['type' => 'Fax'])->assertSessionHasErrors('type');
        $this->post($url, ['type' => 'Call', 'activity_at' => now()->addWeek()->format('Y-m-d H:i')])->assertSessionHasErrors('activity_at');
        $this->post($url, ['type' => 'Call', 'deal_id' => $foreignDeal->id])->assertSessionHasErrors('deal_id');
        $this->post($url, ['type' => 'Call', 'outcome' => 'Wants a quote', 'activity_at' => '2026-01-05 10:00', 'deal_id' => $deal->id])->assertSessionHasNoErrors()->assertRedirect();

        $activity = Activity::sole();
        $this->assertSame('2026-01-05 04:30:00', $activity->activity_at->toDateTimeString());
        $this->assertSame($deal->id, $activity->deal_id);
        $this->get("/clients/{$client->id}")->assertSee('Wants a quote')->assertSee('05/01/2026, 10:00 AM');

        $this->get("/activities/{$activity->id}/edit")->assertOk();
        $this->put("/activities/{$activity->id}", ['type' => 'Meeting', 'outcome' => 'Met', 'activity_at' => '2026-01-05 10:00'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Met', $activity->fresh()->outcome);
    }

    public function test_text_from_users_is_escaped_and_phone_links_work(): void
    {
        $rep = $this->rep();
        $client = Client::factory()->for($rep, 'owner')->create(['name' => '<script>alert(1)</script>', 'phone' => '098765 43210']);

        $this->actingAs($rep)->get("/clients/{$client->id}")
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('href="tel:+919876543210"', false)
            ->assertSee('href="https://wa.me/919876543210"', false);
    }

    public function test_a_client_can_have_a_separate_whatsapp_number(): void
    {
        $rep = $this->rep();
        $this->actingAs($rep);

        $this->get('/clients/create')->assertSee('WhatsApp number');
        $this->postJson('/clients', ['name' => 'A', 'phone' => '9876543210', 'whatsapp' => '123'])->assertJsonValidationErrors('whatsapp');
        $this->postJson('/clients', ['name' => 'A', 'whatsapp' => '9123456780'])->assertJsonValidationErrors(['phone', 'email']);
        $this->postJson('/clients', ['name' => 'Asha', 'phone' => '9876543210', 'whatsapp' => '091234 56780'])->assertOk();

        $client = Client::sole();
        $this->assertSame('091234 56780', $client->whatsapp);
        foreach (["/clients/{$client->id}", '/clients', '/clients?q='.urlencode('+91 91234 56780')] as $page) {
            $this->get($page)->assertSee('href="tel:+919876543210"', false)
                ->assertSee('href="https://wa.me/919123456780"', false)
                ->assertDontSee('wa.me/919876543210', false);
        }

        // Clearing it goes back to the phone number.
        $this->putJson("/clients/{$client->id}", ['name' => 'Asha', 'phone' => '9876543210', 'whatsapp' => ''])->assertOk();
        $this->assertNull($client->fresh()->whatsapp_normalized);
        $this->get("/clients/{$client->id}")->assertSee('href="https://wa.me/919876543210"', false);
    }

    public function test_every_page_has_the_add_client_button(): void
    {
        $this->actingAs($this->admin());

        foreach (['/dashboard', '/pipeline', '/follow-ups', '/imports', '/clients', '/clients/create', '/users', '/password'] as $page) {
            $this->get($page)->assertOk()->assertSee('Add<span class="visually-hidden-phone"> client</span>', false);
        }
    }
}
