@extends('layouts.app')
@section('title', request()->boolean('deleted') ? 'Deleted clients' : 'Clients')
@section('content-class', 'content-full')

@php
    $isAdmin = auth()->user()->isAdmin();
    $deleted = $isAdmin && request()->boolean('deleted');
    $columns = ['name' => 'Name', 'company' => 'Company', 'city' => 'City', 'status' => 'Status', 'created_at' => 'Added'];
@endphp

@section('content')
    <form method="get" class="filters mb-3" role="search">
        <input type="search" name="q" value="{{ request('q') }}" class="form-control filter-search" placeholder="Search name, company, phone or email" aria-label="Search clients">
        <select name="status" class="form-select" aria-label="Status" data-auto-submit>
            <option value="">All statuses</option>
            @foreach (App\Enums\ClientStatus::cases() as $status)
                <option @selected(request('status') === $status->value)>{{ $status->value }}</option>
            @endforeach
        </select>
        <select name="source" class="form-select" aria-label="Source" data-auto-submit>
            <option value="">All sources</option>
            @foreach ($sources as $source)
                <option @selected(request('source') === $source)>{{ $source }}</option>
            @endforeach
        </select>
        @if ($isAdmin)
            <select name="owner" class="form-select" aria-label="Owner" data-auto-submit>
                <option value="">All owners</option>
                @foreach ($owners as $owner)
                    <option value="{{ $owner->id }}" @selected(request()->integer('owner') === $owner->id)>{{ $owner->name }}{{ $owner->is_active ? '' : ' (deactivated)' }}</option>
                @endforeach
            </select>
            @if ($deleted) <input type="hidden" name="deleted" value="1"> @endif
        @endif
        <input type="hidden" name="sort" value="{{ $sort }}">
        <input type="hidden" name="direction" value="{{ $direction }}">
        <button class="btn btn-outline-secondary">Search</button>
        @if ($filtered)
            <a class="btn btn-link px-1" href="{{ route('clients.index') }}">Clear</a>
        @endif
    </form>

    @foreach (['client_ids', 'owner_id'] as $field)
        @error($field) <div class="alert alert-danger" role="alert">{{ $message }}</div> @enderror
    @endforeach

    <div class="panel">
        <div class="panel-head">
            <span class="text-secondary num">{{ number_format($clients->total()) }} {{ str('client')->plural($clients->total()) }}</span>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                @if ($isAdmin && ! $deleted && $clients->isNotEmpty())
                    <form method="post" action="{{ route('clients.reassign') }}" id="reassign-form" class="d-flex gap-2 align-items-center" data-bulk hidden
                        data-confirm="Reassign the selected clients and their open deals?" data-confirm-action="Reassign">
                        @csrf
                        <span class="text-nowrap"><span data-bulk-count>0</span> selected</span>
                        <select name="owner_id" class="form-select form-select-sm" aria-label="New owner" required>
                            <option value="">New owner</option>
                            @foreach ($owners->where('is_active', true) as $owner)
                                <option value="{{ $owner->id }}">{{ $owner->name }}</option>
                            @endforeach
                        </select>
                        <button class="btn btn-sm btn-primary">Reassign</button>
                    </form>
                @endif
                @if ($isAdmin)
                    <a href="{{ route('clients.export', request()->query()) }}">Export to Excel</a>
                    <a href="{{ route('clients.index', $deleted ? [] : ['deleted' => 1]) }}">{{ $deleted ? 'Back to all clients' : 'Deleted clients' }}</a>
                @endif
            </div>
        </div>
        @if ($clients->isEmpty())
            <div class="empty">
                <i class="bi bi-person-lines-fill" aria-hidden="true"></i>
                @if ($filtered)
                    <strong>No clients found</strong>Try a shorter search, or clear the filters.
                @else
                    <strong>No clients yet</strong>Add your first client with the button at the top.
                @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="table client-table">
                    <thead>
                        <tr>
                            @if ($isAdmin && ! $deleted)
                                <th class="cell-check"><input type="checkbox" class="form-check-input" data-check-all aria-label="Select all on this page"></th>
                            @endif
                            @foreach ($columns as $key => $label)
                                @php $next = $sort === $key && $direction === 'asc' ? 'desc' : 'asc'; @endphp
                                <th @class(['cell-'.$key]) aria-sort="{{ $sort === $key ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                    <a href="{{ request()->fullUrlWithQuery(['sort' => $key, 'direction' => $next, 'page' => null]) }}">{{ $label }}@if ($sort === $key) <i class="bi bi-arrow-{{ $direction === 'asc' ? 'up' : 'down' }}" aria-hidden="true"></i>@endif</a>
                                </th>
                                @if ($key === 'company') <th class="cell-contact">Contact</th> @endif
                            @endforeach
                            @if ($isAdmin) <th class="cell-owner">Owner</th> @endif
                            @if ($deleted) <th><span class="visually-hidden">Actions</span></th> @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($clients as $client)
                            <tr>
                                @if ($isAdmin && ! $deleted)
                                    <td class="cell-check"><input type="checkbox" class="form-check-input" name="client_ids[]" value="{{ $client->id }}" form="reassign-form" data-check aria-label="Select {{ $client->name }}"></td>
                                @endif
                                <td class="cell-name fw-semibold">
                                    @if ($deleted) {{ $client->name }} @else <a href="{{ route('clients.show', $client) }}">{{ $client->name }}</a> @endif
                                </td>
                                <td class="cell-company">{{ $client->company }}</td>
                                <td class="cell-contact">
                                    @include('clients.contact-links')
                                    @if ($client->email) <div class="small text-secondary text-truncate">{{ $client->email }}</div> @endif
                                </td>
                                <td class="cell-city">{{ $client->city }}</td>
                                <td class="cell-status"><span class="tag tag-{{ $client->status->value }}">{{ $client->status->value }}</span></td>
                                <td class="cell-created_at num text-nowrap">{{ App\Support\Format::localDate($client->created_at) }}</td>
                                @if ($isAdmin) <td class="cell-owner">{{ $client->owner->name }}</td> @endif
                                @if ($deleted)
                                    <td class="text-end">
                                        <form method="post" action="{{ route('clients.restore', $client) }}">
                                            @csrf
                                            <button class="btn btn-sm btn-outline-secondary">Restore</button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    <div class="mt-3">{{ $clients->links() }}</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/clients.js') }}?v={{ filemtime(public_path('js/clients.js')) }}"></script>
@endpush
