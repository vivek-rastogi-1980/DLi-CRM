@extends('layouts.app')
@use('App\Support\Format')
@use('App\Enums\ActivityType')
@section('title', $client->name)

@section('content')
    <div class="client-layout">
        <div class="client-side">
            <section class="panel" aria-label="Client details">
                <div class="panel-head">
                    <h2>Details</h2>
                    <a href="{{ route('clients.edit', $client) }}">Edit</a>
                </div>
                <div class="panel-body">
                    <dl class="details">
                        <dt>Status</dt><dd><span class="tag tag-{{ $client->status->value }}">{{ $client->status->value }}</span></dd>
                        @if ($client->company) <dt>Company</dt><dd>{{ $client->company }}</dd> @endif
                        @if ($client->phone) <dt>Phone</dt><dd>@include('clients.contact-links', ['showChat' => ! $client->whatsapp])</dd> @endif
                        @if ($client->whatsapp) <dt>WhatsApp</dt><dd><a class="whatsapp" href="{{ $client->whatsappUrl() }}" target="_blank" rel="noopener noreferrer" aria-label="Open WhatsApp chat with {{ $client->name }} on {{ $client->whatsapp }}">{{ $client->whatsapp }} <i class="bi bi-whatsapp" aria-hidden="true"></i></a></dd> @endif
                        @if ($client->email) <dt>Email</dt><dd><a href="mailto:{{ $client->email }}">{{ $client->email }}</a></dd> @endif
                        @if ($client->city) <dt>City</dt><dd>{{ $client->city }}</dd> @endif
                        @if ($client->address) <dt>Address</dt><dd class="keep-lines">{{ $client->address }}</dd> @endif
                        @if ($client->source) <dt>Source</dt><dd>{{ $client->source }}</dd> @endif
                        <dt>Owner</dt><dd>{{ $client->owner->name }}</dd>
                        <dt>Added</dt><dd>{{ Format::localDate($client->created_at) }}@if ($client->import), imported @endif</dd>
                        @if ($client->notes) <dt>Notes</dt><dd class="keep-lines">{{ $client->notes }}</dd> @endif
                    </dl>
                    @can('delete', $client)
                        <form method="post" action="{{ route('clients.destroy', $client) }}" class="mt-3"
                            data-confirm="Delete {{ $client->name }} and {{ $deals->count() }} {{ str('deal')->plural($deals->count()) }}? You can restore them later." data-confirm-action="Delete">
                            @csrf
                            @method('delete')
                            <button class="btn btn-sm btn-outline-danger">Delete client</button>
                        </form>
                    @endcan
                </div>
            </section>
        </div>

        <div class="client-main">
            <section class="panel" aria-label="Deals">
                <div class="panel-head">
                    <h2>Deals</h2>
                    <a href="{{ route('deals.create', $client) }}">Add deal</a>
                </div>
                @include('clients.deals')
            </section>

            <section class="panel" id="activity" aria-label="Activity">
                <div class="panel-head"><h2>Activity</h2></div>
                <div class="panel-body">
                    <form method="post" action="{{ route('activities.store', $client) }}">
                        @csrf
                        <fieldset class="type-picker mb-3">
                            <legend class="visually-hidden">Type of activity</legend>
                            @foreach (ActivityType::cases() as $type)
                                <input type="radio" class="btn-check" name="type" value="{{ $type->value }}" id="log-{{ $type->value }}" @checked(old('type', 'Call') === $type->value)>
                                <label class="btn btn-outline-secondary" for="log-{{ $type->value }}"><i class="bi bi-{{ $type->icon() }}" aria-hidden="true"></i> {{ $type->value }}</label>
                            @endforeach
                        </fieldset>
                        <x-field name="outcome" id="log-outcome" label="What happened?" rows="2" />
                        <div class="row gx-3">
                            <div class="col-sm-6">
                                <x-field name="activity_at" id="log-at" label="When" :value="Format::now()->format('Y-m-d H:i')" data-datetime data-max="{{ Format::now()->endOfDay()->format('Y-m-d H:i') }}" />
                            </div>
                            @if ($deals->isNotEmpty())
                                <div class="col-sm-6">
                                    <x-field name="deal_id" id="log-deal" label="About a deal" :options="$deals->pluck('title', 'id')->all()"><option value="">No deal</option></x-field>
                                </div>
                            @endif
                        </div>
                        <button class="btn btn-primary">Log activity</button>
                    </form>
                </div>
                @if ($activities->isEmpty())
                    <div class="empty border-top"><strong>Nothing logged yet</strong>Log a call, meeting or note to start the history.</div>
                @else
                    <ol class="timeline">
                        @foreach ($activities as $activity)
                            <li>
                                <i class="bi bi-{{ $activity->type->icon() }}" aria-hidden="true"></i>
                                <div class="flex-grow-1">
                                    <div>
                                        <strong>{{ $activity->type->value }}</strong>
                                        <span class="text-secondary small">{{ Format::dateTime($activity->activity_at) }}, {{ $activity->user->name }}@if ($activity->deal), about {{ $activity->deal->title }}@endif</span>
                                    </div>
                                    @if ($activity->outcome) <div class="keep-lines">{{ $activity->outcome }}</div> @endif
                                </div>
                                @can('update', $activity)
                                    <a class="small" href="{{ route('activities.edit', $activity) }}" aria-label="Edit this {{ strtolower($activity->type->value) }}">Edit</a>
                                @endcan
                            </li>
                        @endforeach
                    </ol>
                    @if ($activities->hasPages()) <div class="panel-body border-top">{{ $activities->fragment('activity')->links() }}</div> @endif
                @endif
            </section>
        </div>
    </div>
@endsection
