@php
    $good = collect($rows)->filter(fn ($r) => !$r['errors']);
    $flagged = $good->filter(fn ($r) => $r['warnings'])->count();
@endphp
<div class="crm-chips">
    <span class="crm-chip">Rows <b>{{ count($rows) }}</b></span>
    <span class="crm-chip">Ready <b>{{ $good->count() }}</b></span>
    <span class="crm-chip">Possible duplicates <b>{{ $flagged }}</b></span>
    <span class="crm-chip">Skipped <b>{{ count($rows) - $good->count() }}</b></span>
</div>
<div class="crm-card table-responsive">
    <table class="crm-table">
        <thead><tr><th>Row</th><th>Company</th><th>Contact</th><th>Line</th><th>Result</th></tr></thead>
        <tbody>
            @foreach ($rows as $r)
                <tr>
                    <td>{{ $r['line'] }}</td>
                    <td>{{ $r['values']['company_name'] ?: '--' }}@if ($r['account_name'])<div class="crm-muted">links to {{ $r['account_name'] }}</div>@endif</td>
                    <td>{{ trim(($r['values']['first_name'] ?? '') . ' ' . ($r['values']['last_name'] ?? '')) ?: '--' }}<div class="crm-muted">{{ $r['values']['email'] ?? '' }}</div></td>
                    <td>{{ \AppModules\CrmLeads\Services\Leads::lines()[$r['values']['service_line']] ?? '--' }}</td>
                    <td>
                        @if ($r['errors'])
                            <span class="text-danger f-13">Skipped: {{ implode('; ', $r['errors']) }}</span>
                        @elseif ($r['warnings'])
                            <span class="text-warning f-13">Imported, flagged: {{ implode(' ', $r['warnings']) }}</span>
                        @else
                            <span class="text-success f-13">Ready</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
