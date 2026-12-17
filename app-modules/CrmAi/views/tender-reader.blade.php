{{-- Tender document reader on the tender's bid team tab (phase 5). Needs $t, $staffList, $tabUrl, $tz. --}}
@include('crmai::styles')
@php
    $caiWhy = \AppModules\CrmAi\Services\Ai::make()->why('reader');
    $rd = \AppModules\CrmAi\Services\TenderReader::last($t);
    $icon = ['met' => 'fa-check-circle text-success', 'not_met' => 'fa-times-circle text-danger', 'unclear' => 'fa-question-circle text-warning'];
@endphp
<div class="cai-box mb-3" id="cai-tread">
    <div class="cai-head">
        <i class="fa fa-magic cai-spark"></i>
        <b>{{ __('Read the tender document') }}</b>
        <span class="cai-mode {{ $caiWhy ? 'is-plain' : '' }}" title="{{ $caiWhy ? __($caiWhy) : '' }}">{{ $caiWhy ? __('Needs AI') : __('AI') }}</span>
        <a href="javascript:;" class="cai-link ml-auto cai-open">{{ $rd ? __('Read again') : __('Add the document') }}</a>
    </div>
    <div class="cai-body" @if ($rd) style="display: none" @endif>
        <textarea class="form-control cai-text" rows="3" placeholder="{{ __('Paste the eligibility, documents and dates from the tender') }}" @disabled($caiWhy)></textarea>
        <div class="cai-row">
            <input type="file" class="cai-file" accept=".pdf,.txt" @disabled($caiWhy)>
            @include('crmai::sample', ['sample' => 'tender'])
            <button type="button" class="btn btn-sm cai-btn cai-go ml-auto" @disabled($caiWhy)><i class="fa fa-magic mr-1"></i>{{ __('Read') }}</button>
        </div>
        @if ($caiWhy)<div class="crm-muted f-12 mt-1">{{ __($caiWhy) }}</div>@endif
    </div>
    @if ($rd)
        <div class="cai-read">
            @if ($rd['summary'])<p class="mb-2">{{ $rd['summary'] }}</p>@endif
            @if (!$rd['profile'])<p class="crm-muted f-12">{{ __('No company profile is saved (CRM Settings → AI helpers), so eligibility could not be checked.') }}</p>@endif
            @if ($rd['eligibility'])
                <div class="crm-section">{{ __('Eligibility') }}</div>
                @foreach ($rd['eligibility'] as $e)
                    <div class="cai-elig"><i class="fa {{ $icon[$e['state']] }}"></i><span><b>{{ $e['criterion'] }}</b><br><span class="crm-muted">{{ __t(\AppModules\CrmAi\Services\TenderReader::STATES[$e['state']]) }}: {{ $e['why'] }}</span></span></div>
                @endforeach
            @endif
            @if ($rd['dates'])
                <div class="crm-section">{{ __('Key dates') }}</div>
                @foreach ($rd['dates'] as $d)<div class="f-13">{{ $d['what'] }}: <b>{{ $d['date'] ? \Carbon\Carbon::parse($d['date'])->translatedFormat('d M Y') : '--' }}</b></div>@endforeach
            @endif
            @if ($rd['documents'])
                <div class="crm-section">{{ __('Documents to submit') }}</div>
                <form id="cai-tread-tasks" onsubmit="event.preventDefault()">
                    @foreach ($rd['documents'] as $i => $d)
                        <label class="d-flex align-items-start f-13 mb-1" style="gap: 8px"><input type="checkbox" name="docs[]" value="{{ $i }}" checked style="margin-top: 3px; flex-shrink: 0">
                            <span>{{ $d['name'] }}@if ($d['code']) <span class="crm-muted">· {{ \AppModules\Crm\Support\Options::show('tender_document', $d['code']) }}</span>@endif</span></label>
                    @endforeach
                    @if ($canEdit)
                        <div class="row mt-2">
                            <div class="col-md-5 form-group"><label>{{ __('Who prepares them') }}</label>
                                <select name="assignee_id" class="form-control">@foreach ($staffList as $s)<option value="{{ $s->id }}" @selected((int) $s->id === (int) ($t->bid_owner_id ?: user()->id))>{{ $s->name }}</option>@endforeach</select></div>
                            <div class="col-md-4 form-group"><label>{{ __('By') }}</label><input type="date" name="due_date" class="form-control" min="{{ now($tz)->toDateString() }}"></div>
                            <div class="col-md-3 form-group d-flex align-items-end"><button type="button" class="btn btn-primary btn-sm cai-make w-100">{{ __('Make bid tasks') }}</button></div>
                        </div>
                        <span class="crm-help">{{ __('Empty date: two days before the deadline. Documents that already have a task are left out.') }}</span>
                    @endif
                </form>
            @endif
            <div class="crm-muted f-12 mt-2">{{ __('Read on :v1. A suggestion: check it against the tender.', ['v1' => \Carbon\Carbon::parse($rd['read_at'])->timezone($tz)->translatedFormat('d M Y H:i')]) }}</div>
        </div>
    @endif
</div>
<style>
    .cai-read { padding: 8px 2px 2px; font-size: 13px; }
    .cai-elig { display: flex; gap: 8px; align-items: flex-start; margin-bottom: 6px; } .cai-elig .fa { margin-top: 3px; flex-shrink: 0; }
</style>
<script>
    $(function () {
        var $box = $('#cai-tread');
        $box.find('.cai-open').on('click', function () { $box.find('.cai-body').slideToggle(120); });
        $box.find('.cai-go').on('click', function () {
            var fd = new FormData(), file = $box.find('.cai-file')[0].files[0];
            fd.append('text', $box.find('.cai-text').val().replace(/</g, '‹').replace(/>/g, '›'));
            if (file) { fd.append('file', file); }
            caiPost(@json(route('crm-ai.tender.read', $t->id)), fd, function () { crmReloadPanel(@json($tabUrl('team'))); }, $(this));
        });
        $box.find('.cai-make').on('click', function () {
            var fd = new FormData($('#cai-tread-tasks')[0]);
            caiPost(@json(route('crm-ai.tender.tasks', $t->id)), fd, function (r) { Swal.fire({ icon: 'success', text: r.message, timer: 1800, showConfirmButton: false }); crmReloadPanel(@json($tabUrl('team'))); }, $(this));
        });
    });
</script>
