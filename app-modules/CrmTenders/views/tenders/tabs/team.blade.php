{{-- Bid team tasks: who prepares what, by when; done ticks the document on the checklist. --}}
@php use AppModules\Crm\Support\Options; @endphp
@if (Route::has('crm-ai.tender.read'))@include('crmai::tender-reader', ['t' => $t])@endif
@forelse ($tasks as $k)
    @php $late = $k->status !== 'done' && $k->due_date && $k->due_date < now($tz)->toDateString(); @endphp
    <div class="d-flex flex-wrap align-items-center mb-2 f-13" style="gap: 10px">
        @if ($canEdit || (int) $k->assignee_id === (int) user()->id)
            <input type="checkbox" class="tn-task" data-url="{{ route('crm.tenders.tasks.toggle', [$t->id, $k->id]) }}" @checked($k->status === 'done')>
        @else
            <i class="fa {{ $k->status === 'done' ? 'fa-check-circle text-success' : 'fa-circle text-lightest' }}"></i>
        @endif
        <span class="{{ $k->status === 'done' ? 'text-lightest' : '' }}" style="{{ $k->status === 'done' ? 'text-decoration: line-through' : '' }}">{{ $k->title }}</span>
        <span class="crm-muted">· {{ $k->assignee_name ?: '--' }}</span>
        @if ($k->due_date)<span class="{{ $late ? 'text-danger f-w-500' : 'crm-muted' }}">· by {{ \Carbon\Carbon::parse($k->due_date)->translatedFormat('d M') }}{{ $late ? ' (' . __('late') . ')' : '' }}</span>@endif
        @if ($canEdit)<a href="#" class="crm-muted ml-auto" onclick="event.preventDefault(); crmDelete('{{ route('crm.tenders.tasks.destroy', [$t->id, $k->id]) }}', '{{ __('Remove this task.') }}', '{{ $tabUrl('team') }}')"><i class="fa fa-times"></i></a>@endif
    </div>
@empty
    <p class="crm-muted">{{ __('No tasks yet. Give each document to someone with a date; they see it on their My Day.') }}</p>
@endforelse
@if ($canEdit)
    <form id="tn-task" class="crm-form row mt-3" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.tenders.tasks.store', $t->id) }}', {panel: '{{ $tabUrl('team') }}'})">
        @csrf
        <div class="col-md-4 form-group"><label>{{ __('Document') }}</label>
            <select name="document" class="form-control"><option value="">-- {{ __('other task') }} --</option>
                @foreach (Options::choices('tender_document') as $dk => $dv)<option value="{{ $dk }}">{{ $dv }}</option>@endforeach</select></div>
        <div class="col-md-4 form-group"><label>{{ __('Task') }}</label><input type="text" name="title" class="form-control" maxlength="191" placeholder="{{ __('Empty = Prepare: the document') }}"></div>
        <div class="col-md-2 form-group"><label>{{ __('Who') }} <sup>*</sup></label>
            <select name="assignee_id" class="form-control"><option value="">--</option>@foreach ($staffList as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
        <div class="col-md-2 form-group"><label>{{ __('By') }}</label><input type="date" name="due_date" class="form-control" min="{{ now($tz)->toDateString() }}"></div>
        <div class="col-12"><button class="btn btn-primary btn-sm">{{ __('Add task') }}</button></div>
    </form>
@endif
<script>
    $(function () {
        $('.tn-task').on('change', function () {
            $.easyAjax({ url: $(this).data('url'), type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}' },
                success: function (r) { if (r.status === 'success') { crmReloadPanel('{{ $tabUrl('team') }}'); } } });
        });
    });
</script>
