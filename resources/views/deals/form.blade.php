@extends('layouts.app')
@use('App\Support\Format')
@use('App\Enums\DealStage')
@section('title', $deal->exists ? 'Edit deal' : 'Add deal')
@section('content-class', 'content-narrow')

@section('content')
    <form method="post" action="{{ $deal->exists ? route('deals.update', $deal) : route('deals.store', $client) }}" class="panel panel-body">
        @csrf
        @if ($deal->exists) @method('put') @endif
        <p class="text-secondary">Client: <strong class="text-body">{{ $client->name }}</strong></p>
        <x-field name="title" label="Deal title" :value="$deal->exists ? $deal->title : null" required maxlength="255" />
        <div class="row gx-3">
            <div class="col-sm-6">
                <x-field name="value" label="Value (₹)" type="number" :value="$deal->exists ? $deal->value : null" min="0" step="0.01" inputmode="decimal" />
            </div>
            <div class="col-sm-6">
                <x-field name="expected_close_date" label="Expected close date" :value="$deal->exists ? $deal->expected_close_date?->toDateString() : null" data-date />
            </div>
            @if ($deal->stage->isOpen())
                <div class="col-sm-6">
                    <x-field name="next_action" label="Next action" :value="$deal->exists ? $deal->next_action : null" required maxlength="255" />
                </div>
                <div class="col-sm-6">
                    <x-field name="next_action_at" label="Next action date" :value="$deal->exists ? Format::inputDateTime($deal->next_action_at) : null" star data-datetime />
                </div>
            @else
                <div class="col-sm-6">
                    <x-field name="closed_on" label="Closing date" :value="Format::localDate($deal->closed_at, 'Y-m-d')" star data-date data-max="{{ Format::now()->toDateString() }}" />
                </div>
            @endif
        </div>
        @if ($deal->stage === DealStage::Lost)
            <x-field name="lost_reason" label="Why was it lost?" :value="$deal->lost_reason" rows="3" required maxlength="500" />
        @endif
        <button class="btn btn-primary">{{ $deal->exists ? 'Save changes' : 'Add deal' }}</button>
        <a class="btn btn-outline-secondary" href="{{ $deal->exists ? route('deals.show', $deal) : route('clients.show', $client) }}">Cancel</a>
    </form>
@endsection
