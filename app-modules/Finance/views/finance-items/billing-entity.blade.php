{{-- On the invoice form, when the group has more than one billing company: who raises this invoice (2026-12-17).
     Its GSTIN, state, number series, banks, LUT, terms and signatory follow; the client's own billing company comes first. --}}
@if ($entities->count())
    <div class="form-group">
        <label for="iv_entity">{{ __('Billing company') }}</label>
        <select class="form-control" id="iv_entity" name="billing_entity_id">
            <option value="">{{ $entityDefaults['']['name'] }}</option>
            @foreach ($entities as $e)<option value="{{ $e->id }}" @selected((int) ($f['billing_entity_id'] ?? 0) === (int) $e->id)>{{ $e->name }}</option>@endforeach
        </select>
        <small class="lg-hint">{{ __('Its own invoice numbers, GSTIN, bank and signatory are used.') }}</small>
    </div>
    @push('scripts')
    <script>
        (function () {
            var all = @json($entityDefaults), $e = $('#iv_entity'), was = $e.val() || '';
            var swap = function (sel, from, to) { var $f = $(sel); if ($f.length && ($.trim($f.val()) === '' || $.trim($f.val()) === $.trim(from || ''))) { $f.val(to || ''); } };
            var apply = function () {
                var now = $e.val() || '', a = all[was] || {}, b = all[now] || {};
                window.ivOurState = b.state_code;
                if (window.ivBanks) { window.ivBanks.inr = b.bank; window.ivBanks.foreign = b.bank_foreign; }
                swap('#iv_bank', ($('#iv_currency').val() || 'INR') === 'INR' ? a.bank : (a.bank_foreign || a.bank), ($('#iv_currency').val() || 'INR') === 'INR' ? b.bank : (b.bank_foreign || b.bank));
                swap('#iv_terms', a.terms, b.terms); swap('#iv_sign', a.signatory, b.signatory); swap('#iv_lut', a.lut, b.lut);
                was = now; $('#iv_pos').trigger('change');
            };
            window.ivOurState = (all[was] || {}).state_code;
            $e.on('change', apply);
            // a client with its own billing company
            $('#iv_client').on('change', function () {
                if (!this.value) { return; }
                $.get("{{ route('invoices.client', '__id__') }}".replace('__id__', this.value), function (c) { if (c.billing_entity_id && String(c.billing_entity_id) !== String($e.val())) { $e.val(String(c.billing_entity_id)); apply(); } });
            });
        })();
    </script>
    @endpush
@endif
