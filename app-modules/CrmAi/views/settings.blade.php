@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmai::styles')
{{-- CRM Settings -> AI helpers: which helpers may use AI, each person's daily limit, and the last 30 days of use. --}}
<div class="content-wrapper" data-swap-links>
    <div class="crm-card">
        <div class="crm-card-head d-flex flex-wrap align-items-center" style="gap: 10px">
            <div class="mr-auto">
                <h5><i class="fa fa-magic cai-spark mr-1"></i>{{ __('AI helpers') }}</h5>
                <p>{{ __('AI fills forms, tidies notes, writes messages and briefs. People always check before anything is saved or sent. Without AI each helper still works the plain way.') }}</p>
            </div>
            <a href="{{ route('crm.settings.index') }}" class="btn btn-secondary rounded f-14"><i class="fa fa-arrow-left mr-1"></i>{{ __('CRM Settings') }}</a>
        </div>
        <div class="crm-card-body">
            <div class="crm-note mb-3">
                @if ($ready)
                    <i class="fa fa-info-circle mr-1"></i>{{ __($ready) }}
                @else
                    <i class="fa fa-check-circle text-success mr-1"></i>{{ __('AI is on') }}: <b>{{ ucfirst($aiSetting->provider) }}</b> · {{ $aiSetting->modelFor($aiSetting->provider) }}
                @endif
                @if (Route::has('ai-settings.index'))
                    <a href="{{ route('ai-settings.index') }}" class="ml-2">{{ __('AI Settings') }}</a>
                @endif
            </div>

            <form id="cai-settings" class="crm-form" onsubmit="event.preventDefault(); caiSaveSettings(this)">
                @csrf
                <div class="table-responsive">
                    <table class="crm-table">
                        <thead><tr><th>{{ __('Helper') }}</th><th>{{ __('Use AI') }}</th><th class="text-right">{{ __('Uses (30 days)') }}</th><th class="text-right">{{ __('Failed') }}</th><th class="text-right">{{ __('Tokens') }}</th></tr></thead>
                        <tbody>
                            @foreach (\AppModules\CrmAi\Services\Ai::HELPERS as $k => [$label, $desc])
                                @php $u = $byHelper[$k] ?? null; @endphp
                                <tr>
                                    <td><b>{{ __($label) }}</b><div class="crm-muted f-12">{{ __($desc) }}</div></td>
                                    <td>
                                        <div class="custom-control custom-switch">
                                            <input type="checkbox" class="custom-control-input" id="cai-on-{{ $k }}" name="on_{{ $k }}" value="1" @checked($on[$k])>
                                            <label class="custom-control-label" for="cai-on-{{ $k }}"></label>
                                        </div>
                                    </td>
                                    <td class="text-right">{{ $u->n ?? 0 }}</td>
                                    <td class="text-right">{{ $u->failed ?? 0 }}</td>
                                    <td class="text-right text-nowrap">{{ $u ? number_format((int) $u->tin + (int) $u->tout) : 0 }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="row mt-3">
                    <div class="col-md-4 form-group">
                        <label for="cai-limit">{{ __('AI uses per person per day') }}</label>
                        <input type="number" min="0" max="1000" class="form-control" id="cai-limit" name="daily_limit" value="{{ $limit }}">
                        <small class="crm-muted">{{ __('After this the helpers work without AI until tomorrow. 0 = no AI.') }}</small>
                    </div>
                </div>
                <div class="crm-actions">
                    <button type="submit" class="btn btn-primary"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button>
                </div>
            </form>

            <div class="row mt-4">
                <div class="col-md-6">
                    <h6 class="f-14 f-w-500">{{ __('Most use (30 days)') }}</h6>
                    @forelse ($byPerson as $p)
                        <div class="d-flex justify-content-between border-bottom py-1 f-13"><span>{{ $p->name ?: '--' }}</span><b>{{ $p->n }}</b></div>
                    @empty
                        <p class="crm-muted f-13">{{ __('No AI use yet.') }}</p>
                    @endforelse
                </div>
                <div class="col-md-6">
                    <h6 class="f-14 f-w-500">{{ __('Last problems') }}</h6>
                    @forelse ($aiErrors as $e)
                        <div class="border-bottom py-1 f-13"><span class="crm-muted">{{ \Carbon\Carbon::parse($e->created_at)->timezone(company()->timezone)->format(company()->date_format . ' H:i') }} · {{ $e->helper }}</span><br>{{ $e->error }}</div>
                    @empty
                        <p class="crm-muted f-13">{{ __('None.') }}</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
<script>
    window.caiSaveSettings = function (form) {
        $.easyAjax({ url: @json(route('crm-ai.settings.save')), container: '#cai-settings', type: 'POST', blockUI: true, disableButton: true,
            buttonSelector: '#cai-settings [type="submit"]', data: $(form).serialize() });
    };
</script>
@endsection
