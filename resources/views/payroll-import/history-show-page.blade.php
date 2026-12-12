{{-- A payroll import opened on its own (not in the side panel): the same panel, as a page. --}}
@extends('layouts.app')

@section('content')
    <div class="content-wrapper" data-swap-links>
        <p class="mb-2"><a href="{{ route('payroll-import.history') }}" class="f-13"><i class="fa fa-arrow-left mr-1"></i> {{ __('Payroll Import History') }}</a></p>
        <div class="bg-white rounded b-shadow-4">
            @include('payroll-import.history-show')
        </div>
    </div>
@endsection
