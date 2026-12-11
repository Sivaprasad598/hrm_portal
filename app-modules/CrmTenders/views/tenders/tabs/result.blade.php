{{-- The result: every bidder, the price they quoted, technical status and rank (L1 = lowest qualified); our gap to L1. --}}
@if ($l1['l1'])
    <div class="tn-banner {{ $l1['us'] && $l1['us']->rank === 1 ? 'is-approved' : 'is-pending' }}">
        <i class="fa fa-trophy"></i>
        <span>L1: <b>{{ $l1['l1']->bidder }}</b> at {{ number_format((float) $l1['l1']->quoted_amount, 2) }}
            @if ($l1['us']) · we are <b>{{ $l1['us']->rank ? 'L' . $l1['us']->rank : 'not ranked' }}</b>
                @if ($l1['gap_pct'] !== null && $l1['gap_pct'] > 0) · <b>{{ $l1['gap_pct'] }}%</b> above L1 @endif @endif</span>
    </div>
@endif
<div class="table-responsive mb-3">
    <table class="crm-table">
        <thead><tr><th>Rank</th><th>Bidder</th><th>Technical</th><th class="text-right">Quoted</th><th>Remarks</th><th></th></tr></thead>
        <tbody>
            @forelse ($bidders as $b)
                <tr class="{{ $b->is_us ? 'f-w-500' : '' }}" style="{{ $b->is_us ? 'background: #fff7f4' : '' }}">
                    <td>{{ $b->rank ? 'L' . $b->rank : '--' }}</td><td>{{ $b->bidder }}{{ $b->is_us ? ' (us)' : '' }}</td>
                    <td>{{ $b->technical ? ucfirst($b->technical) : '--' }}</td>
                    <td class="text-right">{{ $b->quoted_amount !== null ? number_format((float) $b->quoted_amount, 2) : '--' }}</td><td class="crm-muted">{{ $b->remarks }}</td>
                    <td class="text-right">@if ($canEdit)<a href="#" class="crm-muted" onclick="event.preventDefault(); crmDelete('{{ route('crm.tenders.bidders.destroy', [$t->id, $b->id]) }}', 'Remove this bidder.', '{{ $tabUrl('result') }}')"><i class="fa fa-times"></i></a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center crm-muted py-3">After the bids are opened, list every bidder and their price: it builds the price history for the next bids.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@if ($canEdit)
    <form id="tn-bidder" class="crm-form row" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.tenders.bidders.save', $t->id) }}', {panel: '{{ $tabUrl('result') }}'})">
        @csrf
        <div class="col-md-4 form-group"><label>Bidder</label><input type="text" name="bidder" class="form-control" maxlength="191"></div>
        <div class="col-md-3 form-group"><label>Quoted amount</label><input type="text" name="quoted_amount" class="form-control"></div>
        <div class="col-md-2 form-group"><label>Technical</label><select name="technical" class="form-control"><option value="">--</option><option value="qualified">Qualified</option><option value="disqualified">Disqualified</option></select></div>
        <div class="col-md-3 form-group"><label class="d-flex align-items-center mt-4" style="gap: 6px"><input type="checkbox" name="is_us" value="1"> This is our bid</label></div>
        <div class="col-md-9 form-group"><label>Remarks</label><input type="text" name="remarks" class="form-control" maxlength="255"></div>
        <div class="col-md-3 form-group d-flex align-items-end"><button class="btn btn-primary btn-sm">Add bidder</button></div>
    </form>
@endif
