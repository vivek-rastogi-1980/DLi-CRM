@extends('layouts.app')
@use('App\Support\Format')
@use('App\Enums\ActivityType')
@section('title', 'Dashboard')

@php
    $query = fn (array $range) => route('dashboard', array_filter($range + ['owner' => auth()->user()->isAdmin() ? $ownerId : null]));
    $period = collect($ranges)->search(fn ($range) => $range['from'] === $from->toDateString() && $range['to'] === $to->toDateString());
    $periodText = $period ? strtolower($period) : Format::date($from).' to '.Format::date($to);
@endphp

@section('content')
    <form method="get" class="filters mb-3">
        <div class="btn-group" role="group" aria-label="Period">
            @foreach ($ranges as $label => $range)
                <a @class(['btn btn-outline-secondary', 'active' => $label === $period]) href="{{ $query($range) }}" @if ($label === $period) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </div>
        <div class="date-range">
            <label for="from">From</label>
            <input name="from" id="from" class="form-control" value="{{ $from->toDateString() }}" data-date>
            <label for="to">to</label>
            <input name="to" id="to" class="form-control" value="{{ $to->toDateString() }}" data-date>
        </div>
        @if (auth()->user()->isAdmin())
            <select name="owner" class="form-select" aria-label="Rep" data-auto-submit>
                <option value="">Whole team</option>
                @foreach ($owners as $owner)
                    <option value="{{ $owner->id }}" @selected($ownerId === $owner->id)>{{ $owner->name }}</option>
                @endforeach
            </select>
        @endif
        <button class="btn btn-outline-secondary">Apply</button>
    </form>

    <div class="stat-row mb-3">
        <div class="stat">
            <span>Open pipeline, now</span><strong>{{ Format::money($openValue) }}</strong>
            <small>{{ $openCount }} open {{ str('deal')->plural($openCount) }}</small>
        </div>
        <div class="stat">
            <span>Deals won, {{ $periodText }}</span><strong>{{ $closed['won'] }}</strong>
            <small>{{ Format::money($closed['won_value']) }}</small>
        </div>
        <div class="stat">
            <span>Win rate, {{ $periodText }}</span><strong>{{ $closed['win_rate'] === null ? 'No data' : $closed['win_rate'].'%' }}</strong>
            <small>{{ $closed['won'] }} won, {{ $closed['lost'] }} lost</small>
        </div>
        <div class="stat">
            <span>Overdue follow-ups, now</span><strong @class(['text-danger' => $overdue])>{{ $overdue }}</strong>
            <small><a href="{{ route('follow-ups', auth()->user()->isAdmin() && $ownerId ? ['owner' => $ownerId] : []) }}">See follow-ups</a></small>
        </div>
    </div>

    <div class="chart-grid">
        <section class="panel" aria-label="Open pipeline by stage">
            <div class="panel-head"><h2>Open pipeline value by stage, now</h2></div>
            <div class="panel-body">
                @if ($openCount === 0)
                    <div class="empty"><strong>No open deals</strong>Add a deal to a client to see it here.</div>
                @else
                    <div class="chart" data-chart="stages"><canvas aria-hidden="true"></canvas></div>
                @endif
                <details>
                    <summary>Show as a table</summary>
                    <table class="table table-sm">
                        <thead><tr><th>Stage</th><th class="text-end">Deals</th><th class="text-end">Value</th></tr></thead>
                        <tbody>
                            @foreach ($stages as $stage)
                                <tr><td>{{ $stage['stage'] }}</td><td class="text-end num">{{ $stage['count'] }}</td><td class="text-end num">{{ Format::money($stage['value']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </details>
            </div>
        </section>
        <section class="panel" aria-label="Activities by rep">
            <div class="panel-head"><h2>Activities by rep, {{ $periodText }}</h2></div>
            <div class="panel-body">
                @if (array_sum(array_column($activities, 'total')) === 0)
                    <div class="empty"><strong>No activities in this period</strong>Calls, meetings and notes logged on clients are counted here.</div>
                @else
                    <div class="chart" data-chart="activities"><canvas aria-hidden="true"></canvas></div>
                @endif
                <details>
                    <summary>Show as a table</summary>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead><tr><th>Rep</th>@foreach (ActivityType::cases() as $type)<th class="text-end">{{ $type->value }}</th>@endforeach<th class="text-end">Total</th></tr></thead>
                            <tbody>
                                @foreach ($activities as $row)
                                    <tr><td>{{ $row['name'] }}</td>@foreach ($row['types'] as $count)<td class="text-end num">{{ $count }}</td>@endforeach<td class="text-end num fw-semibold">{{ $row['total'] }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            </div>
        </section>
    </div>
    <script type="application/json" id="chart-data">@json(['stages' => $stages, 'activities' => $activities])</script>
@endsection

@push('scripts')
    <script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
    <script src="{{ asset('js/dashboard.js') }}?v={{ filemtime(public_path('js/dashboard.js')) }}"></script>
@endpush
