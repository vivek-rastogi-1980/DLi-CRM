@extends('layouts.app')
@section('title', 'Dashboard')

@section('content')
    <div class="panel empty"><strong>Welcome, {{ auth()->user()->name }}</strong>Your numbers will appear here once deals are added.</div>
@endsection
