@extends('layouts.app')
@section('title', 'Add client')
@section('content-class', 'content-narrow')

@section('content')
    <form method="post" action="{{ route('clients.store') }}" class="panel panel-body" data-client-form>
        @csrf
        @include('clients.fields')
        <button class="btn btn-primary">Save client</button>
        <a class="btn btn-outline-secondary" href="{{ route('clients.index') }}">Cancel</a>
    </form>
@endsection
