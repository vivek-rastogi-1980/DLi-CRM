<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Client;
use App\Models\Deal;
use App\Models\Import;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Goes through every address of the application, so that a new one cannot be left unprotected. */
class AccessTest extends TestCase
{
    private const PUBLIC = ['login', 'forgot-password', 'reset-password', 'reset-password/{token}', 'up'];

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $records = $this->recordsOf($this->rep());

        foreach ($this->routes() as [$method, $route]) {
            $url = $this->url($route, $records);
            $this->assertSame(route('login'), $this->call($method, $url)->headers->get('Location'), "{$method} {$url}");
        }
    }

    public function test_a_rep_cannot_reach_any_record_of_another_rep(): void
    {
        $records = $this->recordsOf($this->rep());
        $this->actingAs($this->rep());
        $checked = 0;

        foreach ($this->routes() as [$method, $route]) {
            if (! str_contains($route->uri(), '{')) {
                continue;
            }
            $url = $this->url($route, $records);
            $this->assertContains($this->call($method, $url)->status(), [403, 404], "{$method} {$url}");
            $checked++;
        }

        $this->assertGreaterThan(25, $checked);
        foreach ($records as $record) {
            $this->assertEquals($record->getAttributes(), $record->fresh()->getAttributes());
        }
    }

    public function test_another_reps_client_looks_the_same_as_a_missing_one(): void
    {
        $client = Client::factory()->create();
        $this->actingAs($this->rep());

        $this->putJson("/clients/{$client->id}", [])->assertNotFound();
        $this->putJson('/clients/999999', [])->assertNotFound();
    }

    /** @return array<string, array{mixed}> */
    public static function strangeValues(): array
    {
        return ['list' => [['x' => ['y']]], 'long text' => [str_repeat('é', 5000)], 'quotes' => ["'\"\\%_;--"], 'huge number' => ['99999999999999999999'], 'broken text' => ["\xC3\x28"]];
    }

    #[DataProvider('strangeValues')]
    public function test_strange_values_never_cause_a_server_error(mixed $value): void
    {
        $admin = $this->admin();
        $records = $this->recordsOf($admin);
        $this->actingAs($admin);
        $names = ['q', 'owner', 'source', 'status', 'sort', 'direction', 'deleted', 'page', 'from', 'to', 'close_from', 'close_to', 'sheet',
            'name', 'email', 'phone', 'company', 'password', 'role', 'owner_id', 'client_ids', 'type', 'outcome', 'activity_at', 'deal_id', 'title', 'value',
            'stage', 'next_action', 'next_action_at', 'expected_close_date', 'fields', 'duplicates', 'assign', 'file', 'create_deal', 'force', 'after_id'];
        $data = array_fill_keys($names, $value);
        $errors = [];

        foreach ($this->routes() as [$method, $route]) {
            // These would end the session or remove the records that the other addresses need.
            if ($method === 'DELETE' || in_array($route->getName(), ['logout', 'users.deactivate'], true)) {
                continue;
            }
            $url = $this->url($route, $records);
            $response = $this->call($method, $url, $data);
            if ($response->getStatusCode() >= 500) {
                $errors[] = "{$method} {$url}: ".mb_substr((string) $response->exception?->getMessage(), 0, 200);
            }
        }

        $this->assertSame([], $errors);
    }

    public function test_reset_links_ignore_a_forged_host(): void
    {
        config(['app.url' => 'https://crm.example.com']);
        Notification::fake();
        $user = $this->rep();

        $this->post('http://evil.example/forgot-password', ['email' => $user->email])->assertRedirect();

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $mail) use ($user) {
            return str_starts_with($mail->toMail($user)->actionUrl, 'https://crm.example.com/reset-password/');
        });
    }

    /** @return Collection<int, array{string, RoutingRoute}> */
    private function routes(): Collection
    {
        return collect(Route::getRoutes()->getRoutes())
            ->reject(fn (RoutingRoute $route) => in_array($route->uri(), self::PUBLIC, true) || str_starts_with($route->uri(), 'storage/'))
            ->flatMap(fn (RoutingRoute $route) => collect($route->methods())
                ->reject(fn (string $method) => in_array($method, ['HEAD', 'OPTIONS'], true) || ($route->uri() === '/' && $method !== 'GET'))
                ->map(fn (string $method) => [$method, $route]))
            ->values();
    }

    /** @return array<string, Client|Deal|Activity|Import|User> */
    private function recordsOf(User $owner): array
    {
        $client = Client::factory()->for($owner, 'owner')->create();
        $import = new Import(['original_filename' => 'a.xlsx', 'stored_path' => 'imports/missing.xlsx', 'status' => 'uploaded']);
        $import->user_id = $owner->id;
        $import->save();

        return array_map(fn ($record) => $record->fresh(), [
            'client' => $client,
            'deal' => Deal::factory()->for($client)->create(),
            'activity' => Activity::factory()->for($client)->create(['user_id' => $owner->id]),
            'import' => $import,
            'user' => $owner,
        ]);
    }

    /** @param array<string, Client|Deal|Activity|Import|User> $records */
    private function url(RoutingRoute $route, array $records): string
    {
        return '/'.ltrim(preg_replace_callback('/\{(\w+)\}/', fn (array $match) => $records[$match[1]]->id, $route->uri()), '/');
    }
}
