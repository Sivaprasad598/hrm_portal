<p class="crm-muted mb-3">
    <code>{YY}</code> {{ __('= financial year (:v1 for April :v2 - March :v3),', ['v1' => $fy, 'v2' => 2000 + (int) $fy, 'v3' => 2001 + (int) $fy]) }}
    <code>{####}</code> {{ __('= the number with 4 digits,') }} <code>{LINE}</code> {{ __('= the service line prefix. "Next" sets where the current financial year carries on; it cannot go below a number already given.') }}
</p>
<form id="crm-numbering-form" class="crm-form" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.settings.numbering') }}')">
    @csrf
    <div class="crm-card table-responsive mb-3">
        <table class="crm-table">
            <thead><tr><th>{{ __('Record') }}</th><th>{{ __('Format') }}</th><th>{{ __('Resets each FY') }}</th><th>{{ __('Next number (FY :v1)', ['v1' => $fy]) }}</th></tr></thead>
            <tbody>
                @foreach ($series as $key => $s)
                    <tr>
                        <td class="f-w-500">{{ __t($s['label']) }}</td>
                        <td><input type="text" name="format[{{ $key }}]" value="{{ $s['format'] }}" maxlength="40" class="form-control form-control-sm" style="height: 34px !important; min-width: 180px"></td>
                        <td><input type="checkbox" name="reset[{{ $key }}]" value="1" @checked($s['reset']) style="width: 18px; height: 18px"></td>
                        <td>
                            @foreach ($s['next'] as $line => $preview)
                                @php $n = (int) preg_replace('/.*?(\d+)$/', '$1', $preview); @endphp
                                <div class="d-flex align-items-center mb-1" style="gap: 8px">
                                    @if ($line !== '')<span class="crm-code" style="min-width: 40px">{{ $line }}</span>@endif
                                    <input type="number" min="1" name="next[{{ $key }}][{{ $line }}]" value="{{ $n }}" class="form-control form-control-sm" style="height: 34px !important; width: 100px">
                                    <span class="crm-muted">{{ $preview }}</span>
                                </div>
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="crm-actions"><button type="submit" class="btn btn-primary rounded f-14"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button></div>
</form>
