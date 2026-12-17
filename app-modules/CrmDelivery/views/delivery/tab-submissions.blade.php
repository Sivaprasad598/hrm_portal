{{-- The submissions log: log one, then each with the client's answer. --}}
@php
    use AppModules\CrmDelivery\Services\Submissions;
    $today = now(company()->timezone)->toDateString();
    $exts = collect(\AppModules\Crm\Services\Files::EXTENSIONS)->map(fn ($e) => '.' . $e)->implode(',');
@endphp
@if ($canEdit && $status !== 'handoff')
    <form id="dl-submit" class="crm-form crm-card p-3 mb-4" enctype="multipart/form-data" onsubmit="event.preventDefault(); dlSubmit(this, '{{ route('crm.delivery.submit', $p->id) }}')">
        @csrf
        <div class="row">
            <div class="col-md-4 col-12 form-group"><label>{{ __('Submission') }} <sup>*</sup></label>
                <select name="type" class="form-control select-picker" data-dropup-auto="false">@foreach (Submissions::TYPES as $k => $v)<option value="{{ $k }}">{{ __t($v) }}</option>@endforeach</select></div>
            <div class="col-md-4 col-6 form-group"><label>{{ __('Revision no.') }}</label><input type="text" name="revision" class="form-control" maxlength="20" placeholder="R{{ $revisions + 1 }}"></div>
            <div class="col-md-4 col-6 form-group"><label>{{ __('Date') }} <sup>*</sup></label><input type="date" name="submitted_on" class="form-control" value="{{ $today }}" max="{{ $today }}"></div>
            <div class="col-md-6 col-12 form-group"><label>{{ __('Transmittal (link or number)') }}</label><input type="text" name="transmittal" class="form-control" maxlength="500"></div>
            <div class="col-md-6 col-12 form-group"><label>{{ __('Files') }}</label><input type="file" name="files[]" multiple class="form-control" style="padding-top: 7px" accept="{{ $exts }}"></div>
            @if ($delayed && !$p->delay_reason)<div class="col-12 form-group"><label>{{ __('Reason of the delay') }} <sup>*</sup></label><textarea name="delay_reason" class="form-control" rows="2" maxlength="1000"></textarea></div>@endif
            <div class="col-12 form-group"><label>{{ __('Note') }}</label><input type="text" name="note" class="form-control" maxlength="1000"></div>
        </div>
        <div class="crm-actions align-items-center"><button type="submit" class="btn btn-primary rounded f-14">{{ __('Log submission') }}</button>
            @if ($cycles !== null)<span class="crm-muted">{{ __('Revisions: :v1 of :v2 included', ['v1' => $revisions, 'v2' => $cycles]) }}</span>@endif</div>
    </form>
@endif

@forelse ($submissions as $s)
    <div class="dl-item">
        <div class="dl-item-head"><b>{{ __t(Submissions::TYPES[$s->type]) }}{{ $s->revision ? ' · ' . $s->revision : '' }}</b><span class="crm-muted">{{ $d($s->submitted_on) }} · {{ $s->by_name ?: '--' }}</span>
            @if ($s->response)<span class="op-stage" style="--c: {{ Submissions::RESPONSES[$s->response][1] }}">{{ __t(Submissions::RESPONSES[$s->response][0]) }}</span>@else<span class="op-stage" style="--c: #667085">{{ __('Waiting for the client') }}</span>@endif
            @if ($canEdit)<span class="ml-auto d-flex" style="gap: 12px"><a href="#" onclick="event.preventDefault(); dlOpen('dl-r-{{ $s->id }}')">{{ $s->response ? __('Change answer') : __('Client answered') }}</a>
                <a href="#" class="text-danger" title="{{ __('Remove') }}" onclick="event.preventDefault(); crmDelete('{{ route('crm.delivery.submission.destroy', [$p->id, $s->id]) }}', @js(__('Remove this submission?')), '{{ $tabUrl('submissions') }}')"><i class="fa fa-trash-alt"></i></a></span>@endif
        </div>
        @if ($s->transmittal)<div class="f-13 mt-1">{{ __('Transmittal') }}:
            @if (preg_match('#^https?://#i', $s->transmittal))<a href="{{ $s->transmittal }}" target="_blank" rel="noopener noreferrer">{{ \Illuminate\Support\Str::limit($s->transmittal, 80) }}</a>@else{{ $s->transmittal }}@endif</div>@endif
        @if ($s->files->count() && $canSeeFiles)<div class="f-13 mt-1">@foreach ($s->files as $f)<a href="{{ route('crm.files.download', $f->id) }}" class="no-swap mr-3" download><i class="fa fa-file-alt mr-1"></i>{{ $f->name }}</a>@endforeach</div>@endif
        @if ($s->note)<div class="f-13 mt-1">{{ $s->note }}</div>@endif
        @if ($s->response)<div class="crm-muted mt-1">{{ __('Answered :v1', ['v1' => $d($s->response_date)]) }}{{ $s->response_note ? ': ' . $s->response_note : '' }}</div>@endif
        @if ($canEdit)
            <form id="dl-r-{{ $s->id }}" class="crm-form dl-inline dl-part" style="display: none" onsubmit="event.preventDefault(); dlSubmit(this, '{{ route('crm.delivery.respond', [$p->id, $s->id]) }}')">
                @csrf
                <div class="row">
                    <div class="col-md-4 col-12 form-group"><label>{{ __('Client answer') }} <sup>*</sup></label><select name="response" class="form-control select-picker" data-dropup-auto="false">
                        @foreach (Submissions::RESPONSES as $k => [$label])<option value="{{ $k }}" @selected($s->response === $k)>{{ __t($label) }}</option>@endforeach</select></div>
                    <div class="col-md-3 col-12 form-group"><label>{{ __('Date') }} <sup>*</sup></label><input type="date" name="response_date" class="form-control" max="{{ $today }}" value="{{ $s->response_date ?: $today }}"></div>
                    <div class="col-md-5 col-12 form-group"><label>{{ __('Comments') }}</label><input type="text" name="response_note" class="form-control" maxlength="1000" value="{{ $s->response_note }}"></div>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">{{ __('Save') }}</button>
            </form>
        @endif
    </div>
@empty
    <x-cards.no-record icon="paper-plane" message="{{ __('Nothing submitted yet.') }}" />
@endforelse
