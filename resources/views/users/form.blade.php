@extends('layouts.app')
@section('title', $user->exists ? 'Edit user' : 'Add user')
@section('content-class', 'content-narrow')

@section('content')
    <form method="post" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}" class="panel panel-body">
        @csrf
        @if ($user->exists) @method('put') @endif
        <x-field name="name" label="Name" :value="$user->exists ? $user->name : null" required />
        <x-field name="email" label="Email" type="email" :value="$user->exists ? $user->email : null" required autocomplete="off" />
        <x-field name="role" label="Role" :value="$user->role->value" required
            :options="collect(App\Enums\Role::cases())->mapWithKeys(fn ($role) => [$role->value => $role->label()])->all()"
            hint="Admins see and edit everything. Sales reps work only with their own clients." />
        <x-field name="password" :label="$user->exists ? 'New password' : 'Password'" type="password" :required="! $user->exists" autocomplete="new-password"
            :hint="$user->exists ? 'Leave empty to keep the current password.' : 'At least 10 characters. Give it to the user, who can change it after logging in.'" />
        <x-field name="password_confirmation" label="Type the password again" type="password" :required="! $user->exists" autocomplete="new-password" />
        <button class="btn btn-primary">{{ $user->exists ? 'Save changes' : 'Add user' }}</button>
        <a class="btn btn-outline-secondary" href="{{ route('users.index') }}">Cancel</a>
    </form>
@endsection
