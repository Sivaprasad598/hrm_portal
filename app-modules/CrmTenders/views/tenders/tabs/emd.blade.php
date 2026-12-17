{{-- EMD / bid security / performance guarantee: how it was given, validity, refund due, refunded. --}}
@php use AppModules\CrmTenders\Services\BidWork; @endphp
@if ($t->emd_exempt)<div class="crm-note mb-2">{{ __('EMD exempt: :v1', ['v1' => $t->emd_exempt_details]) }}</div>@endif
<div class="table-responsive mb-3">
    <table class="crm-table">
        <thead><tr><th>{{ __('What') }}</th><th>{{ __('How') }}</th><th class="text-right">{{ __('Amount') }}</th><th>{{ __('Reference') }}</th><th>{{ __('Valid until') }}</th><th>{{ __('Refund due') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
        <tbody>
            @forelse ($securities as $s)
                @php $due = $s->refund_due && $s->refund_due <= now()->toDateString() && in_array($s->status, ['held', 'refund_requested'], true); @endphp
                <tr>
                    <td>{{ __t(BidWork::SECURITY_KINDS[$s->kind] ?? $s->kind) }}</td><td>{{ __t(BidWork::SECURITY_MODES[$s->mode] ?? $s->mode) }}{{ $s->bank ? ' · ' . $s->bank : '' }}</td>
                    <td class="text-right">{{ $s->amount !== null ? \AppModules\Crm\Support\Money::num((float) $s->amount, 2) : '--' }}</td><td>{{ $s->reference ?: '--' }}{{ $s->paid_on ? ' · ' . \Carbon\Carbon::parse($s->paid_on)->translatedFormat('d M Y') : '' }}</td>
                    <td>{{ $s->valid_until ? \Carbon\Carbon::parse($s->valid_until)->translatedFormat('d M Y') : '--' }}</td>
                    <td class="{{ $due ? 'text-danger f-w-500' : '' }}">{{ $s->refund_due ? \Carbon\Carbon::parse($s->refund_due)->translatedFormat('d M Y') : '--' }}</td>
                    <td>{{ __t(BidWork::SECURITY_STATUS[$s->status] ?? $s->status) }}{{ $s->refunded_on ? ' ' . \Carbon\Carbon::parse($s->refunded_on)->translatedFormat('d M Y') : '' }}</td>
                    <td class="text-right text-nowrap">@if ($canEdit)
                        <a href="#" class="tn-sec-edit" data-row='@json($s)'><i class="fa fa-edit"></i></a>
                        <a href="#" class="crm-muted ml-2" onclick="event.preventDefault(); crmDelete('{{ route('crm.tenders.securities.destroy', [$t->id, $s->id]) }}', '{{ __('Remove this entry.') }}', '{{ $tabUrl('emd') }}')"><i class="fa fa-times"></i></a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center crm-muted py-3">{{ __('Nothing recorded. Add the EMD when it is paid; its refund falls due when the result is out.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@if ($canEdit)
    <form id="tn-sec" class="crm-form row" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.tenders.securities.save', $t->id) }}', {panel: '{{ $tabUrl('emd') }}'})">
        @csrf
        <input type="hidden" name="id" value="">
        <div class="col-md-3 form-group"><label>{{ __('What') }} <sup>*</sup></label><select name="kind" class="form-control">@foreach (BidWork::SECURITY_KINDS as $k => $v)<option value="{{ $k }}">{{ __t($v) }}</option>@endforeach</select></div>
        <div class="col-md-3 form-group"><label>{{ __('How') }} <sup>*</sup></label><select name="mode" class="form-control">@foreach (BidWork::SECURITY_MODES as $k => $v)<option value="{{ $k }}">{{ __t($v) }}</option>@endforeach</select></div>
        <div class="col-md-3 form-group"><label>{{ __('Amount') }}</label><input type="text" name="amount" class="form-control" value="{{ $t->emd_amount }}"></div>
        <div class="col-md-3 form-group"><label>{{ __('Reference / UTR / BG no.') }}</label><input type="text" name="reference" class="form-control" maxlength="120"></div>
        <div class="col-md-3 form-group"><label>{{ __('Bank') }}</label><input type="text" name="bank" class="form-control" maxlength="120"></div>
        <div class="col-md-3 form-group"><label>{{ __('Paid on') }}</label><input type="date" name="paid_on" class="form-control"></div>
        <div class="col-md-3 form-group"><label>{{ __('Valid until') }}</label><input type="date" name="valid_until" class="form-control"></div>
        <div class="col-md-3 form-group"><label>{{ __('Refund due') }}</label><input type="date" name="refund_due" class="form-control"></div>
        <div class="col-md-3 form-group"><label>{{ __('Status') }}</label><select name="status" class="form-control">@foreach (BidWork::SECURITY_STATUS as $k => $v)<option value="{{ $k }}">{{ __t($v) }}</option>@endforeach</select></div>
        <div class="col-md-3 form-group"><label>{{ __('Refunded on') }}</label><input type="date" name="refunded_on" class="form-control"></div>
        <div class="col-md-6 form-group"><label>{{ __('Notes') }}</label><input type="text" name="notes" class="form-control" maxlength="500"></div>
        <div class="col-12"><button class="btn btn-primary btn-sm" id="tn-sec-go">{{ __('Add') }}</button></div>
    </form>
    <script>
        $(function () {
            $('.tn-sec-edit').on('click', function (e) {
                e.preventDefault();
                var row = $(this).data('row'), f = $('#tn-sec');
                $.each(row, function (k, v) { f.find('[name="' + k + '"]').val(v === null ? '' : v); });
                $('#tn-sec-go').text('Save changes');
                f[0].scrollIntoView({ behavior: 'smooth' });
            });
        });
    </script>
@endif
