@extends('layouts.app')

{{-- One alert from the bell (sent on Admin -> Email Log), whole. --}}
@section('content')
@php
    $data = (array) $alert->data;
    $at = $alert->created_at->timezone(company()->timezone ?: 'Asia/Kolkata');
@endphp
<div class="content-wrapper" data-swap-links>
    <div class="bg-white rounded b-shadow-4 p-4" style="max-width: 760px">
        <div class="d-flex align-items-center mb-3" style="gap: 10px">
            <span class="d-inline-flex align-items-center justify-content-center rounded-circle" style="width: 38px; height: 38px; background: #fef3f2; color: #d92d20"><i class="fa fa-bell"></i></span>
            <div>
                <h4 class="mb-0 f-18 f-w-600">{{ $data['title'] ?? __('Alert') }}</h4>
                <div class="f-13 text-dark-grey">{{ __('From :v1', ['v1' => $data['by_name'] ?? __('System')]) }} · {{ $at->translatedFormat(company()->date_format) }} {{ $at->format('h:i A') }}</div>
            </div>
        </div>
        <div class="f-14" style="white-space: pre-wrap; line-height: 1.6">{{ $data['text'] ?? '' }}</div>
        <div class="mt-4"><a href="{{ route('all-notifications') }}" class="f-13">{{ __('All notifications') }}</a></div>
    </div>
</div>
@endsection
