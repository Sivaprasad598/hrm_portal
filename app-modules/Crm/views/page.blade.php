@extends('layouts.app')

{{-- A CRM side panel opened on its own (its link pasted in a new tab): the same view, as a page. --}}
@section('content')
    @include('crm::partials.styles')
    <div class="content-wrapper" data-swap-links>
        <div class="bg-white rounded b-shadow-4">
            @include($view)
        </div>
    </div>
@endsection
