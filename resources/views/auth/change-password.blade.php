@extends('layouts.app')
@section('title', 'Change password')
@section('content-class', 'content-narrow')

@section('content')
    <form method="post" action="{{ route('password.change') }}" class="panel panel-body">
        @csrf
        @method('put')
        <x-field name="current_password" label="Current password" type="password" autocomplete="current-password" required />
        <x-field name="password" label="New password" type="password" autocomplete="new-password" required hint="At least 10 characters." />
        <x-field name="password_confirmation" label="Type it again" type="password" autocomplete="new-password" required />
        <button class="btn btn-primary">Save password</button>
    </form>
@endsection
