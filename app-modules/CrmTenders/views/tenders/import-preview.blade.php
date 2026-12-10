@php $good = collect($rows)->filter(fn ($r) => !$r['errors']); $tz = company()->timezone; @endphp
<div class="crm-chips">
    <span class="crm-chip">Rows <b>{{ count($rows) }}</b></span>
    <span class="crm-chip">Ready <b>{{ $good->count() }}</b></span>
    <span class="crm-chip">Left out <b>{{ count($rows) - $good->count() }}</b></span>
</div>
<div class="crm-card table-responsive">
    <table class="crm-table">
        <thead><tr><th>Row</th><th>Tender</th><th>Authority / account</th><th>Deadline</th><th>Result</th></tr></thead>
        <tbody>
            @foreach ($rows as $r)
                <tr>
                    <td>{{ $r['line'] }}</td>
                    <td>{{ $r['values']['title'] ?: '--' }}<div class="crm-muted">{{ $r['values']['reference_no'] }}</div></td>
                    <td>{{ $r['values']['authority'] ?: ($r['values']['client_id'] ? DB::table('client_details')->where('user_id', $r['values']['client_id'])->value('company_name') : '--') }}</td>
                    <td class="text-nowrap">{{ $r['values']['deadline_at'] ? \Carbon\Carbon::parse($r['values']['deadline_at'])->timezone($tz)->format('d M Y, H:i') : '--' }}</td>
                    <td>@if ($r['errors'])<span class="text-danger f-13">Left out: {{ implode('; ', $r['errors']) }}</span>@else<span class="text-success f-13">Ready</span>@endif</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
