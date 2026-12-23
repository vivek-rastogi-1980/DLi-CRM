@extends('layouts.app')
@use('App\Support\Format')
@section('title', 'Pipeline')
@section('content-class', 'content-full content-board')

@section('content')
    <form method="get" class="filters mb-3">
        @if (auth()->user()->isAdmin())
            <select name="owner" class="form-select" aria-label="Owner" data-auto-submit>
                <option value="">All owners</option>
                @foreach ($owners as $owner)
                    <option value="{{ $owner->id }}" @selected(request()->integer('owner') === $owner->id)>{{ $owner->name }}</option>
                @endforeach
            </select>
        @endif
        <select name="source" class="form-select" aria-label="Source" data-auto-submit>
            <option value="">All sources</option>
            @foreach ($sources as $source)
                <option @selected(request('source') === $source)>{{ $source }}</option>
            @endforeach
        </select>
        <div class="date-range">
            <label for="close-from">Closing from</label>
            <input name="close_from" id="close-from" class="form-control" value="{{ request('close_from') }}" data-date placeholder="Any date">
            <label for="close-to">to</label>
            <input name="close_to" id="close-to" class="form-control" value="{{ request('close_to') }}" data-date placeholder="Any date">
        </div>
        <button class="btn btn-outline-secondary">Apply</button>
        @if ($filtered) <a class="btn btn-link px-1" href="{{ route('deals.board') }}">Clear</a> @endif
        @can('export', App\Models\Deal::class)
            <a class="ms-lg-auto" href="{{ route('deals.export', request()->query()) }}">Export to Excel</a>
        @endcan
    </form>

    @if ($columns->sum('count') === 0)
        <div class="panel empty mb-3">
            <i class="bi bi-kanban" aria-hidden="true"></i>
            @if ($filtered)
                <strong>No deals match these filters</strong>Clear the filters to see every deal.
            @else
                <strong>No deals yet</strong>Open a client and choose "Add deal", or tick "Also create a first deal" when you add a client.
            @endif
        </div>
    @endif

    <div class="board" data-board tabindex="0" role="region" aria-label="Pipeline board">
        @foreach ($columns as $column)
            <section class="board-column" data-column="{{ $column['stage']->value }}" aria-label="{{ $column['stage']->value }}">
                <header>
                    <h2>{{ $column['stage']->value }} <span class="count num" data-count>{{ $column['count'] }}</span></h2>
                    <div class="num text-secondary" data-total>{{ Format::money($column['value']) }}</div>
                </header>
                <div class="board-cards" data-cards>
                    @foreach ($column['deals'] as $deal)
                        @include('deals.card')
                    @endforeach
                </div>
                @if ($column['count'] > $column['deals']->count())
                    <p class="small text-secondary px-2 mb-2">Showing {{ $column['deals']->count() }} of {{ $column['count'] }}. Use the filters to see the rest.</p>
                @endif
            </section>
        @endforeach
    </div>
    @include('deals.move-dialog')
@endsection
