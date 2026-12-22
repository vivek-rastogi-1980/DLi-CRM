@extends('layouts.app')
@use('App\Support\Format')
@section('title', auth()->user()->isAdmin() ? 'Follow-ups' : 'My follow-ups')

@section('content')
    @if (auth()->user()->isAdmin())
        <form method="get" class="filters mb-3">
            <select name="owner" class="form-select" aria-label="Owner" data-auto-submit>
                <option value="">Whole team</option>
                @foreach ($owners as $owner)
                    <option value="{{ $owner->id }}" @selected(request()->integer('owner') === $owner->id)>{{ $owner->name }}</option>
                @endforeach
            </select>
            <noscript><button class="btn btn-outline-secondary">Apply</button></noscript>
        </form>
    @endif

    @if ($groups->sum('count') === 0)
        <div class="panel empty">
            <i class="bi bi-check2-circle" aria-hidden="true"></i>
            <strong>Nothing due in the next 7 days</strong>Next actions on open deals will appear here.
        </div>
    @else
        @foreach ($groups as $title => $group)
            <section class="panel mb-3" aria-label="{{ $title }}">
                <div class="panel-head"><h2 @class(['overdue' => $title === 'Overdue' && $group['count']])>{{ $title }} <span class="fw-normal text-secondary num">{{ $group['count'] }}</span></h2></div>
                @if ($group['deals']->isEmpty())
                    <p class="text-secondary px-4 py-3 mb-0">{{ $title === 'Overdue' ? 'Nothing is overdue.' : 'Nothing due.' }}</p>
                @else
                    <ul class="deal-list follow-ups">
                        @foreach ($group['deals'] as $deal)
                            <li>
                                <div class="follow-when num">
                                    <span @class(['overdue' => $title === 'Overdue'])>{{ $title === 'Today' ? Format::local($deal->next_action_at)->format('g:i A') : Format::localDate($deal->next_action_at) }}</span>
                                    @if ($title !== 'Today') <span class="d-block small text-secondary">{{ Format::local($deal->next_action_at)->format('g:i A') }}</span> @endif
                                </div>
                                <div class="flex-grow-1 min-w-0">
                                    <div class="fw-semibold">{{ $deal->next_action }}</div>
                                    <div><a href="{{ route('clients.show', $deal->client) }}">{{ $deal->client->name }}</a>, <a href="{{ route('deals.show', $deal) }}">{{ $deal->title }}</a></div>
                                    <div class="small text-secondary">{{ $deal->stage->value }}, <span class="num">{{ Format::money($deal->value) }}</span>@if (auth()->user()->isAdmin()), {{ $deal->owner->name }}@endif</div>
                                </div>
                                <div class="follow-actions">
                                    @include('clients.contact-links', ['client' => $deal->client])
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-complete="{{ route('deals.complete-action', $deal) }}" data-action="{{ $deal->next_action }}"><i class="bi bi-check2" aria-hidden="true"></i> Complete</button>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    @if ($group['count'] > $group['deals']->count())
                        <p class="small text-secondary px-4 py-2 mb-0 border-top">Showing the first {{ $group['deals']->count() }}.</p>
                    @endif
                @endif
            </section>
        @endforeach
    @endif
    @include('follow-ups.complete-dialog')
@endsection
