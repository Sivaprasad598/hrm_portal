{{-- Suggested people for one piece of work (side panel, TeamController::suggest): free hours between its start and due date,
     on the project, done this type of work, in the type's Division. "Put on this work" adds them (no e-mail). --}}
@include('work-schedule.team-styles')
@php
    $fmt = company()->date_format;
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    $initials = fn ($name) => mb_strtoupper(collect(preg_split('/\s+/', trim((string) $name)))->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode(''));
    $people = $s['people'];
@endphp
<div class="row">
    <div class="col-sm-12">
        <div class="add-client bg-white rounded rc-form">
            <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('Suggested people') }}</h4>
            <div class="p-20">
                <div class="wt-need">
                    <b>{{ $task->heading }}</b><br>
                    {{ __(':from to :to', ['from' => $s['from']->translatedFormat($fmt), 'to' => $s['to']->translatedFormat($fmt)]) }}
                    · {{ $s['need'] ? __(':hours h of work left', ['hours' => $num($s['need'])]) : __('no hours estimated') }}
                    @if ($task->users->isNotEmpty())<br><span class="text-dark-grey">{{ __('On it now: :people', ['people' => $task->users->pluck('name')->implode(', ')]) }}</span>@endif
                </div>
                <p class="f-12 text-dark-grey">{{ __('Best first. Free hours count their shift roster, holidays, approved and pending leave and all their other open work.') }}</p>

                @forelse ($people as $i => $p)
                    <div class="wt-cand {{ $i === 0 && $p->score >= 50 ? 'is-best' : '' }}">
                        <div class="wt-cand-head">
                            <a href="{{ route('project-tracker.person', $p->id) }}" class="wt-person text-dark" target="_blank">
                                <span class="wt-av">{{ $initials($p->name) }}</span>
                                <span><b>{{ $p->name }}</b><small>{{ collect([$p->designation, $p->division])->filter()->implode(' · ') ?: '—' }}</small></span>
                            </a>
                            <span class="wt-score" title="{{ __('Fit out of 100') }}">{{ $p->score }}</span>
                        </div>
                        <div class="wt-why">
                            @if ($p->covers === true)
                                <span class="is-good">{{ __(':hours h free · covers it', ['hours' => $num($p->free)]) }}</span>
                            @elseif ($p->free > 0)
                                <span class="is-warn">{{ __(':hours h free', ['hours' => $num($p->free)]) }}</span>
                            @else
                                <span class="is-warn">{{ __('Fully booked') }}</span>
                            @endif
                            @if ($p->onProject)<span class="is-good">{{ __('On the project') }}</span>@endif
                            @if ($p->done)<span class="is-good">{{ __(':count done on :type work', ['count' => $p->done, 'type' => $s['typeName'] ?? '']) }}</span>@endif
                            @if ($p->inDivision)<span>{{ __('Same Division') }}</span>@endif
                            @if ($p->leave)<span>{{ __(':days days leave', ['days' => $num($p->leave)]) }}</span>@endif
                            @if ($p->pending)<span class="is-warn">{{ __(':days days leave pending', ['days' => $num($p->pending)]) }}</span>@endif
                        </div>
                        <div class="wt-bar"><i class="{{ $p->load > 110 ? 'is-bad' : ($p->load > 90 ? 'is-warn' : '') }}" style="width: {{ min(100, $p->load) }}%"></i></div>
                        <div class="wt-bar-k"><span>{{ __(':booked of :capacity h booked', ['booked' => $num($p->booked), 'capacity' => $num($p->capacity)]) }}</span>
                            @if ($canManage)
                                <a href="javascript:;" class="f-12 font-weight-bold wt-assign" data-user="{{ $p->id }}" data-name="{{ $p->name }}"><i class="fa fa-plus mr-1"></i>{{ __('Put on this work') }}</a>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="ws-empty"><i class="fa fa-user-clock d-block"></i>{{ __('No one with working hours in these dates.') }}</div>
                @endforelse
            </div>
            <x-form-actions>
                <x-forms.button-cancel id="wt-suggest-close" class="border-0">@lang('app.close')</x-forms.button-cancel>
            </x-form-actions>
        </div>
    </div>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        var back = @json(route('work-schedule.show', [$project->id, 'tab' => 'team']));
        $('#wt-suggest-close').on('click', function () { recruitClose(back); });
        $('.wt-assign').on('click', function () {
            var $a = $(this);
            Swal.fire({ title: @json(__('Put :name on this work?')).replace(':name', $a.data('name')), icon: 'question', showCancelButton: true,
                confirmButtonText: @json(__('Yes, add')), cancelButtonText: @json(__('Cancel')),
                customClass: { confirmButton: 'btn btn-primary mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false })
                .then(function (res) {
                    if (!res.isConfirmed) { return; }
                    $.easyAjax({ url: @json(route('work-schedule.assign', [$project->id, $task->id])), type: 'POST', blockUI: true,
                        data: { _token: '{{ csrf_token() }}', user_id: $a.data('user') },
                        success: function (r) {
                            if (r.status !== 'success') { return; }
                            if ($(RIGHT_MODAL).hasClass('in') && typeof closeTaskDetail === 'function') { closeTaskDetail(); PageSwap.reload(); } else { PageSwap.open(back); }
                        } });
                });
        });
    });
</script>
