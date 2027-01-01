{{-- Settings > Branch Attendance > HR branch access (side panel). --}}
<div class="row">
    <div class="col-sm-12">
        <x-form id="branch-hr-form" method="POST">
            <div class="add-client bg-white rounded rc-form">
                <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('HR branch access') }}</h4>
                <div class="p-20">
                    <div class="rc-form-intro">{{ __('Tick the branches each HR person looks after. Nothing ticked = every branch. A limited person sees only those branches in the employee, attendance, leave and regularisation lists, and approves only their leaves.') }}</div>
                    @forelse ($people as $p)
                        @php $mine = $access[$p->id] ?? []; @endphp
                        <div class="border-bottom-grey pb-2 mb-3">
                            <div class="f-14 f-w-500 mb-1">{{ $p->name }}
                                <span class="text-lightest f-13 font-weight-normal">· {{ $mine ? __(':v1 branches', ['v1' => count($mine)]) : __('Every branch') }}</span></div>
                            @foreach ($branches as $b)
                                <label class="mr-3 mb-1 f-13"><input type="checkbox" name="access[{{ $p->id }}][]" value="{{ $b->id }}" @checked(in_array((int) $b->id, $mine, true))> {{ $b->branch_name }}</label>
                            @endforeach
                        </div>
                    @empty
                        <x-cards.no-record icon="user" message="{{ __('No one has the HR role yet.') }}" />
                    @endforelse
                </div>
                <x-form-actions>
                    <x-forms.button-primary id="branch-hr-save" class="mr-3" icon="check">@lang('app.save')</x-forms.button-primary>
                    <x-forms.button-cancel id="branch-hr-cancel" class="border-0">@lang('app.cancel')</x-forms.button-cancel>
                </x-form-actions>
            </div>
        </x-form>
    </div>
</div>
@include('recruitment.partials.submit-js')
<script>
    $(function () {
        $('#branch-hr-save').on('click', function () { recruitSubmit('branch-hr-form', @json(route('branch-attendance.hr.save')), 'branch-hr-save'); });
        $('#branch-hr-cancel').on('click', function () { recruitClose(@json(route('branch-attendance.index'))); });
    });
</script>
