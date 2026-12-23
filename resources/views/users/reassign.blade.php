@extends('layouts.app')
@section('title', 'Reassign clients')
@section('content-class', 'content-narrow')

@section('content')
    <div class="panel panel-body">
        @if ($clientCount === 0)
            <p class="mb-3">{{ $user->name }} has no open clients or deals to reassign.</p>
            <a class="btn btn-outline-secondary" href="{{ route('users.index') }}">Back to users</a>
        @else
            <p>
                {{ $user->name }} still has <strong>{{ $clientCount }} open {{ str('client')->plural($clientCount) }}</strong>
                and <strong>{{ $dealCount }} open {{ str('deal')->plural($dealCount) }}</strong>. Who should take them over?
            </p>
            <form method="post" action="{{ route('users.reassign', $user) }}">
                @csrf
                <x-field name="owner_id" label="New owner" required :options="$owners->pluck('name', 'id')->all()"
                    hint="Won and lost deals stay with {{ $user->name }}, so past results do not change. Inactive clients without an open deal are not moved.">
                    <option value="">Choose a person</option>
                </x-field>
                <button class="btn btn-primary">Reassign</button>
                <a class="btn btn-outline-secondary" href="{{ route('users.index') }}">Not now</a>
            </form>
        @endif
    </div>
@endsection
