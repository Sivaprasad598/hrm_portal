@extends('recruitplus::careers.layout')
@section('title', 'Position closed')
@section('description', 'This position is no longer open.')
@section('head')<meta name="robots" content="noindex">@endsection

@section('content')
    <div class="card">
        <h1>This position is no longer open</h1>
        <p class="muted">It may have been filled or closed.</p>
        <a class="btn" href="{{ route('careers.index') }}">See the open positions</a>
    </div>
@endsection
