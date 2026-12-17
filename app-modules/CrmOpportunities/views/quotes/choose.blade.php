@include('crm::partials.styles')
{{-- Sales -> Quotes -> New quote (QuoteSendController@choose): which opportunity is it for; then the builder. --}}
<div class="crm-panel" id="qt-choose">
    <div class="crm-panel-head"><h4>{{ __('New quote') }}</h4></div>
    @if ($opportunities->isEmpty())
        <p class="crm-muted">{{ __('There is no open opportunity without a quote in preparation.') }}</p>
    @else
        <form class="crm-form" id="qt-choose-form">
            <div class="form-group">
                <label for="qt-choose-o">{{ __('Opportunity') }} <sup>*</sup></label>
                <select id="qt-choose-o" class="form-control select-picker" data-live-search="true" data-size="8" data-dropup-auto="false" title="--">
                    @foreach ($opportunities as $o)<option value="{{ $o->id }}" data-subtext="{{ $o->client_name }}">{{ $o->number }} · {{ \Illuminate\Support\Str::limit($o->name, 70) }}</option>@endforeach
                </select>
                <span class="crm-help">{{ __('The quote takes the client, the scope and the currency from it.') }}</span>
            </div>
            <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14" disabled>{{ __('Continue') }}<i class="fa fa-arrow-right ml-1"></i></button></div>
        </form>
    @endif
    @if ($canAdd)<p class="crm-muted mt-3 mb-0">{{ __('Not in the list?') }} <a href="{{ route('crm.opportunities.create') }}" class="qt-go">{{ __('New opportunity') }}</a></p>@endif
</div>
<script>
    $(function () {
        var go = function (url) { if ($(RIGHT_MODAL).hasClass('in')) { crmReloadPanel(url); } else { window.location.href = url; } };
        $('#qt-choose-o').selectpicker().on('changed.bs.select change', function () { $('#qt-choose-form [type=submit]').prop('disabled', !this.value); });
        $('#qt-choose-form').on('submit', function (e) { e.preventDefault(); var id = $('#qt-choose-o').val(); if (id) { go(@js(route('crm.quotes.create')) + '?opportunity=' + id); } });
        $('#qt-choose .qt-go').on('click', function (e) { e.preventDefault(); go(this.href); });
    });
</script>
