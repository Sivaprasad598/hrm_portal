@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@php $url = fn ($t, $extra = []) => route('crm.settings.index', ['tab' => $t] + $extra); @endphp
<div class="content-wrapper" data-swap-links>
    <div class="crm-card">
        <div class="crm-card-head">
            <h5>{{ __('CRM Settings') }}</h5>
            <p>{{ __('Lists, service lines, numbering and approvers used by Leads, Tenders, Opportunities, Quotes and Purchase Orders.') }}</p>
        </div>
        <div class="px-4 pt-2">
            <div class="crm-tabs">
                @foreach ($tabs as $key => $label)
                    <a href="{{ $url($key) }}" class="{{ $tab === $key ? 'is-active' : '' }}">{{ __t($label) }}</a>
                @endforeach
                @if (Route::has('crm.templates.index'))
                    <a href="{{ route('crm.templates.index') }}">{{ __('Message templates') }}</a>
                @endif
                @if (Route::has('crm-ai.settings'))
                    <a href="{{ route('crm-ai.settings') }}">{{ __('AI helpers') }}</a>
                @endif
            </div>
        </div>
        <div class="crm-card-body pt-0">
            @include('crm::settings.' . $tab)
        </div>
    </div>
</div>
@endsection
