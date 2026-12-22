@extends('layouts.app')
@section('title', 'Users')

@section('actions')
    <a class="btn btn-outline-secondary" href="{{ route('users.create') }}">Add user</a>
@endsection

@section('content')
    @error('user')
        <div class="alert alert-danger" role="alert">{{ $message }}</div>
    @enderror
    <div class="panel table-responsive">
        <table class="table">
            <thead>
                <tr><th>Name</th><th>Role</th><th class="text-end">Clients</th><th class="text-end">Open deals</th><th>Login</th><th><span class="visually-hidden">Actions</span></th></tr>
            </thead>
            <tbody>
                @foreach ($users as $user)
                    <tr>
                        <td><div class="fw-semibold">{{ $user->name }}</div><div class="text-secondary small">{{ $user->email }}</div></td>
                        <td>{{ $user->role->label() }}</td>
                        <td class="text-end num">{{ $user->clients_count }}</td>
                        <td class="text-end num">{{ $user->open_deals_count }}</td>
                        <td><span @class(['tag', 'tag-good' => $user->is_active])>{{ $user->is_active ? 'Active' : 'Deactivated' }}</span></td>
                        <td>
                            <div class="d-flex gap-2 justify-content-end">
                                <a class="btn btn-sm btn-outline-secondary" href="{{ route('users.edit', $user) }}">Edit</a>
                                @if ($user->clients_count)
                                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('users.reassign', $user) }}">Reassign</a>
                                @endif
                                @if (! $user->is_active)
                                    <form method="post" action="{{ route('users.activate', $user) }}">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-secondary">Activate</button>
                                    </form>
                                @elseif (! $user->is(auth()->user()))
                                    <form method="post" action="{{ route('users.deactivate', $user) }}" data-confirm="Deactivate {{ $user->name }}? They will be logged out and cannot log in again. Their history is kept." data-confirm-action="Deactivate">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-secondary">Deactivate</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
