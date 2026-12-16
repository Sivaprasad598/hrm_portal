@extends('layouts.app')

@section('content')
    @php
        $chosen = $setting->provider ?? 'openai';
        $models = ['openai' => \App\Services\Ai\ModelList::options('openai'), 'anthropic' => \App\Services\Ai\ModelList::options('anthropic')];
        $assistOn = class_exists(\AppModules\ArowanaAssist\Services\Assistant::class);
    @endphp
    <style>
        .ai-pick { cursor: pointer; }
        .ai-pick.is-on { border-color: var(--header_color, #1d82f5) !important; box-shadow: 0 0 0 1px var(--header_color, #1d82f5); }
    </style>

    <!-- SETTINGS START -->
    <div class="w-100 d-flex">

        @include('sections.setting-sidebar')

        <x-setting-card>

            <x-slot name="header">
                <div class="s-b-n-header" id="tabs">
                    <h2 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('AI Settings') }}</h2>
                </div>
            </x-slot>

            <div class="col-lg-12 col-md-12 w-100 p-4">

                {{-- The one switch that turns every AI feature on or off. It saves at once. --}}
                <div class="d-flex align-items-center justify-content-between flex-wrap border rounded p-3 mb-3"
                     id="ai-switch-card" style="background: {{ $setting->enabled ? '#f0fdf4' : '#f8fafc' }}">
                    <div class="mr-3">
                        <h5 class="f-16 f-w-500 mb-1">
                            {{ __('AI features are') }} <span id="ai-state">{{ $setting->enabled ? __('ON') : __('OFF') }}</span>
                        </h5>
                        <p class="f-13 text-dark-grey mb-0" id="ai-state-note">
                            @if ($setting->enabled)
                                {{ __('AI helpers') }}: <b>{{ $providers[$setting->provider] }}</b> · {{ $setting->modelFor($setting->provider) }}
                                @if ($assistOn)
                                    <br>{{ __('Arowana Assist') }}: <b>{{ $providers[$setting->assistProvider()] }}</b> · {{ $setting->assistModel() }}
                                @endif
                            @else
                                {{ __('Nothing is sent to an AI provider. The helpers work the plain way, without AI.') }}
                            @endif
                        </p>
                        @if ($setting->last_tested_at)
                            <p class="f-12 text-lightest mb-0 mt-1">{{ __('Last test :v1: :v2', ['v1' => $setting->last_tested_at->diffForHumans(), 'v2' => $setting->last_test_result]) }}</p>
                        @endif
                    </div>
                    <div class="custom-control custom-switch" style="transform: scale(1.4); transform-origin: right center;">
                        <input type="checkbox" class="custom-control-input" id="ai-enabled-switch" @checked($setting->enabled)>
                        <label class="custom-control-label" for="ai-enabled-switch"></label>
                    </div>
                </div>

                <p class="f-13 text-dark-grey mb-4">
                    {{ __('Choose who answers and which model. The text, photo or PDF given to an AI helper leaves this server for that request, under the provider\'s own data terms. Keys are stored encrypted and are never shown again after saving.') }}
                </p>

                {{-- not a <form>: the settings card is one already, and a browser drops a form inside a form --}}
                <div id="ai-settings-form">
                    <label class="f-14 text-dark-grey mb-2">{{ __('Provider') }}</label>
                    <div class="row">
                        @foreach ($providers as $value => $label)
                            <div class="col-md-4 mb-3">
                                <label class="ai-pick border rounded p-3 mb-0 w-100 h-100 {{ $chosen === $value ? 'is-on' : '' }}">
                                    <input type="radio" name="provider" value="{{ $value }}" class="mr-2" @checked($chosen === $value)>
                                    <span class="f-15 f-w-500">{{ $label }}</span>
                                    <span class="d-block f-12 mt-1 {{ $setting->maskedKey($value) ? 'text-success' : 'text-lightest' }}">
                                        {{ $setting->maskedKey($value) ? __('Key saved') : __('No key yet') }}
                                    </span>
                                </label>
                            </div>
                        @endforeach
                    </div>

                    @foreach ($providers as $value => $label)
                        <div class="ai-provider-block border rounded p-3 mb-3 {{ $chosen === $value ? '' : 'd-none' }}" data-provider="{{ $value }}">
                            <h5 class="f-15 f-w-500 mb-1">{{ $label }}</h5>
                            <p class="f-12 text-lightest mb-2">
                                @switch($value)
                                    @case('openai') {{ __('Key from platform.openai.com → API keys (starts with') }} <code>sk-</code>). @break
                                    @case('anthropic') {{ __('Key from console.anthropic.com → API keys (starts with') }} <code>sk-ant-</code>). @break
                                    @case('gemini') {{ __('Key from aistudio.google.com → Get API key.') }} @break
                                @endswitch
                            </p>
                            <div class="row">
                                <div class="col-lg-12 mb-3">
                                    <label class="f-14 text-dark-grey mb-1" for="{{ $value }}_key">{{ __('API key') }}</label>
                                    <input type="password" class="form-control height-35 f-14" autocomplete="new-password"
                                           id="{{ $value }}_key" name="{{ $value }}_key"
                                           placeholder="{{ $setting->maskedKey($value) ? __('Saved: :v1 — leave empty to keep', ['v1' => $setting->maskedKey($value)]) : __('Paste the API key') }}">
                                    @if ($setting->maskedKey($value))
                                        <div class="custom-control custom-checkbox mt-1">
                                            <input type="checkbox" class="custom-control-input" id="remove_{{ $value }}_key"
                                                   name="remove_{{ $value }}_key" value="1">
                                            <label class="custom-control-label f-12" for="remove_{{ $value }}_key">{{ __('Remove the saved key') }}</label>
                                        </div>
                                    @endif
                                </div>
                                @include('ai-settings.model-pick', ['name' => $value . '_model', 'title' => __('Model for the AI helpers'),
                                    'hint' => __('Fill from document, bills, resumes, notes, messages, briefs.'),
                                    'current' => $setting->modelFor($value), 'options' => $models[$value] ?? []])
                                @if ($assistOn && isset($models[$value]))
                                    @include('ai-settings.model-pick', ['name' => $value . '_assist_model', 'title' => __('Model for Arowana Assist'),
                                        'hint' => __('Questions about the whole company. A stronger model answers these better.'),
                                        'current' => $setting->assistModel($value), 'options' => $models[$value]])
                                @endif
                            </div>
                            @if ($value === 'gemini' && $assistOn)
                                <p class="f-12 text-lightest mb-2">{{ __('Arowana Assist does not run on Gemini: it keeps using Claude and its key.') }}</p>
                            @endif
                            @isset($models[$value])
                                <p class="f-12 text-lightest mb-2">{{ __('Prices are US dollars per million tokens (in = what is sent, out = the answer), December 2026. A cheap model can misread amounts: check the figures before saving.') }}</p>
                            @endisset
                            <button type="button" class="btn btn-outline-secondary ai-test" data-provider="{{ $value }}">
                                <i class="fa fa-plug mr-1"></i> {{ __('Test') }}
                            </button>
                        </div>
                    @endforeach

                    <div class="w-100 border-top-grey mt-3">
                        <x-setting-form-actions>
                            <x-forms.button-primary id="save-ai-settings" class="mr-3" icon="check">
                                @lang('app.save')
                            </x-forms.button-primary>
                        </x-setting-form-actions>
                    </div>
                </div>

                <div id="ai-test-result" class="mt-3"></div>

            </div>

        </x-setting-card>
    </div>
    <!-- SETTINGS END -->

@endsection

@push('scripts')
<script>
    function aiReload() { window.PageSwap ? PageSwap.reload() : window.location.reload(); }

    $('#ai-settings-form input[name=provider]').on('change', function () {
        var chosen = $(this).val();
        $('.ai-pick').each(function () { $(this).toggleClass('is-on', $(this).find('input').val() === chosen); });
        $('.ai-provider-block').each(function () { $(this).toggleClass('d-none', $(this).data('provider') !== chosen); });
    });

    // the list fills the model name; "Other" opens the box to type one
    $('.ai-model-list').on('change', function () {
        var box = $('#' + $(this).data('for'));
        var other = $(this).val() === 'other';
        box.toggleClass('d-none', !other);
        if (other) { box.val('').trigger('focus'); } else { box.val($(this).val()); }
    });

    $('#ai-enabled-switch').on('change', function () {
        var input = $(this);
        var on = input.is(':checked');

        $.easyAjax({
            url: "{{ route('ai-settings.toggle') }}",
            type: 'POST',
            data: { _token: '{{ csrf_token() }}', enabled: on ? 1 : 0 },
            success: function (response) {
                if (response.status === 'success') {
                    aiReload();
                } else {
                    input.prop('checked', !on);   // refused: no key for the provider
                }
            },
            error: function () { input.prop('checked', !on); }
        });
    });

    $('#save-ai-settings').on('click', function () {
        $.easyAjax({
            url: "{{ route('ai-settings.update') }}",
            container: '#ai-settings-form',
            type: 'POST',
            data: $('#ai-settings-form :input').serialize() + '&_token={{ csrf_token() }}',
            success: function (response) {
                if (response.status === 'success') {
                    aiReload();
                }
            }
        });
    });

    $('.ai-test').on('click', function () {
        var button = $(this);
        var provider = button.data('provider');
        var data = { _token: '{{ csrf_token() }}', provider: provider };
        data[provider + '_key'] = $('#' + provider + '_key').val();
        data[provider + '_model'] = $('#' + provider + '_model').val();
        data[provider + '_assist_model'] = $('#' + provider + '_assist_model').val() || '';

        button.prop('disabled', true);
        $('#ai-test-result').html('<p class="f-13 text-lightest">' + @json(__('Testing…')) + '</p>');

        $.easyAjax({
            url: "{{ route('ai-settings.test') }}",
            type: 'POST',
            data: data,
            success: function (response) {
                button.prop('disabled', false);
                $('#ai-test-result').html('<p class="f-13 ' + (response.status === 'success' ? 'text-success' : 'text-red') + '">'
                    + $('<div>').text(response.message || '').html() + '</p>');
            },
            error: function () {
                button.prop('disabled', false);
                $('#ai-test-result').html('');
            }
        });
    });
</script>
@endpush
