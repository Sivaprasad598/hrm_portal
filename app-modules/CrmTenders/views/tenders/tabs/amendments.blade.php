{{-- Corrigenda (a new deadline moves the tender's deadline) and pre-bid queries with their answers. --}}
<div class="crm-section">Corrigenda ({{ $corrigenda->count() }})</div>
<ul class="crm-timeline mb-2">
    @forelse ($corrigenda as $c)
        <li><span class="crm-dot"></span>
            <div class="crm-when">{{ \Carbon\Carbon::parse($c->issued_on)->format('d M Y') }}{{ $c->number ? ' · No. ' . $c->number : '' }} · {{ $c->by_name }}</div>
            <div class="crm-what">{{ $c->summary }}</div>
            @if ($c->new_deadline_at)<span class="crm-next"><i class="fa fa-clock mr-1"></i>Deadline {{ \Carbon\Carbon::parse($c->old_deadline_at)->timezone($tz)->format('d M, H:i') }} → <b>{{ \Carbon\Carbon::parse($c->new_deadline_at)->timezone($tz)->format('d M Y, H:i') }}</b></span>@endif
        </li>
    @empty
        <li class="crm-muted">None.</li>
    @endforelse
</ul>
@if ($canEdit)
    <form id="tn-corr" class="crm-form row" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.tenders.corrigenda.store', $t->id) }}', {panel: '{{ $tabUrl('amendments') }}'})">
        @csrf
        <div class="col-md-3 form-group"><label>Corrigendum no.</label><input type="text" name="number" class="form-control" maxlength="60"></div>
        <div class="col-md-3 form-group"><label>Issued on <sup>*</sup></label><input type="date" name="issued_on" class="form-control" value="{{ now($tz)->toDateString() }}"></div>
        <div class="col-md-6 form-group"><label>New deadline (if it changes)</label><input type="datetime-local" name="new_deadline_at" class="form-control"></div>
        <div class="col-12 form-group"><label>What changes <sup>*</sup></label><input type="text" name="summary" class="form-control" maxlength="1000" placeholder="e.g. Scope adds 12 km of storm drains; deadline extended"></div>
        <div class="col-12 mb-3"><button class="btn btn-primary btn-sm">Record corrigendum</button></div>
    </form>
@endif

<div class="crm-section mt-3">Pre-bid queries ({{ $queries->count() }} · {{ $queries->whereNull('answer')->count() }} unanswered)</div>
@forelse ($queries as $q)
    <div class="crm-card p-3 mb-2 f-13">
        <div><b>Q</b> ({{ \Carbon\Carbon::parse($q->asked_on)->format('d M') }}): {{ $q->question }}</div>
        @if ($q->answer)<div class="mt-1 text-success"><b>A</b> ({{ \Carbon\Carbon::parse($q->answered_on)->format('d M') }}): {{ $q->answer }}</div>
        @elseif ($canEdit)
            <form class="d-flex mt-2 tn-answer" style="gap: 8px" id="tn-ans-{{ $q->id }}" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.tenders.queries.save', $t->id) }}', {panel: '{{ $tabUrl('amendments') }}'})">
                @csrf<input type="hidden" name="id" value="{{ $q->id }}"><input type="hidden" name="question" value="{{ $q->question }}"><input type="hidden" name="asked_on" value="{{ $q->asked_on }}">
                <input type="text" name="answer" class="form-control" placeholder="The authority's answer"><button class="btn btn-secondary btn-sm">Save answer</button>
            </form>
        @else<div class="crm-muted mt-1">Waiting for the answer.</div>@endif
    </div>
@empty
    <p class="crm-muted">No queries.</p>
@endforelse
@if ($canEdit)
    <form id="tn-query" class="crm-form row mt-2" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.tenders.queries.save', $t->id) }}', {panel: '{{ $tabUrl('amendments') }}'})">
        @csrf
        <div class="col-md-9 form-group"><label>Query to the authority <sup>*</sup></label><input type="text" name="question" class="form-control" maxlength="1000"></div>
        <div class="col-md-3 form-group"><label>Asked on</label><input type="date" name="asked_on" class="form-control" value="{{ now($tz)->toDateString() }}"></div>
        <div class="col-12"><button class="btn btn-primary btn-sm">Add query</button></div>
    </form>
@endif
