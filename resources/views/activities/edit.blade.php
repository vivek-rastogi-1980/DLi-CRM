@extends('layouts.app')
@section('title', 'Edit activity')
@section('content-class', 'content-narrow')

@section('content')
    <form method="post" action="{{ route('activities.update', $activity) }}" class="panel panel-body mb-3">
        @csrf
        @method('put')
        <x-field name="type" label="Type" :value="$activity->type->value" :options="collect(App\Enums\ActivityType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->value])->all()" />
        <x-field name="outcome" label="What happened?" :value="$activity->outcome" rows="4" />
        <x-field name="activity_at" label="When" :value="App\Support\Format::inputDateTime($activity->activity_at)" data-datetime />
        <x-field name="deal_id" label="About a deal" :value="$activity->deal_id" :options="$activity->client->deals->pluck('title', 'id')->all()"><option value="">No deal</option></x-field>
        <button class="btn btn-primary">Save changes</button>
        <a class="btn btn-outline-secondary" href="{{ route('clients.show', $activity->client_id) }}">Cancel</a>
    </form>
    @can('delete', $activity)
        <form method="post" action="{{ route('activities.destroy', $activity) }}" data-confirm="Delete this activity? This cannot be undone." data-confirm-action="Delete">
            @csrf
            @method('delete')
            <button class="btn btn-sm btn-outline-danger">Delete activity</button>
        </form>
    @endcan
@endsection
