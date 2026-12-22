@extends('layouts.app')
@use('App\Support\Format')
@section('title', $deal->title)

@section('content')
    <div class="client-layout">
        <section class="panel align-self-start" aria-label="Deal details">
            <div class="panel-head">
                <h2>Details</h2>
                @can('update', $deal) <a href="{{ route('deals.edit', $deal) }}">Edit</a> @endcan
            </div>
            <div class="panel-body">
                <dl class="details">
                    <dt>Stage</dt><dd><span class="tag tag-{{ $deal->stage->value }}">{{ $deal->stage->value }}</span></dd>
                    <dt>Value</dt><dd class="num fw-semibold">{{ Format::money($deal->value) }}</dd>
                    <dt>Client</dt><dd>@can('view', $deal->client) <a href="{{ route('clients.show', $deal->client) }}">{{ $deal->client->name }}</a> @else {{ $deal->client->name }} @endcan</dd>
                    <dt>Owner</dt><dd>{{ $deal->owner->name }}</dd>
                    @if ($deal->expected_close_date) <dt>Expected</dt><dd>{{ Format::date($deal->expected_close_date) }}</dd> @endif
                    @if ($deal->next_action) <dt>Next</dt><dd @class(['overdue' => $deal->isOverdue()])>{{ $deal->next_action }}<br>{{ Format::dateTime($deal->next_action_at) }}@if ($deal->isOverdue()) (overdue) @endif</dd> @endif
                    @if ($deal->closed_at) <dt>Closed</dt><dd>{{ Format::localDate($deal->closed_at) }}</dd> @endif
                    @if ($deal->lost_reason) <dt>Reason</dt><dd class="keep-lines">{{ $deal->lost_reason }}</dd> @endif
                </dl>
                @can('update', $deal)
                    <div class="d-flex flex-wrap gap-2 mt-3" data-deal="{{ $deal->id }}" data-stage="{{ $deal->stage->value }}" data-url="{{ route('deals.move', $deal) }}" data-title="{{ $deal->title }}" data-value="{{ $deal->value }}">
                        @if ($deal->stage->isOpen())
                            <button type="button" class="btn btn-primary" data-complete="{{ route('deals.complete-action', $deal) }}" data-action="{{ $deal->next_action }}">Complete next action</button>
                        @endif
                        @include('deals.move-menu')
                        @can('delete', $deal)
                            <form method="post" action="{{ route('deals.destroy', $deal) }}" data-confirm="Delete {{ $deal->title }}? You can restore it from the client's page." data-confirm-action="Delete">
                                @csrf
                                @method('delete')
                                <button class="btn btn-outline-danger">Delete</button>
                            </form>
                        @endcan
                    </div>
                    @include('deals.move-dialog')
                    @if ($deal->stage->isOpen()) @include('follow-ups.complete-dialog') @endif
                @else
                    <p class="small text-secondary mt-3 mb-0">You can view this deal, but only the admin can change it.</p>
                @endcan
            </div>
        </section>

        <div class="client-main">
            <section class="panel" aria-label="Activity">
                <div class="panel-head">
                    <h2>Activity on this deal</h2>
                    @can('update', $deal->client) <a href="{{ route('clients.show', $deal->client) }}#activity">Log activity</a> @endcan
                </div>
                @if ($activities->isEmpty())
                    <div class="empty"><strong>Nothing logged yet</strong>Activities that you link to this deal appear here.</div>
                @else
                    <ol class="timeline">
                        @foreach ($activities as $activity)
                            <li>
                                <i class="bi bi-{{ $activity->type->icon() }}" aria-hidden="true"></i>
                                <div>
                                    <strong>{{ $activity->type->value }}</strong> <span class="text-secondary small">{{ Format::dateTime($activity->activity_at) }}, {{ $activity->user->name }}</span>
                                    @if ($activity->outcome) <div class="keep-lines">{{ $activity->outcome }}</div> @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
            <section class="panel" aria-label="Stage history">
                <div class="panel-head"><h2>Stage history</h2></div>
                <ol class="timeline">
                    @foreach ($history as $change)
                        <li>
                            <i class="bi bi-arrow-right-circle" aria-hidden="true"></i>
                            <div>
                                {{ $change->from_stage ? "{$change->from_stage->value} to {$change->to_stage->value}" : "Created in {$change->to_stage->value}" }}
                                <span class="text-secondary small d-block">{{ Format::dateTime($change->changed_at) }}, {{ $change->user->name }}</span>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>
    </div>
@endsection
