@extends('layouts.app')
@section('title', 'Edit client')
@section('content-class', 'content-narrow')

@section('content')
    <form method="post" action="{{ route('clients.update', $client) }}" class="panel panel-body" data-client-form>
        @csrf
        @method('put')
        @include('clients.fields', ['client' => $client])
        <button class="btn btn-primary">Save changes</button>
        <a class="btn btn-outline-secondary" href="{{ route('clients.show', $client) }}">Cancel</a>
    </form>
@endsection
