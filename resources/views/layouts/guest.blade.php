@extends('layouts.base')

@section('body')
    <main class="auth-page">
        <div class="auth-card">
            <p class="fw-bold mb-4">{{ config('app.name') }}</p>
            <h1 class="mb-3">@yield('title')</h1>
            @include('partials.flash')
            @yield('content')
        </div>
    </main>
@endsection
