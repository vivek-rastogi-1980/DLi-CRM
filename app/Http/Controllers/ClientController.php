<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClientRequest;
use App\Models\Client;
use App\Models\Deal;
use App\Models\User;
use App\Services\ClientFilter;
use App\Services\ClientReassigner;
use App\Services\ClientRemover;
use App\Services\DealService;
use App\Services\DuplicateFinder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ClientController extends Controller
{
    public function __construct(private DuplicateFinder $duplicates) {}

    public function index(Request $request, ClientFilter $filter): View
    {
        $user = $request->user();

        return view('clients.index', [
            'clients' => $filter->query($request, $user)->with('owner')->paginate(config('crm.per_page'))->withQueryString(),
            'sort' => $filter->sort($request),
            'direction' => $filter->direction($request),
            'sources' => Client::visibleTo($user)->whereNotNull('source')->distinct()->orderBy('source')->pluck('source'),
            'owners' => $user->isAdmin() ? User::orderBy('name')->get() : collect(),
            'filtered' => $request->hasAny(['q', 'status', 'source', 'owner', 'deleted']),
        ]);
    }

    public function create(): View
    {
        return view('clients.create');
    }

    public function store(ClientRequest $request, DealService $deals): JsonResponse|RedirectResponse
    {
        $user = $request->user();

        if ($warning = $this->duplicateWarning($request)) {
            return $warning;
        }

        $client = DB::transaction(function () use ($request, $deals, $user) {
            $client = new Client($request->clientData());
            $client->owner_id = $user->isAdmin() ? ($request->validated('owner_id') ?? $user->id) : $user->id;
            $client->save();

            if ($deal = $request->dealData()) {
                $deals->create($client, $deal, $user);
            }

            return $client;
        });

        return $this->saved($request, $client, "{$client->name} has been added.");
    }

    public function show(Client $client): View
    {
        Gate::authorize('view', $client);

        return view('clients.show', [
            'client' => $client->load('owner', 'import'),
            'deals' => $client->deals()->with('owner')->latest('id')->get(),
            'deletedDeals' => Gate::allows('restore', Deal::class) ? $client->deals()->onlyTrashed()->latest('deleted_at')->get() : collect(),
            'activities' => $client->activities()->with('user', 'deal')
                ->latest('activity_at')->latest('id')->paginate(20),
        ]);
    }

    public function edit(Client $client): View
    {
        Gate::authorize('update', $client);

        return view('clients.edit', ['client' => $client]);
    }

    public function update(ClientRequest $request, Client $client, ClientReassigner $reassigner): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $client);

        $changed = $client->fill($request->clientData())->isDirty(['phone', 'email']);
        if ($changed && $warning = $this->duplicateWarning($request, $client)) {
            return $warning;
        }

        DB::transaction(function () use ($request, $client, $reassigner) {
            $client->save();

            $ownerId = $request->user()->isAdmin() ? $request->validated('owner_id') : null;
            if ($ownerId && (int) $ownerId !== $client->owner_id) {
                $reassigner->reassign([$client->id], User::findOrFail($ownerId));
            }
        });

        return $this->saved($request, $client, 'The changes have been saved.');
    }

    public function destroy(Client $client, ClientRemover $remover): RedirectResponse
    {
        Gate::authorize('delete', $client);
        $remover->delete($client);

        return redirect()->route('clients.index')
            ->with('success', "{$client->name} has been deleted. You can restore it from the deleted clients list.");
    }

    public function restore(int $client, ClientRemover $remover): RedirectResponse
    {
        Gate::authorize('restore', Client::class);

        $client = Client::onlyTrashed()->findOrFail($client);
        $remover->restore($client);

        $response = redirect()->route('clients.show', $client)->with('success', "{$client->name} has been restored.");

        return $this->duplicates->find($client->phone, $client->email, $client->id)->isEmpty()
            ? $response
            : $response->with('error', 'Another client now has the same phone or email. Please check for a duplicate.');
    }

    public function reassign(Request $request, ClientReassigner $reassigner): RedirectResponse
    {
        Gate::authorize('reassign', Client::class);

        $request->validate([
            'client_ids' => ['required', 'array', 'max:500'],
            'client_ids.*' => ['integer'],
            'owner_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
        ], [
            'client_ids.required' => 'Select at least one client.',
            'owner_id.required' => 'Choose a new owner.',
        ]);

        $owner = User::findOrFail($request->integer('owner_id'));
        $count = $reassigner->reassign($request->input('client_ids'), $owner);

        return back()->with('success', "{$count} ".str('client')->plural($count).' now '.($count === 1 ? 'belongs' : 'belong')." to {$owner->name}, with their open deals.");
    }

    private function saved(Request $request, Client $client, string $message): JsonResponse|RedirectResponse
    {
        $request->session()->flash('success', $message);

        return $request->expectsJson()
            ? response()->json(['redirect' => route('clients.show', $client)])
            : redirect()->route('clients.show', $client);
    }

    private function duplicateWarning(ClientRequest $request, ?Client $except = null): JsonResponse|RedirectResponse|null
    {
        $matches = $this->duplicates->find($request->input('phone'), $request->input('email'), $except?->id);
        if ($matches->isEmpty()) {
            return null;
        }

        $warning = $this->duplicates->describe($matches, $request->user());
        if ($warning['can_save'] && $request->boolean('save_anyway')) {
            return null;
        }

        return $request->expectsJson()
            ? response()->json(['duplicate' => $warning], 409)
            : back()->withInput($request->except('save_anyway'))->with('duplicate', $warning);
    }
}
