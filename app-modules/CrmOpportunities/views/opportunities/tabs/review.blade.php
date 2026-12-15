{{-- The technical review (SRS 5.3): the reviewer records scope, effort, risks and the outcome. A quote is approved only after a feasible one. --}}
@php
    use AppModules\CrmOpportunities\Services\Opportunities;
    $r = $review;
    $hint = ['tekla' => 'Tekla: steel grade, design loads / standards, connection design responsibility, fabrication drawing and NC / DSTV output, erection sequence.',
        'revit' => 'Revit: BEP / LOD per element, model ownership, clash-detection scope, template and family standards, COBie / 4D / 5D needs.',
        'gis' => 'GIS: data security and handling, coordinate system, positional accuracy, survey method, data licensing.'][$o->service_line] ?? 'Line-specific notes (Tekla loads, Revit BEP / LOD, GIS data security).';
    $editable = $canReview && in_array($o->stage, ['discover', 'solve', 'propose', 'negotiate'], true);
@endphp
@if (!$r)
    <p class="crm-muted">{{ __('The review starts when the opportunity moves to Solve: the reviewer gets the task.:v1', ['v1' => $canReview ? ' ' . __('You can record it now.') : '']) }}</p>
@elseif ($r->status === 'done')
    <div class="op-banner {{ $r->outcome === 'not_feasible' ? 'is-rejected' : 'is-ok' }}"><i class="fa {{ $r->outcome === 'not_feasible' ? 'fa-times-circle' : 'fa-check-circle' }}"></i>
        <span><b>{{ __t(Opportunities::OUTCOMES[$r->outcome] ?? $r->outcome) }}</b> · {{ $r->reviewer_name }} · {{ \Carbon\Carbon::parse($r->reviewed_at)->timezone($tz)->translatedFormat('d M Y') }}{{ $r->man_hours ? ' · ' . rtrim(rtrim(number_format((float) $r->man_hours, 1), '0'), '.') . ' man-hours' : '' }}</span></div>
@else
    <div class="op-banner is-pending"><i class="fa fa-hourglass-half"></i><span>{{ __('Waiting for :v1.', ['v1' => $r->reviewer_name ?: 'the reviewer']) }}</span></div>
@endif
@if ($editable)
    <form id="op-review" class="crm-form" onsubmit="event.preventDefault(); opSubmit(this, '{{ route('crm.opportunities.review', $o->id) }}')">
        @csrf
        <div class="row">
            <div class="col-12 form-group"><label for="rv-scope">{{ __('Scope and deliverables') }} <sup>*</sup></label><textarea name="scope" id="rv-scope" class="form-control" rows="3">{{ $r->scope ?? $o->description }}</textarea></div>
            <div class="col-md-6 form-group"><label for="rv-input">{{ __('Input data received') }}</label><textarea name="input_data" id="rv-input" class="form-control" rows="2">{{ $r->input_data ?? '' }}</textarea></div>
            <div class="col-md-6 form-group"><label for="rv-acc">{{ __('Accuracy / LOD / level of detail') }}</label><input type="text" name="accuracy" id="rv-acc" class="form-control" maxlength="255" value="{{ $r->accuracy ?? '' }}">
                <label for="rv-soft" class="mt-2">{{ __('Software and version') }}</label><input type="text" name="software" id="rv-soft" class="form-control" maxlength="191" value="{{ $r->software ?? '' }}"></div>
            <div class="col-12 form-group"><label for="rv-line">{{ __('Line notes') }}</label><textarea name="line_notes" id="rv-line" class="form-control" rows="2" placeholder="{{ $hint }}">{{ $r->line_notes ?? '' }}</textarea></div>
            <div class="col-md-4 form-group"><label for="rv-hours">{{ __('Man-hours estimate') }} <sup>*</sup></label><input type="number" step="0.5" min="0" name="man_hours" id="rv-hours" class="form-control" value="{{ $r->man_hours ?? '' }}"></div>
            <div class="col-md-8 form-group"><label for="rv-cap">{{ __('Team capacity') }}</label><input type="text" name="capacity" id="rv-cap" class="form-control" maxlength="500" value="{{ $r->capacity ?? '' }}" placeholder="{{ __('Who is free, from when') }}"></div>
            <div class="col-md-4 form-group"><label class="d-flex align-items-center mt-4" style="gap: 8px"><input type="checkbox" name="outsourcing" value="1" id="rv-out" @checked($r->outsourcing ?? 0)> {{ __('Part is outsourced') }}</label></div>
            <div class="col-md-8 form-group" id="rv-out-row" @if (!($r->outsourcing ?? 0)) style="display: none" @endif><label for="rv-out-note">{{ __('What is outsourced') }} <sup>*</sup></label>
                <input type="text" name="outsourcing_note" id="rv-out-note" class="form-control" maxlength="500" value="{{ $r->outsourcing_note ?? '' }}"></div>
            <div class="col-md-6 form-group"><label for="rv-risks">{{ __('Risks') }}</label><textarea name="risks" id="rv-risks" class="form-control" rows="2">{{ $r->risks ?? '' }}</textarea></div>
            <div class="col-md-6 form-group"><label for="rv-ass">{{ __('Assumptions') }}</label><textarea name="assumptions" id="rv-ass" class="form-control" rows="2">{{ $r->assumptions ?? '' }}</textarea></div>
            <div class="col-md-6 form-group"><label for="rv-outcome">{{ __('Outcome') }} <sup>*</sup></label>
                <select name="outcome" id="rv-outcome" class="form-control"><option value="">{{ __('Choose') }}</option>
                    @foreach (Opportunities::OUTCOMES as $k => $v)<option value="{{ $k }}" @selected(($r->outcome ?? '') === $k)>{{ __t($v) }}</option>@endforeach</select></div>
            <div class="col-md-6 form-group" id="rv-cond-row" @if (($r->outcome ?? '') !== 'conditional') style="display: none" @endif><label for="rv-cond">{{ __('Conditions') }} <sup>*</sup></label>
                <textarea name="conditions" id="rv-cond" class="form-control" rows="2">{{ $r->conditions ?? '' }}</textarea></div>
        </div>
        <div class="crm-actions"><button type="submit" class="btn btn-primary">{{ __('Save the review') }}</button></div>
    </form>
    <script>
        $(function () {
            $('#rv-out').on('change', function () { $('#rv-out-row').toggle(this.checked); });
            $('#rv-outcome').on('change', function () { $('#rv-cond-row').toggle(this.value === 'conditional'); });
        });
    </script>
@elseif ($r && $r->status === 'done')
    {!! $kv(['Scope' => $r->scope, 'Input data' => $r->input_data, 'Accuracy / LOD' => $r->accuracy, 'Software' => $r->software, 'Line notes' => $r->line_notes,
        'Man-hours' => $r->man_hours, 'Capacity' => $r->capacity, 'Outsourcing' => $r->outsourcing ? ($r->outsourcing_note ?: 'Yes') : 'No',
        'Risks' => $r->risks, 'Assumptions' => $r->assumptions, 'Conditions' => $r->conditions]) !!}
@endif
