{{-- Change orders: the form (new or a draft), then each with its next step. --}}
@php
    use AppModules\CrmDelivery\Services\ChangeOrders;
    use AppModules\CrmDelivery\Services\Delivery;
    $c = $editCor && $editCor->status === 'draft' ? $editCor : null;
    $today = now(company()->timezone)->toDateString();
    $by = $c ? ($c->requested_contact_id ? 'c' . $c->requested_contact_id : 'u' . $c->requested_user_id) : '';
    $open = $c || $newCor;
@endphp
@if ($canEdit)
    @if (!$open)<button type="button" class="btn btn-primary btn-sm mb-3" onclick="dlOpen('dl-cor')"><i class="fa fa-plus mr-1"></i>{{ __('New change order') }}</button>
        @if ($p->opportunity_id)<a href="{{ route('crm.opportunities.create', ['parent' => $p->opportunity_id]) }}" class="btn btn-link btn-sm mb-3" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ __('Large change: make an expansion opportunity') }}</a>@endif
    @endif
    <form id="dl-cor" class="crm-form crm-card p-3 mb-4 dl-part" style="{{ $open ? '' : 'display: none' }}" onsubmit="event.preventDefault(); dlSubmit(this, '{{ route('crm.delivery.cor.save', $p->id) }}')">
        @csrf<input type="hidden" name="id" value="{{ $c->id ?? '' }}">
        <div class="crm-section">{{ $c ? $c->number : __('New change order') }}</div>
        <div class="row">
            <div class="col-md-4 col-12 form-group"><label>{{ __('Type of change') }} <sup>*</sup></label><select name="change_type" class="form-control select-picker" data-dropup-auto="false">
                @foreach (ChangeOrders::TYPES as $k => $v)<option value="{{ $k }}" @selected(($c->change_type ?? '') === $k)>{{ __t($v) }}</option>@endforeach</select></div>
            <div class="col-md-4 col-12 form-group"><label>{{ __('Amount') }} ({{ $cur }}, {{ __('before tax') }})</label><input type="number" step="0.01" name="amount" class="form-control" value="{{ $c ? (float) $c->amount : '' }}">
                <span class="crm-help">{{ __('Needed for scope and cost; minus when the price goes down.') }}</span></div>
            <div class="col-md-4 col-12 form-group"><label>{{ __('Schedule impact (days)') }}</label><input type="number" step="1" name="schedule_days" class="form-control" value="{{ $c->schedule_days ?? '' }}"></div>
            <div class="col-12 form-group"><label>{{ __('What changes, and why') }} <sup>*</sup></label><textarea name="description" class="form-control" rows="3">{{ $c->description ?? ($newCor && $cycles !== null && $revisions > $cycles ? 'Extra revision cycle: ' . $revisions . ' revisions, ' . $cycles . ' included.' : '') }}</textarea></div>
            <div class="col-md-4 col-12 form-group"><label>{{ __('Requested by') }} <sup>*</sup></label><select name="requested_by" class="form-control select-picker" data-live-search="true" data-size="7" data-dropup-auto="false"><option value="">--</option>
                <optgroup label="{{ __('Client') }}">@foreach ($contacts as $x)<option value="c{{ $x->id }}" @selected($by === 'c' . $x->id)>{{ $x->contact_name }}{{ $x->title ? ' · ' . $x->title : '' }}</option>@endforeach</optgroup>
                <optgroup label="{{ __('Our side') }}">@foreach ($staffList as $x)<option value="u{{ $x->id }}" @selected($by === 'u' . $x->id)>{{ $x->name }}</option>@endforeach</optgroup></select></div>
            <div class="col-md-4 col-12 form-group"><label>{{ __('Requested on') }} <sup>*</sup></label><input type="date" name="requested_date" class="form-control" max="{{ $today }}" value="{{ $c->requested_date ?? $today }}"></div>
            <div class="col-md-4 col-12 form-group"><label>{{ __('Approver on our side') }} <sup>*</sup></label><select name="approver_id" class="form-control select-picker" data-live-search="true" data-size="7" data-dropup-auto="false"><option value="">--</option>
                @foreach ($approvers as $id => $name)<option value="{{ $id }}" @selected((int) ($c->approver_id ?? 0) === (int) $id)>{{ $name }}</option>@endforeach</select></div>
        </div>
        <div class="crm-actions"><button type="submit" class="btn btn-primary btn-sm">{{ __('Save draft') }}</button>
            <button type="button" class="btn btn-link btn-sm" onclick="crmReloadPanel('{{ $tabUrl('changes') }}')">{{ __('Back') }}</button></div>
    </form>
@endif

@forelse ($corList as $x)
    @php
        $may = !Delivery::locked($p) && ($canWork || $canApprove);
        $steps = ['draft' => $canApprove ? ['internal', 'rejected'] : [], 'internal' => ['submitted', 'rejected'], 'submitted' => ['approved', 'rejected']][$x->status] ?? [];
        $words = ['internal' => __('Approve on our side'), 'submitted' => __('Sent to the client'), 'approved' => __('Client approved'), 'rejected' => __('Reject')];
    @endphp
    <div class="dl-item">
        <div class="dl-item-head"><b>{{ $x->number }}</b><span class="op-stage" style="--c: {{ ChangeOrders::STATUSES[$x->status][1] }}">{{ __t(ChangeOrders::STATUSES[$x->status][0]) }}</span>
            <span class="crm-muted">{{ __t(ChangeOrders::TYPES[$x->change_type] ?? $x->change_type) }}</span>
            <span class="ml-auto f-w-500 text-nowrap">{{ (float) $x->amount > 0 ? '+' : '' }}{{ $x->currency }} {{ \AppModules\Crm\Support\Money::num((float) $x->amount, 2, $x->currency) }}{{ (int) $x->schedule_days ? ' · ' . ((int) $x->schedule_days > 0 ? '+' : '') . $x->schedule_days . ' ' . __('days') : '' }}</span></div>
        <div class="f-13 mt-1" style="white-space: pre-line">{{ $x->description }}</div>
        <div class="crm-muted mt-1">{{ __('Asked by :v1 on :v2', ['v1' => $x->requested_by ?: '--', 'v2' => $d($x->requested_date)]) }}
            {{ $x->internal_date ? ' · ' . __('approved by :v1 on :v2', ['v1' => $x->approver_name ?: '--', 'v2' => $d($x->internal_date)]) : ($x->status === 'draft' ? ' · ' . __('waits for :v1', ['v1' => $x->approver_name ?: '--']) : '') }}
            {{ $x->client_date ? ' · ' . __('client approved on :v1', ['v1' => $d($x->client_date)]) : '' }}
            {{ $x->status === 'approved' ? ' · ' . __('contract value after it :v1', ['v1' => $x->currency . ' ' . \AppModules\Crm\Support\Money::num((float) $x->revised_value, 2, $x->currency)]) : '' }}</div>
        @if ($x->status === 'rejected')<div class="f-13 mt-1 text-danger">{{ __('Rejected: :v1', ['v1' => $x->reject_reason]) }}</div>@endif
        <div class="d-flex flex-wrap align-items-center mt-2" style="gap: 8px">
            @if ($may)
                @foreach ($steps as $to)
                    <button type="button" class="btn btn-sm {{ $to === 'rejected' ? 'btn-outline-danger' : 'btn-outline-primary' }}" onclick="{{ in_array($to, ['approved', 'rejected'], true) ? "dlOpen('dl-c-" . $x->id . '-' . $to . "')" : "opPost('" . route('crm.delivery.cor.move', [$p->id, $x->id]) . "', { to: '" . $to . "' })" }}">{{ $words[$to] }}</button>
                @endforeach
            @endif
            @if ($x->status === 'draft' && $canEdit)
                <a href="{{ $tabUrl('changes') }}&cor={{ $x->id }}" class="f-13" onclick="event.preventDefault(); crmReloadPanel(this.href)">{{ __('Edit') }}</a>
                <a href="#" class="f-13 text-danger" onclick="event.preventDefault(); crmDelete('{{ route('crm.delivery.cor.destroy', [$p->id, $x->id]) }}', @js(__('Remove this change order?')), '{{ $tabUrl('changes') }}')">{{ __('Remove') }}</a>
            @endif
            @if ($x->document_id && $canSeeFiles)<a href="{{ route('crm.files.download', $x->document_id) }}" class="no-swap f-13" download><i class="fa fa-file-alt mr-1"></i>{{ $x->document_name }}</a>@endif
            @if ($x->status === 'approved' && (float) $x->amount > 0)
                @if (isset($billed[$x->id]))<span class="op-stage" style="--c: #027a48">{{ __('On invoice :v1', ['v1' => $billed[$x->id]]) }}</span>
                @elseif ($canInvoice)<a href="{{ route('invoices.create', ['project' => $p->id, 'cor' => $x->id]) }}" class="btn btn-outline-primary btn-sm">{{ __('Make the invoice') }}</a>
                @else<span class="crm-muted">{{ __('not invoiced yet') }}</span>@endif
            @endif
        </div>
        @if ($may && $steps)
            @if (in_array('approved', $steps, true))
                <form id="dl-c-{{ $x->id }}-approved" class="crm-form dl-inline dl-part" style="display: none" enctype="multipart/form-data" onsubmit="event.preventDefault(); dlSubmit(this, '{{ route('crm.delivery.cor.move', [$p->id, $x->id]) }}')">
                    @csrf<input type="hidden" name="to" value="approved">
                    <div class="row"><div class="col-md-5 col-12 form-group"><label>{{ __('Client approved on') }} <sup>*</sup></label><input type="date" name="client_date" class="form-control" max="{{ $today }}" value="{{ $today }}"></div>
                        <div class="col-md-7 col-12 form-group"><label>{{ __('Approved document') }} <sup>*</sup></label><input type="file" name="document" class="form-control" style="padding-top: 7px"></div></div>
                    <button type="submit" class="btn btn-success btn-sm">{{ __('Client approved') }}</button>
                </form>
            @endif
            <form id="dl-c-{{ $x->id }}-rejected" class="crm-form dl-inline dl-part" style="display: none" onsubmit="event.preventDefault(); dlSubmit(this, '{{ route('crm.delivery.cor.move', [$p->id, $x->id]) }}')">
                @csrf<input type="hidden" name="to" value="rejected">
                <div class="form-group"><label>{{ __('Reason') }} <sup>*</sup></label><input type="text" name="reject_reason" class="form-control" maxlength="1000"></div>
                <button type="submit" class="btn btn-danger btn-sm">{{ __('Reject') }}</button>
            </form>
        @endif
    </div>
@empty
    <x-cards.no-record icon="exchange-alt" message="{{ __('No change orders.') }}" />
@endforelse
