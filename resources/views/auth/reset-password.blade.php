@extends('layouts.guest')
@section('title', 'Choose a new password')

@section('content')
    <form method="post" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-field name="email" label="Email" type="email" :value="$email" autocomplete="username" required />
        <x-field name="password" label="New password" type="password" autocomplete="new-password" required hint="At least 10 characters." />
        <x-field name="password_confirmation" label="Type it again" type="password" autocomplete="new-password" required />
        <button class="btn btn-primary w-100">Save password</button>
    </form>
@endsection
