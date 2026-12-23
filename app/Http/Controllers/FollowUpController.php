<?php

namespace App\Http\Controllers;

use App\Enums\ActivityType;
use App\Models\Deal;
use App\Models\User;
use App\Services\DealService;
use App\Support\Format;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FollowUpController extends Controller
{
    private const PER_GROUP = 100;

    public function index(Request $request): View
    {
        $user = $request->user();
        $now = now();
        $endOfToday = Format::now()->endOfDay()->utc();
        $endOfWeek = Format::now()->addDays(7)->endOfDay()->utc();

        $groups = collect([
            'Overdue' => fn (Builder $query) => $query->where('next_action_at', '<', $now),
            'Today' => fn (Builder $query) => $query->whereBetween('next_action_at', [$now, $endOfToday]),
            'Next 7 days' => fn (Builder $query) => $query->where('next_action_at', '>', $endOfToday)->where('next_action_at', '<=', $endOfWeek),
        ])->map(function (callable $limit) use ($request, $user) {
            $query = Deal::open()->visibleTo($user)
                ->when($user->isAdmin() && $request->integer('owner'), fn ($query) => $query->where('owner_id', $request->integer('owner')))
                ->tap($limit);

            return [
                'count' => $query->count(),
                'deals' => $query->with('client', 'owner')->orderBy('next_action_at')->limit(self::PER_GROUP)->get(),
            ];
        });

        return view('follow-ups.index', [
            'groups' => $groups,
            'owners' => $user->isAdmin() ? User::orderBy('name')->get() : collect(),
        ]);
    }

    /** Logs what was done and sets the next action, which an open deal always needs. */
    public function complete(Request $request, Deal $deal, DealService $deals): JsonResponse
    {
        Gate::authorize('update', $deal);
        abort_unless($deal->stage->isOpen(), 409, 'This deal is already closed.');

        $data = $request->validate([
            'type' => ['required', Rule::enum(ActivityType::class)],
            'outcome' => ['nullable', 'required_if:type,Note', 'string', 'max:10000'],
            'next_action' => ['required', 'string', 'max:255'],
            'next_action_at' => ['required', 'date_format:Y-m-d H:i,Y-m-d\TH:i', 'after:'.Format::now()->format('Y-m-d H:i')],
        ], [
            'outcome.required_if' => 'Write the note first.',
            'next_action_at.after' => 'Choose a time in the future.',
        ], ['next_action_at' => 'next action date']);

        $data['next_action_at'] = Format::parseLocal($data['next_action_at']);
        $deals->completeAction($deal, $data, $request->user());

        $request->session()->flash('success', "Done. Next for {$deal->title}: {$data['next_action']}, ".Format::dateTime($data['next_action_at']).'.');

        return response()->json(['saved' => true]);
    }
}
