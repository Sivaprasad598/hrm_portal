{{-- Corrigenda (a new deadline moves the tender's deadline) and pre-bid queries with their answers. --}}
<div class="crm-section">{{ __('Corrigenda (:v1)', ['v1' => $corrigenda->count()]) }}</div>
<ul class="crm-timeline mb-2">
    @forelse ($corrigenda as $c)
        <li><span class="crm-dot"></span>
            <div class="crm-when">{{ \Carbon\Carbon::parse($c->issued_on)->translatedFormat('d M Y') }}{{ $c->number ? ' · No. ' . $c->number : '' }} · {{ $c->by_name }}</div>
            <div class="crm-what">{{ $c->summary }}</div>
            @if ($c->new_deadline_at)<span class="crm-next"><i class="fa fa-clock mr-1"></i>{{ __('Deadline :v1 →', ['v1' => \Carbon\Carbon::parse($c->old_deadline_at)->timezone($tz)->translatedFormat('d M, H:i')]) }} <b>{{ \Carbon\Carbon::parse($c->new_deadline_at)->timezone($tz)->translatedFormat('d M Y, H:i') }}</b></span>@endif
        </li>
    @empty
        <li class="crm-muted">{{ __('None.') }}</li>
    @endforelse
</ul>
@if ($canEdit)
    @if (Route::has('crm-ai.fill'))@include('crmai::fill', ['kind' => 'corrigendum', 'form' => '#tn-corr', 'ref' => $t->id])@endif
    <form id="tn-corr" class="crm-form row" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.tenders.corrigenda.store', $t->id) }}', {panel: '{{ $tabUrl('amendments') }}'})">
        @csrf
        <div class="col-md-3 form-group"><label>{{ __('Corrigendum no.') }}</label><input type="text" name="number" class="form-control" maxlength="60"></div>
        <div class="col-md-3 form-group"><label>{{ __('Issued on') }} <sup>*</sup></label><input type="date" name="issued_on" class="form-control" value="{{ now($tz)->toDateString() }}"></div>
        <div class="col-md-6 form-group"><label>{{ __('New deadline (if it changes)') }}</label><input type="datetime-local" name="new_deadline_at" class="form-control"></div>
        <div class="col-12 form-group"><label>{{ __('What changes') }} <sup>*</sup></label><input type="text" name="summary" class="form-control" maxlength="1000" placeholder="{{ __('e.g. Scope adds 12 km of storm drains; deadline extended') }}"></div>
        <div class="col-12 mb-3"><button class="btn btn-primary btn-sm">{{ __('Record corrigendum') }}</button></div>
    </form>
@endif

<div class="crm-section mt-3">{{ __('Pre-bid queries (:v1 · :v2 unanswered)', ['v1' => $queries->count(), 'v2' => $queries->whereNull('answer')->count()]) }}</div>
@forelse ($queries as $q)
    <div class="crm-card p-3 mb-2 f-13">
        <div><b>Q</b> ({{ \Carbon\Carbon::parse($q->asked_on)->translatedFormat('d M') }}): {{ $q->question }}</div>
        @if ($q->answer)<div class="mt-1 text-success"><b>A</b> ({{ \Carbon\Carbon::parse($q->answered_on)->translatedFormat('d M') }}): {{ $q->answer }}</div>
        @elseif ($canEdit)
            <form class="d-flex mt-2 tn-answer" style="gap: 8px" id="tn-ans-{{ $q->id }}" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.tenders.queries.save', $t->id) }}', {panel: '{{ $tabUrl('amendments') }}'})">
                @csrf<input type="hidden" name="id" value="{{ $q->id }}"><input type="hidden" name="question" value="{{ $q->question }}"><input type="hidden" name="asked_on" value="{{ $q->asked_on }}">
                <input type="text" name="answer" class="form-control" placeholder="{{ __('The authority\'s answer') }}"><button class="btn btn-secondary btn-sm">{{ __('Save answer') }}</button>
            </form>
        @else<div class="crm-muted mt-1">{{ __('Waiting for the answer.') }}</div>@endif
    </div>
@empty
    <p class="crm-muted">{{ __('No queries.') }}</p>
@endforelse
@if ($canEdit)
    @if (Route::has('crm-ai.queries'))@include('crmai::queries', ['t' => $t])@endif
    <form id="tn-query" class="crm-form row mt-2" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.tenders.queries.save', $t->id) }}', {panel: '{{ $tabUrl('amendments') }}'})">
        @csrf
        <div class="col-md-9 form-group"><label>{{ __('Query to the authority') }} <sup>*</sup></label><input type="text" name="question" class="form-control" maxlength="1000"></div>
        <div class="col-md-3 form-group"><label>{{ __('Asked on') }}</label><input type="date" name="asked_on" class="form-control" value="{{ now($tz)->toDateString() }}"></div>
        <div class="col-12"><button class="btn btn-primary btn-sm">{{ __('Add query') }}</button></div>
    </form>
@endif
