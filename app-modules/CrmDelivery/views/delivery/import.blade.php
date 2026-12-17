@extends('layouts.app')

{{-- Import the old project register: choose the file, look at what it would do, import, read the reconciliation. --}}
@section('content')
@include('crm::partials.styles')
@include('crmopportunities::opportunities.styles')
<div class="content-wrapper" data-swap-links>
    <div class="mb-3"><a href="{{ route('crm.delivery.index') }}" class="btn btn-secondary rounded f-14"><i class="fa fa-arrow-left mr-1"></i>{{ __('Project Delivery') }}</a></div>

    @if ($report)
        @php $same = fn ($a, $b) => abs((float) $a - (float) $b) < 0.01; $t = $report['totals']; @endphp
        <div class="op-kpis">
            <div class="op-kpi"><b>{{ $report['new'] }}</b><span>{{ __('Projects added') }}</span></div>
            <div class="op-kpi"><b>{{ $report['filled'] }}</b><span>{{ __('Projects updated') }}</span></div>
            <div class="op-kpi"><b>{{ $t['projects_in'] }} / {{ $t['projects'] }}</b><span>{{ __('Projects of the sheet in the system') }}</span></div>
            <div class="op-kpi"><b>{{ $t['invoices_in'] }} / {{ $t['invoices'] }}</b><span>{{ __('Invoices of the sheet in the system') }}</span></div>
            <div class="op-kpi"><b>{{ $report['skipped'] }}</b><span>{{ __('Empty rows skipped') }}</span></div>
        </div>
        <div class="crm-card mb-3"><div class="crm-card-head"><h5>{{ __('Sheet against system') }}</h5><p>{{ __('Per client and currency. Red = they do not match yet.') }}</p></div>
            <div class="table-responsive"><table class="crm-table">
                <thead><tr><th>{{ __('Client') }}</th><th>{{ __('Projects') }}</th><th>{{ __('Invoices') }}</th><th class="text-right">{{ __('Awarded in the sheet') }}</th><th class="text-right">{{ __('In the system') }}</th><th class="text-right">{{ __('Invoiced in the sheet') }}</th><th class="text-right">{{ __('In the system') }}</th></tr></thead>
                <tbody>@foreach ($report['clients'] as $c)
                    <tr><td>{{ $c['client'] }}</td><td class="{{ $c['projects'] === $c['projects_in'] ? '' : 'text-danger' }}">{{ $c['projects_in'] }} / {{ $c['projects'] }}</td>
                        <td class="{{ $c['invoices'] === $c['invoices_in'] ? '' : 'text-danger' }}">{{ $c['invoices_in'] }} / {{ $c['invoices'] }}</td>
                        <td class="text-right text-nowrap">{{ $c['currency'] }} {{ \AppModules\Crm\Support\Money::num($c['awarded'], 2, $c['currency']) }}</td><td class="text-right text-nowrap {{ $same($c['awarded'], $c['awarded_in']) ? '' : 'text-danger' }}">{{ \AppModules\Crm\Support\Money::num($c['awarded_in'], 2, $c['currency']) }}</td>
                        <td class="text-right text-nowrap">{{ $c['currency'] }} {{ \AppModules\Crm\Support\Money::num($c['invoiced'], 2, $c['currency']) }}</td><td class="text-right text-nowrap {{ $same($c['invoiced'], $c['invoiced_in']) ? '' : 'text-danger' }}">{{ \AppModules\Crm\Support\Money::num($c['invoiced_in'], 2, $c['currency']) }}</td></tr>
                @endforeach</tbody>
            </table></div></div>
        @foreach ([['left', __('Rows left out'), 'project'], ['waiting', __('Invoices waiting'), 'number']] as [$key, $title, $name])
            @if ($report[$key])
                <div class="crm-card mb-3"><div class="crm-card-head"><h5>{{ $title }} ({{ count($report[$key]) }})</h5><p>{{ $key === 'waiting' ? __('Fill these in the sheet and import it again; nothing is made twice.') : __('Put these right in the sheet and import it again.') }}</p></div>
                    <div class="table-responsive"><table class="crm-table"><tbody>@foreach ($report[$key] as $x)<tr><td class="f-w-500 text-nowrap">{{ $x[$name] }}</td><td class="crm-muted">{{ $x['projects'] ?? __('row :v1', ['v1' => $x['row']]) }}</td><td>{{ $key === 'waiting' ? __('Needs: :v1', ['v1' => $x['why']]) : $x['why'] }}</td></tr>@endforeach</tbody></table></div></div>
            @endif
        @endforeach
        <a href="{{ route('crm.delivery.import') }}" class="btn btn-secondary">{{ __('Import another file') }}</a>
    @elseif ($sheet)
        @php $bad = collect($rows)->filter(fn ($r) => $r['errors'])->count(); $noAccount = collect($rows)->filter(fn ($r) => !$r['client_id'] && !$r['errors'])->map(fn ($r) => $r['code'] ?: $r['client'])->unique(); @endphp
        <div class="op-kpis">
            <div class="op-kpi"><b>{{ count($rows) }}</b><span>{{ __('Projects in the sheet') }}</span></div>
            <div class="op-kpi"><b>{{ collect($rows)->filter(fn ($r) => $r['project_id'])->count() }}</b><span>{{ __('In the system already') }}</span></div>
            <div class="op-kpi"><b>{{ collect($rows)->flatMap(fn ($r) => array_column($r['invoices'], 'number'))->unique()->count() }}</b><span>{{ __('Invoice numbers') }}</span></div>
            <div class="op-kpi"><b class="{{ $bad ? 'text-danger' : '' }}">{{ $bad }}</b><span>{{ __('Rows with a problem') }}</span></div>
            <div class="op-kpi"><b>{{ $sheet['skipped'] }}</b><span>{{ __('Empty rows skipped') }}</span></div>
        </div>
        <form id="dl-import" class="crm-form crm-card p-3 mb-3" onsubmit="event.preventDefault(); dlImport(this, '{{ route('crm.delivery.import.store') }}')">
            @csrf<input type="hidden" name="token" value="{{ $token }}">
            @if ($noAccount->count())
                <div class="custom-control custom-checkbox mb-3"><input type="checkbox" class="custom-control-input" id="dl-acc" name="make_accounts" value="1" checked><label class="custom-control-label" for="dl-acc">{{ __('Make an account for the clients that are not in the CRM yet: :v1', ['v1' => $noAccount->implode(', ')]) }}</label></div>
            @endif
            @if ($sheet['unknown'])<p class="crm-muted">{{ __('Columns not used: :v1', ['v1' => implode(', ', $sheet['unknown'])]) }}</p>@endif
            <div class="crm-actions"><button type="submit" class="btn btn-primary">{{ __('Import these projects') }}</button><a href="{{ route('crm.delivery.import') }}" class="btn btn-link">{{ __('Choose another file') }}</a></div>
        </form>
        <div class="crm-card table-responsive"><table class="crm-table">
            <thead><tr><th>{{ __('Row') }}</th><th>{{ __('Project') }}</th><th>{{ __('Client') }}</th><th>{{ __('Status') }}</th><th>{{ __('Dates') }}</th><th class="text-right">{{ __('Awarded') }}</th><th>{{ __('Invoices') }}</th><th>{{ __('Still to fill in') }}</th></tr></thead>
            <tbody>@foreach ($rows as $r)
                <tr><td class="crm-muted">{{ $r['row'] }}</td><td><span class="f-w-500">{{ $r['number'] ?: '--' }}</span>@if ($r['project_id']) <span class="crm-badge">{{ __('update') }}</span>@endif<div class="crm-muted">{{ \Illuminate\Support\Str::limit($r['name'], 50) }}</div></td>
                    <td>{{ $r['client_found'] ?: ($r['code'] ?: $r['client'] ?: '--') }}@if (!$r['client_id'])<div class="crm-muted">{{ __('not in the CRM') }}</div>@endif</td>
                    <td>{{ $r['status'] ? __t(['not started' => 'Not started', 'in progress' => 'In progress', 'on hold' => 'On hold', 'finished' => 'Completed', 'canceled' => 'Cancelled'][$r['status']]) : '--' }}</td>
                    <td class="text-nowrap f-13">{{ $r['start'] ? \AppModules\Crm\Services\Sheet::date($r['start']) : '--' }} → {{ $r['per_client'] ? __('Per client') : ($r['scheduled'] ? \AppModules\Crm\Services\Sheet::date($r['scheduled']) : '--') }}</td>
                    <td class="text-right text-nowrap">{{ $r['awarded'] !== null ? ($r['currency'] ?: 'INR') . ' ' . \AppModules\Crm\Support\Money::num($r['awarded'], 2, $r['currency']) : '--' }}@if ($r['cors'])<div class="crm-muted">+ {{ count($r['cors']) }} COR</div>@endif</td>
                    <td class="f-13">{{ implode(', ', array_column($r['invoices'], 'number')) ?: '--' }}</td>
                    <td class="f-13">@if ($r['errors'])<span class="text-danger">{{ implode(', ', $r['errors']) }}</span>@else<span class="crm-muted">{{ implode(', ', $r['missing']) ?: '--' }}</span>@endif</td></tr>
            @endforeach</tbody>
        </table></div>
    @else
        <div class="crm-card" style="max-width: 760px">
            <div class="crm-card-head"><h5>{{ __('Import the old project register') }}</h5><p>{{ __('The Excel sheet with the projects, in its own layout: the columns are found by their headings. You see everything before it is saved.') }}</p></div>
            <form id="dl-import" class="crm-form crm-card-body" enctype="multipart/form-data" onsubmit="event.preventDefault(); dlImport(this, '{{ route('crm.delivery.import.check') }}')">
                @csrf
                <div class="form-group"><label>{{ __('File') }} <sup>*</sup></label><input type="file" name="file" class="form-control" style="padding-top: 7px" accept=".xlsx,.xls,.csv"></div>
                <div class="crm-actions"><button type="submit" class="btn btn-primary">{{ __('Check the file') }}</button>
                    <a href="{{ route('crm.delivery.import', ['template' => 1]) }}" class="btn btn-link f-14 no-swap" download>{{ __('Template with all columns') }}</a></div>
                <p class="crm-muted mt-3 mb-0">{{ __('Finance can fill the missing quote, PO, amount, invoice and payment columns later and import the same sheet again: the gaps are filled and nothing is made twice.') }}</p>
            </form>
        </div>
    @endif
</div>
<script>
    window.dlImport = function (form, url) {
        $.easyAjax({ url: url, container: '#' + form.id, type: 'POST', file: true, blockUI: true, disableButton: true, buttonSelector: '#' + form.id + ' [type="submit"]',
            success: function (r) { if (r.status === 'success' && r.url) { PageSwap.open(r.url); } } });
    };
</script>
@endsection
