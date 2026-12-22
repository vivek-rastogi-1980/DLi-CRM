<?php

namespace Tests\Feature;

use App\Enums\DealStage;
use App\Models\Client;
use App\Models\Deal;
use App\Models\User;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    public function test_a_rep_cannot_manage_users(): void
    {
        $rep = $this->rep();
        $other = $this->rep();
        $this->actingAs($rep);

        $this->get('/users')->assertForbidden();
        $this->get('/users/create')->assertForbidden();
        $this->post('/users', [])->assertForbidden();
        $this->get("/users/{$rep->id}/edit")->assertForbidden();
        $this->put("/users/{$rep->id}", ['role' => 'admin'])->assertForbidden();
        $this->post("/users/{$other->id}/deactivate")->assertForbidden();
        $this->post("/users/{$other->id}/activate")->assertForbidden();
        $this->get("/users/{$other->id}/reassign")->assertForbidden();
        $this->post("/users/{$other->id}/reassign", ['owner_id' => $rep->id])->assertForbidden();
        $this->get('/dashboard')->assertDontSee('/users');
    }

    public function test_the_admin_can_add_and_edit_users(): void
    {
        $this->actingAs($this->admin());

        $this->get('/users/create')->assertOk();
        $this->post('/users', [
            'name' => 'Ravi', 'email' => 'Ravi@Example.com', 'role' => 'rep',
            'password' => 'long-enough-1', 'password_confirmation' => 'long-enough-1',
        ])->assertRedirect('/users');

        $ravi = User::firstWhere('email', 'ravi@example.com');
        $this->assertFalse($ravi->isAdmin());
        $oldHash = $ravi->password;

        $this->get("/users/{$ravi->id}/edit")->assertOk()->assertSee('Ravi');
        $this->put("/users/{$ravi->id}", ['name' => 'Ravi K', 'email' => 'ravi@example.com', 'role' => 'admin', 'password' => ''])
            ->assertSessionHasNoErrors()->assertRedirect();

        $ravi->refresh();
        $this->assertSame('Ravi K', $ravi->name);
        $this->assertTrue($ravi->isAdmin());
        $this->assertSame($oldHash, $ravi->password);
        $this->get('/users')->assertOk()->assertSee('Ravi K');
    }

    public function test_emails_must_be_unique(): void
    {
        $this->rep(['email' => 'taken@example.com']);

        $this->actingAs($this->admin())->post('/users', [
            'name' => 'X', 'email' => 'TAKEN@example.com', 'role' => 'rep',
            'password' => 'long-enough-1', 'password_confirmation' => 'long-enough-1',
        ])->assertSessionHasErrors('email');
    }

    public function test_the_last_admin_keeps_access(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->post("/users/{$admin->id}/deactivate")->assertSessionHasErrors('user');
        $this->put("/users/{$admin->id}", ['name' => 'A', 'email' => $admin->email, 'role' => 'rep'])->assertSessionHasErrors('role');

        $this->assertTrue($admin->fresh()->is_active);
        $this->assertTrue($admin->fresh()->isAdmin());
    }

    public function test_deactivating_a_user_asks_for_a_new_owner_and_keeps_history(): void
    {
        [$leaver, $successor] = [$this->rep(), $this->rep()];
        $client = Client::factory()->for($leaver, 'owner')->create();
        $inactive = Client::factory()->for($leaver, 'owner')->create(['status' => 'Inactive']);
        $open = Deal::factory()->for($client)->create();
        $won = Deal::factory()->for($client)->closed(DealStage::Won)->create();
        $this->actingAs($this->admin());

        $this->post("/users/{$leaver->id}/deactivate")->assertRedirect("/users/{$leaver->id}/reassign");
        $this->assertFalse($leaver->fresh()->is_active);
        $this->get("/users/{$leaver->id}/reassign")->assertOk()->assertSee('1 open client')->assertSee('1 open deal');

        $this->post("/users/{$leaver->id}/reassign", ['owner_id' => $leaver->id])->assertSessionHasErrors('owner_id');
        $this->post("/users/{$leaver->id}/reassign", ['owner_id' => $successor->id])->assertRedirect('/users');

        $this->assertSame($successor->id, $client->fresh()->owner_id);
        $this->assertSame($successor->id, $open->fresh()->owner_id);
        $this->assertSame($leaver->id, $won->fresh()->owner_id);
        $this->assertSame($leaver->id, $inactive->fresh()->owner_id);
    }

    public function test_a_user_without_open_work_is_deactivated_directly(): void
    {
        $user = $this->rep();

        $this->actingAs($this->admin())->post("/users/{$user->id}/deactivate")->assertRedirect('/users');
        $this->post("/users/{$user->id}/activate");

        $this->assertTrue($user->fresh()->is_active);
    }
}
