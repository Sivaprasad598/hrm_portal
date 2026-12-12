@extends('layouts.app')

{{-- Dashboard -> Arowana Assist (AssistController::index): the chat on its own page. --}}
@section('content')
<div class="content-wrapper" data-swap-links>
    <div class="aa-page-wrap">
        @include('arowanaassist::chat', ['aaMode' => 'page', 'aaChats' => $chats, 'aaNotReady' => $notReady])
    </div>
</div>
<style>
    .aa-page-wrap { max-width: 980px; margin: 0 auto; }
</style>
@endsection
