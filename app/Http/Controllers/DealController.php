<?php

namespace App\Http\Controllers;

use App\Enums\DealStage;
use App\Models\Client;
use App\Models\Deal;
use App\Models\User;
use App\Services\DealFilter;
use App\Services\DealService;
use App\Support\Format;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DealController extends Controller
{
    private const DATE_TIME = 'date_format:Y-m-d H:i,Y-m-d\TH:i';

    public function __construct(private DealService $deals, private DealFilter $filter) {}

    public function board(Request $request): View
    {
        $user = $request->user();
        $totals = $this->totals($request);
        $limit = config('crm.board_cards_per_stage');

        $columns = collect(DealStage::cases())->map(fn (DealStage $stage) => [
            'stage' => $stage,
            ...$totals[$stage->value],
            'deals' => $this->filter->query($request, $user)->where('stage', $stage)
                ->with('client', 'owner')
                ->orderBy('board_position')->orderBy('id')
                ->limit($limit)->get(),
        ]);

        return view('deals.board', [
            'columns' => $columns,
            'owners' => $user->isAdmin() ? User::orderBy('name')->get() : collect(),
            'sources' => Client::visibleTo($user)->whereNotNull('source')->distinct()->orderBy('source')->pluck('source'),
            'filtered' => $request->anyFilled(['owner', 'source', 'close_from', 'close_to']),
        ]);
    }

    public function create(Client $client): View
    {
        Gate::authorize('update', $client);

        return view('deals.form', ['deal' => new Deal, 'client' => $client]);
    }

    public function store(Request $request, Client $client): RedirectResponse
    {
        Gate::authorize('update', $client);
        $deal = $this->deals->create($client, $this->validated($request, new Deal), $request->user());

        return redirect()->route('deals.show', $deal)->with('success', "{$deal->title} has been added.");
    }

    public function show(Deal $deal): View
    {
        Gate::authorize('view', $deal);

        return view('deals.show', [
            'deal' => $deal->load('client', 'owner'),
            'history' => $deal->stageHistory()->with('user')->latest('changed_at')->latest('id')->get(),
            'activities' => $deal->activities()->with('user')->latest('activity_at')->latest('id')->limit(50)->get(),
        ]);
    }

    public function edit(Deal $deal): View
    {
        Gate::authorize('update', $deal);

        return view('deals.form', ['deal' => $deal, 'client' => $deal->client]);
    }

    public function update(Request $request, Deal $deal): RedirectResponse
    {
        Gate::authorize('update', $deal);
        $this->deals->update($deal, $this->validated($request, $deal));

        return redirect()->route('deals.show', $deal)->with('success', 'The changes have been saved.');
    }

    public function move(Request $request, Deal $deal): JsonResponse
    {
        Gate::authorize('update', $deal);

        $request->validate(['stage' => ['required', Rule::enum(DealStage::class)]]);
        $from = $deal->stage;
        $to = $request->enum('stage', DealStage::class);

        $deal = $this->deals->move($deal, $to, $request->user(), $this->validatedMove($request, $from, $to));

        return response()->json([
            'card' => view('deals.card', ['deal' => $deal->load('client', 'owner')])->render(),
            'totals' => collect($this->totals($request))->only([$from->value, $to->value])
                ->map(fn (array $total) => ['count' => $total['count'], 'value' => Format::money($total['value'])]),
        ]);
    }

    public function destroy(Deal $deal): RedirectResponse
    {
        Gate::authorize('delete', $deal);
        $deal->delete();

        return redirect()->route('clients.show', $deal->client_id)
            ->with('success', "{$deal->title} has been deleted. You can restore it from this page.");
    }

    public function restore(int $deal): RedirectResponse
    {
        Gate::authorize('restore', Deal::class);

        $deal = Deal::onlyTrashed()->whereHas('client')->findOrFail($deal);
        $this->deals->restore($deal);

        return redirect()->route('clients.show', $deal->client_id)->with('success', "{$deal->title} has been restored.");
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Deal $deal): array
    {
        $stage = $deal->stage;
        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'value' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'expected_close_date' => ['nullable', 'date_format:Y-m-d'],
        ];

        if ($stage->isOpen()) {
            $rules += [
                'next_action' => ['required', 'string', 'max:255'],
                'next_action_at' => ['required', self::DATE_TIME],
            ];
        } else {
            $rules['closed_on'] = $this->closedOnRule();
        }
        if ($stage === DealStage::Lost) {
            $rules['lost_reason'] = ['required', 'string', 'max:500'];
        }

        $data = $request->validate($rules, [], $this->fieldNames());
        $data['value'] ??= 0;
        if (isset($data['next_action_at'])) {
            $data['next_action_at'] = Format::parseLocal($data['next_action_at']);
        }

        return $data;
    }

    /** Asks for the details that the new stage needs. @return array<string, mixed> */
    private function validatedMove(Request $request, DealStage $from, DealStage $to): array
    {
        $rules = ['after_id' => ['nullable', 'integer'], 'before_id' => ['nullable', 'integer']];

        if ($from !== $to) {
            $rules += match (true) {
                $to === DealStage::Won => [
                    'value' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
                    'closed_on' => $this->closedOnRule(),
                ],
                $to === DealStage::Lost => ['lost_reason' => ['required', 'string', 'max:500']],
                ! $from->isOpen() => [
                    'next_action' => ['required', 'string', 'max:255'],
                    'next_action_at' => ['required', self::DATE_TIME],
                ],
                default => [],
            };
        }

        $data = $request->validate($rules, [], $this->fieldNames());
        foreach (['after_id', 'before_id'] as $field) {
            $data[$field] = isset($data[$field]) ? (int) $data[$field] : null;
        }
        if (isset($data['next_action_at'])) {
            $data['next_action_at'] = Format::parseLocal($data['next_action_at']);
        }

        return $data;
    }

    /** @return list<string> */
    private function closedOnRule(): array
    {
        return ['required', 'date_format:Y-m-d', 'before_or_equal:'.Format::now()->toDateString()];
    }

    /** @return array<string, string> */
    private function fieldNames(): array
    {
        return [
            'closed_on' => 'closing date',
            'next_action_at' => 'next action date',
            'lost_reason' => 'reason',
        ];
    }

    /**
     * Number of deals and total value in each stage, with the board's filters.
     *
     * @return array<string, array{count: int, value: string}>
     */
    private function totals(Request $request): array
    {
        $totals = $this->filter->query($request, $request->user())->toBase()
            ->groupBy('stage')->selectRaw('stage, count(*) as deal_count, sum(value) as deal_value')
            ->get()->keyBy('stage');

        return collect(DealStage::cases())->mapWithKeys(fn (DealStage $stage) => [$stage->value => [
            'count' => (int) ($totals[$stage->value]->deal_count ?? 0),
            'value' => (string) ($totals[$stage->value]->deal_value ?? '0'),
        ]])->all();
    }
}
