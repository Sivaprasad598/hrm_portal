{{-- The link after the form was sent, or when it no longer works --}}
@extends('recruitplus::careers.layout')
@section('title', $sent ? 'Thank you' : 'Link ended')
@section('description', 'Joining form')
@section('head')<meta name="robots" content="noindex, nofollow">@endsection
@section('content')
    <div class="card">
        @if ($sent)
            <h1>Thank you, we have your details</h1>
            <p class="muted" style="margin-bottom: 0">HR will check them. If something needs correcting, you will get an email with a new link.</p>
        @else
            <h1>This link no longer works</h1>
            <p class="muted" style="margin-bottom: 0">It has ended or was replaced by a newer one. Please use the latest email, or ask HR for a new link.</p>
        @endif
    </div>
@endsection
