{{-- On the invoice form, under the lines: one amount on top (freight, licence ...), with GST only when a rate is chosen. --}}
<div class="iv-line mt-3 mb-0">
    <div class="iv-line-grid">
        <div><label>{{ __('Other charges (optional)') }}</label><input type="text" class="form-control" name="other_label" id="iv_other_label" value="{{ $f['other_label'] ?? '' }}" maxlength="80" placeholder="{{ __('e.g. Software licence') }}"></div>
        <div><label>{{ __('Amount') }} (<span class="iv-cur">₹</span>)</label><input type="number" step="0.01" min="0" class="form-control" name="other_amount" id="iv_other_amount" value="{{ ($f['other_amount'] ?? 0) > 0 ? $num($f['other_amount']) : '' }}"></div>
        <div><label>GST</label>
            <select class="form-control" name="other_gst" id="iv_other_gst">
                @foreach (\AppModules\Finance\Services\GstRates::all(0, $f['other_gst'] ?? 0) as $r)<option value="{{ $r }}" @selected((float) ($f['other_gst'] ?? 0) === (float) $r)>{{ (float) $r === 0.0 ? __('No GST') : $r . '%' }}</option>@endforeach
            </select></div>
    </div>
</div>
