<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Deal;
use App\Models\User;
use App\Services\ClientReassigner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Every route here is limited to the admin in routes/web.php. */
class UserController extends Controller
{
    public function index(): View
    {
        $users = User::query()
            ->withCount(['clients', 'deals as open_deals_count' => fn ($deals) => $deals->open()])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return view('users.index', ['users' => $users]);
    }

    public function create(): View
    {
        return view('users.form', ['user' => new User(['role' => Role::Rep])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, new User);
        $user = User::create($data + ['is_active' => true]);

        return redirect()->route('users.index')->with('success', "{$user->name} can now log in with the password you set.");
    }

    public function edit(User $user): View
    {
        return view('users.form', ['user' => $user]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);

        if ($user->isAdmin() && $data['role'] !== Role::Admin->value) {
            $this->ensureAnotherAdmin($user);
        }

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $user->update($data);

        return redirect()->route('users.index')->with('success', "{$user->name} has been updated.");
    }

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['user' => 'You cannot deactivate your own account.']);
        }

        $user->update(['is_active' => false]);
        DB::table('sessions')->where('user_id', $user->id)->delete();

        $message = "{$user->name} can no longer log in. Their history has been kept.";

        return $user->openClients()->exists()
            ? redirect()->route('users.reassign', $user)->with('success', $message)
            : redirect()->route('users.index')->with('success', $message);
    }

    public function activate(User $user): RedirectResponse
    {
        $user->update(['is_active' => true]);

        return redirect()->route('users.index')->with('success', "{$user->name} can log in again.");
    }

    public function reassignForm(User $user): View
    {
        return view('users.reassign', [
            'user' => $user,
            'clientCount' => $user->openClients()->count(),
            'dealCount' => Deal::where('owner_id', $user->id)->open()->count(),
            'owners' => User::active()->whereKeyNot($user->id)->orderBy('name')->get(),
        ]);
    }

    public function reassign(Request $request, User $user, ClientReassigner $reassigner): RedirectResponse
    {
        $request->validate([
            'owner_id' => ['required', 'integer', Rule::notIn([$user->id]), Rule::exists('users', 'id')->where('is_active', true)],
        ], [], ['owner_id' => 'new owner']);

        $owner = User::findOrFail($request->integer('owner_id'));
        $count = $reassigner->reassign($user->openClients()->pluck('id'), $owner);

        return redirect()->route('users.index')
            ->with('success', "{$count} ".str('client')->plural($count)." and their open deals now belong to {$owner->name}.");
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, User $user): array
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'role' => ['required', Rule::enum(Role::class)],
            'password' => [$user->exists ? 'nullable' : 'required', 'confirmed', Password::defaults()],
        ]);
    }

    private function ensureAnotherAdmin(User $user): void
    {
        $exists = User::active()->where('role', Role::Admin)->whereKeyNot($user->id)->exists();

        if (! $exists) {
            throw ValidationException::withMessages(['role' => 'At least one active admin is needed.']);
        }
    }
}
