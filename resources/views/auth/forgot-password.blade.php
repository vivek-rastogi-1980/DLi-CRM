@extends('layouts.guest')
@section('title', 'Reset your password')

@section('content')
    <p>Enter your email and we will send you a link to choose a new password.</p>
    <form method="post" action="{{ route('password.email') }}">
        @csrf
        <x-field name="email" label="Email" type="email" autocomplete="username" required autofocus />
        <button class="btn btn-primary w-100 mb-3">Send reset link</button>
        <a href="{{ route('login') }}">Back to log in</a>
    </form>
@endsection
