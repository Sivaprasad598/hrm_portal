{{-- Save a baseline (side panel, ScheduleController::baselineCreate): the plan as it stands now, kept to compare against. --}}
@php
    $fmt = company()->date_format;
    $dated = $t['tasks']->filter(fn ($x) => $x->due_date)->count();
@endphp
<div class="row">
    <div class="col-sm-12">
        <x-form id="ws-baseline-form" method="POST">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('Save a baseline') }}</h4>
                <div class="p-20">
                    <div class="rc-form-intro">{{ __('Keeps the plan of') }} <b>{{ $project->project_name }}</b> as it is now — the deadline
                        ({{ $project->deadline ? $project->deadline->translatedFormat($fmt) : 'none' }}), {{ __('and the dates, quantities and hours of its') }}
                        {{ $t['tasks']->count() }} {{ __('pieces of work') }} ({{ $dated }} {{ __('with a due date). The Gantt then shows it under each bar, and the') }}
                        Baselines tab what moved since. Saving one does not change anything in the plan.</div>
                    <x-forms.text fieldId="ws_baseline_name" :fieldLabel="__('Name')" fieldName="name" :fieldRequired="true"
                        :fieldValue="$count ? 'Re-plan ' . now()->format('d M Y') : 'Agreed plan'" :fieldPlaceholder="__('e.g. As agreed with the client')" />
                </div>
                <x-form-actions>
                    <x-forms.button-primary id="ws-baseline-save" class="mr-3" icon="check">{{ __('Save baseline') }}</x-forms.button-primary>
                    <x-forms.button-cancel id="ws-baseline-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        $('#ws-baseline-save').on('click', function () { recruitSubmit('ws-baseline-form', @json(route('work-schedule.baselines.store', $project->id)), 'ws-baseline-save'); });
        $('#ws-baseline-cancel').on('click', function () { recruitClose(@json(route('work-schedule.show', [$project->id, 'tab' => 'baselines']))); });
    });
</script>
