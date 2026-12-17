@include('crm::partials.styles')
@include('crmopportunities::opportunities.styles')
@include('crmpurchaseorders::pos.styles')
@php
    use AppModules\CrmPurchaseOrders\Services\Handoff;
    use AppModules\CrmPurchaseOrders\Services\PurchaseOrders;
    use AppModules\Crm\Support\Options;
    $pr = $projectRow;
    $tz = company()->timezone;
    $self = route('crm.pos.handoff', $pr->id);
    $open = in_array($details->handoff_status, ['open', 'returned'], true);
    $missing = $items->where('done', false)->count();
@endphp
<div class="crm-panel" id="po-handoff">
    <div class="crm-panel-head">
        <h4>{{ $pr->project_short_code ?: '#' . $pr->id }} · {{ $pr->project_name }}</h4>
        <span class="op-stage" style="--c: {{ Handoff::STATUSES[$details->handoff_status][1] }}">{{ __t(Handoff::STATUSES[$details->handoff_status][0]) }}</span>
    </div>
    <div class="crm-muted mb-3">Project {{ ucfirst($pr->status) }} · PE {{ $details->pe_name ?: '--' }} · Priority {{ Options::show('project_priority', $details->priority) }}
        · <a href="{{ route('projects.show', $pr->id) }}">{{ __('Open the project') }}</a>
        @if (Route::has('crm.delivery.show')) · <a href="{{ route('crm.delivery.show', $pr->id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ __('Delivery') }}</a>@endif
        @foreach ($pos as $x) · <a href="{{ route('crm.pos.show', $x->id) }}" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ $x->number }}</a>@endforeach</div>

    @if ($details->handoff_status === 'accepted')
        <div class="op-banner is-ok"><i class="fa fa-check-circle"></i><span>{{ __('Accepted:v1; the project may move to In progress.', ['v1' => $details->handoff_accepted_at ? ' on ' . \Carbon\Carbon::parse($details->handoff_accepted_at)->timezone($tz)->translatedFormat('d M Y') : '']) }}</span></div>
    @elseif ($details->handoff_status === 'submitted')
        <div class="op-banner is-pending"><i class="fa fa-hourglass-half"></i><span>{{ __('With :v1 for acceptance since :v2.', ['v1' => $details->pe_name ?: __('the PE'), 'v2' => \Carbon\Carbon::parse($details->handoff_submitted_at)->timezone($tz)->translatedFormat('d M, H:i')]) }}</span></div>
    @elseif ($details->handoff_status === 'returned')
        <div class="op-banner is-rejected"><i class="fa fa-undo"></i><span>{{ __('Returned by the PE: :v1', ['v1' => $details->handoff_note]) }}</span></div>
    @else
        <div class="op-banner is-info"><i class="fa fa-info-circle"></i><span>{{ __('Tick each item as it is done, then send it to the PE. The project stays Not started until the PE accepts. :v1 of :v2 open.', ['v1' => $missing, 'v2' => $items->count()]) }}</span></div>
    @endif

    <div class="po-check"><ul>
        @foreach ($items as $i)
            <li>
                <span class="code">{{ $i->code }}</span>
                @if ($canTick && $open && !$i->auto)
                    <div class="custom-control custom-checkbox"><input type="checkbox" class="custom-control-input po-tick" id="po-t-{{ $i->item }}" data-item="{{ $i->item }}" @checked($i->done)>
                        <label class="custom-control-label" for="po-t-{{ $i->item }}"></label></div>
                @else
                    <i class="fa {{ $i->done ? 'fa-check-circle text-success' : 'fa-circle text-lightest' }}" style="padding-top: 3px"></i>
                @endif
                <div class="what">{{ $i->label }}
                    @if ($i->auto)<div class="who">{{ __('Set from the PO verification:v1.', ['v1' => $i->note ? ': ' . $i->note : '']) }}</div>
                    @elseif ($i->done)<div class="who">{{ $i->by_name ?: '--' }}{{ $i->done_at ? ' · ' . \Carbon\Carbon::parse($i->done_at)->timezone($tz)->translatedFormat('d M, H:i') : '' }}{{ $i->note ? ' · ' . $i->note : '' }}</div>@endif
                </div>
            </li>
        @endforeach
    </ul></div>

    <div class="d-flex flex-wrap mt-3" style="gap: 8px">
        @if ($canTick && $open)
            <button type="button" class="btn btn-primary btn-sm" @disabled($missing) onclick="opPost('{{ route('crm.pos.handoff.submit', $pr->id) }}')"><i class="fa fa-paper-plane mr-1"></i>{{ __('Send to the PE') }}</button>
        @endif
    </div>
    @if ($canDecide && $details->handoff_status === 'submitted')
        <div class="crm-card p-3 mt-3">
            <div class="crm-section mt-0">{{ __('Your answer (PE)') }}</div>
            <textarea id="po-hnote" class="form-control mb-2" rows="2" maxlength="500" placeholder="{{ __('Note (needed to return it: what is missing)') }}"></textarea>
            <div class="d-flex flex-wrap" style="gap: 8px">
                <button type="button" class="btn btn-success btn-sm" onclick="opPost('{{ route('crm.pos.handoff.decide', $pr->id) }}', { decision: 'accept', note: $('#po-hnote').val() })"><i class="fa fa-check mr-1"></i>{{ __('Accept') }}</button>
                <button type="button" class="btn btn-outline-danger btn-sm" onclick="opPost('{{ route('crm.pos.handoff.decide', $pr->id) }}', { decision: 'return', note: $('#po-hnote').val() })">{{ __('Return') }}</button>
            </div>
        </div>
    @endif

    @if ($history->count())
        <div class="crm-section mt-4">{{ __('History') }}</div>
        @include('crm::partials.history', ['history' => $history, 'labels' => []])
    @endif
</div>
<script>
    $(function () {
        @if (request()->ajax()) $(RIGHT_MODAL_TITLE).text(@json('Handoff · ' . ($pr->project_short_code ?: $pr->project_name))); @endif
        $('#po-handoff .po-tick').on('change', function () {
            opPost('{{ route('crm.pos.handoff.tick', $pr->id) }}', { item: $(this).data('item'), done: this.checked ? 1 : 0 });
        });
    });
</script>
