{{-- One lead on My Day: who, what is next, how fresh, and the one-click actions. --}}
@php
    use AppModules\CrmEngage\Services\Engage;
    use AppModules\CrmLeads\Services\Leads;
    [$band, $days] = Engage::band($touch, $l->created_at);
    $panel = route('crm.leads.show', $l->id);
    $back = urlencode(route('crm.my-day'));
    $nurture = $l->status === 'nurture' && $l->recheck_date && $l->recheck_date <= now(company()->timezone)->toDateString();
@endphp
<div class="eg-item {{ $kind === 'late' ? 'is-late' : (in_array($kind, ['wait', 'queue'], true) ? 'is-wait' : '') }}">
    <div class="eg-main">
        <a href="{{ $panel }}" class="eg-title openRightModal">{{ $l->company_name }}</a>
        <span class="crm-muted">{{ $l->number }} · {{ Leads::name($l) }}</span>
        <span class="ld-status ml-1" style="--c: {{ Leads::STATUSES[$l->status][1] }}">{{ Leads::STATUSES[$l->status][0] }}</span>
        @if ($l->rating)<span class="ld-rating ml-1" data-v="{{ $l->rating }}">{{ ucfirst($l->rating) }}</span>@endif
        <div class="crm-muted mt-1">
            @if (in_array($kind, ['wait', 'queue'], true))
                {{ $kind === 'queue' ? 'In the Sales Manager queue - assign a sales owner' : 'Handed to you' }}
                @if ($l->handoff_due_at) · answer by {{ \Carbon\Carbon::parse($l->handoff_due_at)->timezone(company()->timezone)->format('d M') }}@endif
            @elseif ($nurture)
                Nurture re-check due · {{ $l->nurture_reason ? ucfirst(str_replace('_', ' ', $l->nurture_reason)) : '' }}
            @else
                <b>{{ $l->next_action ?: 'Follow up' }}</b>
                @if ($l->next_action_date) · {{ \Carbon\Carbon::parse($l->next_action_date)->format(company()->date_format) }}@endif
            @endif
            · <span class="eg-age" data-v="{{ $band }}">{{ Engage::bandLabel($band, $days) }}</span>
        </div>
    </div>
    <div class="eg-acts">
        @if (in_array($kind, ['wait', 'queue'], true))
            <a href="{{ $panel }}" class="btn btn-primary btn-sm openRightModal">{{ $kind === 'queue' ? 'Assign' : 'Accept / reject' }}</a>
        @else
            <a href="{{ route('crm.contact', ['lead', $l->id]) }}" class="btn btn-outline-secondary btn-sm openRightModal" title="Call, WhatsApp or email"><i class="fa fa-phone-alt mr-1"></i>Contact</a>
            <a href="{{ route('crm.quick-log', ['lead', $l->id]) }}?back={{ $back }}" class="btn btn-outline-secondary btn-sm openRightModal" title="Log what happened and set the next step"><i class="fa fa-check mr-1"></i>Done</a>
            <button type="button" class="btn btn-outline-secondary btn-sm eg-snooze" data-id="{{ $l->id }}" title="Move to the next working day">Tomorrow</button>
            <button type="button" class="btn btn-outline-secondary btn-sm eg-snooze" data-id="{{ $l->id }}" data-pick="1" title="Pick a date"><i class="fa fa-calendar-alt"></i></button>
        @endif
    </div>
</div>
