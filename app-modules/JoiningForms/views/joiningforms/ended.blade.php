{{-- The link after the form was sent, or when it no longer works --}}
@extends('joiningforms::layout')
@section('title', $sent ? 'Thank you' : 'Link ended')
@section('head')
    <style>
        .done { max-width: 560px; margin: 72px auto 24px; padding: 44px 40px; text-align: center; }
        .done .mark { display: inline-flex; width: 72px; height: 72px; border-radius: 50%; align-items: center; justify-content: center; margin-bottom: 20px; background: #ecfdf3; color: var(--good); }
        .done .mark.off { background: var(--soft); color: var(--accent); }
        .done .mark .ic { width: 36px; height: 36px; }
        .done h1 { font-size: 24px; margin-bottom: 10px; }
        .done p { margin: 0; color: var(--mute); }
        @media (max-width: 600px) { .done { margin-top: 28px; padding: 32px 22px; } .done h1 { font-size: 21px; } }
    </style>
@endsection
@section('content')
    <div class="wide-wrap"><main class="card done">
        @if ($sent)
            <span class="mark">@include('joiningforms::icon', ['i' => 'declare'])</span>
            <h1>Thank you, we have your details</h1>
            <p>HR will check them. If something needs correcting, HR will give you a new link.</p>
        @else
            <span class="mark off">@include('joiningforms::icon', ['i' => 'ended'])</span>
            <h1>This link no longer works</h1>
            <p>It has ended or was replaced by a newer one. Please use the latest link you were given, or ask HR for a new one.</p>
        @endif
    </main></div>
@endsection
