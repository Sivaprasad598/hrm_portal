@extends('recruitplus::careers.layout')
@section('title', $sent ? 'Thank you' : 'Link ended')
@section('description', 'Candidate details form')
@section('head')<meta name="robots" content="noindex, nofollow">@endsection

@section('content')
    <div class="card" role="status">
        @if ($sent)
            <h1>Thank you</h1>
            <p class="muted">We have received your details and your resume. If your profile fits, our HR team will contact you. You can close this page.</p>
        @else
            <h1>This link no longer works</h1>
            <p class="muted">It may have expired, or a newer one was sent to you. Please use the latest email, or reply to it and ask for a new link.</p>
        @endif
    </div>
@endsection
