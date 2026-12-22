@extends('layouts.base')

@php
    $user = auth()->user();
    $links = [
        ['dashboard', 'Dashboard', 'speedometer2', 'dashboard', false],
        ['deals.board', 'Pipeline', 'kanban', 'deals.*', false],
        ['clients.index', 'Clients', 'person-lines-fill', ['clients.*', 'activities.*'], false],
        ['follow-ups', 'Follow-ups', 'alarm', 'follow-ups', false],
        ['imports.index', 'Import', 'file-earmark-arrow-up', 'imports.*', false],
        ['users.index', 'Users', 'people', 'users.*', true],
    ];
@endphp

@section('body')
    <a class="visually-hidden-focusable position-absolute p-2 bg-white" href="#content">Skip to content</a>

    <nav class="sidebar offcanvas-lg offcanvas-start d-flex flex-column" id="sidebar" tabindex="-1" aria-label="Main menu">
        <div class="d-flex align-items-center justify-content-between">
            <div class="brand">{{ config('app.name') }}</div>
            <button type="button" class="btn-close btn-close-white me-3 d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Close menu"></button>
        </div>
        <div class="flex-grow-1 overflow-auto">
            @foreach ($links as [$route, $label, $icon, $pattern, $adminOnly])
                @if (Route::has($route) && (! $adminOnly || $user->isAdmin()))
                    <a href="{{ route($route) }}" @class(['nav-link', 'active' => request()->routeIs($pattern)]) @if (request()->routeIs($pattern)) aria-current="page" @endif>
                        <i class="bi bi-{{ $icon }}" aria-hidden="true"></i>{{ $label }}
                    </a>
                @endif
            @endforeach
        </div>
        <div class="account">
            <div class="text-white fw-semibold text-truncate">{{ $user->name }}</div>
            <div class="mb-2">{{ $user->role->label() }}</div>
            <div class="d-flex gap-3">
                <a href="{{ route('password.change') }}">Change password</a>
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button class="btn btn-link p-0 border-0 align-baseline" style="font-size: inherit; min-height: 0">Log out</button>
                </form>
            </div>
        </div>
    </nav>

    <div class="page">
        <header class="topbar">
            <button class="btn btn-outline-secondary d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="Open menu">
                <i class="bi bi-list" aria-hidden="true"></i>
            </button>
            <h1>@yield('title')</h1>
            @yield('actions')
            @includeIf('clients.add-button')
        </header>
        <main id="content" class="content @yield('content-class')">
            @include('partials.flash')
            @yield('content')
        </main>
    </div>

    @includeIf('clients.add-modal')
    @stack('modals')

    <div class="modal fade" id="confirm-dialog" tabindex="-1" aria-label="Please confirm" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-body pt-4" data-confirm-message></div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" data-confirm-yes>Continue</button>
                </div>
            </div>
        </div>
    </div>
    <div class="toast-container position-fixed bottom-0 end-0 p-3" id="toasts"></div>
@endsection
