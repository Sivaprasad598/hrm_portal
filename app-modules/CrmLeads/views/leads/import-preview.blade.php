@php
    $good = collect($rows)->filter(fn ($r) => !$r['errors']);
    $flagged = $good->filter(fn ($r) => $r['warnings'])->count();
@endphp
<div class="crm-chips">
    <span class="crm-chip">{{ __('Rows') }} <b>{{ count($rows) }}</b></span>
    <span class="crm-chip">{{ __('Ready') }} <b>{{ $good->count() }}</b></span>
    <span class="crm-chip">{{ __('Possible duplicates') }} <b>{{ $flagged }}</b></span>
    <span class="crm-chip">{{ __('Skipped') }} <b>{{ count($rows) - $good->count() }}</b></span>
</div>
<div class="crm-card table-responsive">
    <table class="crm-table">
        <thead><tr><th>{{ __('Row') }}</th><th>{{ __('Company') }}</th><th>{{ __('Contact') }}</th><th>{{ __('Line') }}</th><th>{{ __('Result') }}</th></tr></thead>
        <tbody>
            @foreach ($rows as $r)
                <tr>
                    <td>{{ $r['line'] }}</td>
                    <td>{{ $r['values']['company_name'] ?: '--' }}@if ($r['account_name'])<div class="crm-muted">{{ __('links to :v1', ['v1' => $r['account_name']]) }}</div>@endif</td>
                    <td>{{ trim(($r['values']['first_name'] ?? '') . ' ' . ($r['values']['last_name'] ?? '')) ?: '--' }}<div class="crm-muted">{{ $r['values']['email'] ?? '' }}</div></td>
                    <td>{{ \AppModules\CrmLeads\Services\Leads::lines()[$r['values']['service_line']] ?? '--' }}</td>
                    <td>
                        @if ($r['errors'])
                            <span class="text-danger f-13">{{ __('Skipped: :v1', ['v1' => implode('; ', array_map('__m', $r['errors']))]) }}</span>
                        @elseif ($r['warnings'])
                            <span class="text-warning f-13">{{ __('Imported, flagged: :v1', ['v1' => implode(' ', array_map('__m', $r['warnings']))]) }}</span>
                        @else
                            <span class="text-success f-13">{{ __('Ready') }}</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
