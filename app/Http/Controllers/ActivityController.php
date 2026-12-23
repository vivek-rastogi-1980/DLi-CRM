<?php

namespace App\Http\Controllers;

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\Client;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ActivityController extends Controller
{
    public function store(Request $request, Client $client): RedirectResponse
    {
        Gate::authorize('update', $client);

        $activity = new Activity($this->validated($request));
        $activity->deal_id = $this->dealId($request, $client);
        $activity->client_id = $client->id;
        $activity->user_id = $request->user()->id;
        $activity->save();

        return redirect()->route('clients.show', $client)->with('success', "{$activity->type->value} logged.");
    }

    public function edit(Activity $activity): View
    {
        Gate::authorize('update', $activity);

        return view('activities.edit', ['activity' => $activity->load('client.deals')]);
    }

    public function update(Request $request, Activity $activity): RedirectResponse
    {
        Gate::authorize('update', $activity);

        $activity->fill($this->validated($request));
        $activity->deal_id = $this->dealId($request, $activity->client);
        $activity->save();

        return redirect()->route('clients.show', $activity->client_id)->with('success', 'The changes have been saved.');
    }

    public function destroy(Activity $activity): RedirectResponse
    {
        Gate::authorize('delete', $activity);
        $activity->delete();

        return redirect()->route('clients.show', $activity->client_id)->with('success', 'The activity has been deleted.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::enum(ActivityType::class)],
            'outcome' => ['nullable', 'required_if:type,Note', 'string', 'max:10000'],
            'activity_at' => ['nullable', 'date_format:Y-m-d H:i,Y-m-d\TH:i'],
            'deal_id' => ['nullable', 'integer'],
        ], [
            'outcome.required_if' => 'Write the note first.',
        ], ['activity_at' => 'date and time']);

        $data['activity_at'] = Format::parseLocal($data['activity_at'] ?? null) ?? now();
        if ($data['activity_at']->isAfter(now()->addMinutes(5))) {
            throw ValidationException::withMessages(['activity_at' => 'This time is in the future. Log it after it happens.']);
        }

        unset($data['deal_id']);

        return $data;
    }

    private function dealId(Request $request, Client $client): ?int
    {
        if (! $request->filled('deal_id')) {
            return null;
        }

        return $client->deals()->whereKey($request->integer('deal_id'))->value('id')
            ?? throw ValidationException::withMessages(['deal_id' => 'Choose one of this client\'s deals.']);
    }
}
