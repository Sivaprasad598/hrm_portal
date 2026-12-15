@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
<div class="content-wrapper" data-swap-links>
    <div class="d-flex flex-wrap align-items-center mb-3" style="gap: 10px">
        <a href="{{ route('crm.tenders.index') }}" class="btn btn-secondary rounded f-14"><i class="fa fa-list mr-1"></i>{{ __('Register') }}</a>
        <span class="crm-muted">{{ __('The portals the team watches for new tenders. Open one, mark it checked, and register what you find.') }}</span>
    </div>
    <div class="crm-card rc-list-card mb-3">
        <div class="table-responsive">
            <table class="crm-table">
                <thead><tr><th>{{ __('Portal') }}</th><th>{{ __('Last checked') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($portals as $p)
                        @php $stale = !$p->last_checked_at || \Carbon\Carbon::parse($p->last_checked_at)->lt(now()->subDays(2)); @endphp
                        <tr>
                            <td><a href="{{ $p->url }}" target="_blank" rel="noopener" class="f-w-500">{{ $p->name }} <i class="fa fa-external-link-alt f-11"></i></a>
                                <div class="crm-muted">{{ $p->notes ?: $p->url }}</div></td>
                            <td class="{{ $stale ? 'text-warning' : '' }}">{{ $p->last_checked_at ? \Carbon\Carbon::parse($p->last_checked_at)->timezone(company()->timezone)->translatedFormat('d M Y, H:i') . ' · ' . $p->checked_by : __('Never') }}</td>
                            <td class="text-right text-nowrap">
                                <button type="button" class="btn btn-outline-secondary btn-sm tn-checked" data-url="{{ route('crm.tenders.portals.checked', $p->id) }}"><i class="fa fa-check mr-1"></i>{{ __('Checked today') }}</button>
                                @if ($canEdit)<a href="{{ route('crm.tenders.create') }}?portal={{ urlencode($p->url) }}" class="btn btn-primary btn-sm openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('New tender seen') }}</a>@endif
                                @if (\AppModules\CrmTenders\Services\TenderAccess::isManager())
                                    <button type="button" class="btn btn-outline-danger btn-sm" onclick="crmDelete('{{ route('crm.tenders.portals.destroy', $p->id) }}', '{{ __('Remove this portal from the list.') }}')"><i class="fa fa-trash-alt"></i></button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center crm-muted py-4">{{ __('No portals yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @if ($canEdit)
        <div class="crm-card">
            <div class="crm-card-head"><h5>{{ __('Add a portal') }}</h5></div>
            <form id="tn-portal" class="crm-form crm-card-body row" onsubmit="event.preventDefault(); crmSubmit(this, '{{ route('crm.tenders.portals.store') }}')">
                @csrf
                <div class="col-md-4 form-group"><label>{{ __('Name') }} <sup>*</sup></label><input type="text" name="name" class="form-control" maxlength="150"></div>
                <div class="col-md-5 form-group"><label>{{ __('Link') }} <sup>*</sup></label><input type="url" name="url" class="form-control" maxlength="500" placeholder="https://"></div>
                <div class="col-md-3 form-group"><label>{{ __('Notes') }}</label><input type="text" name="notes" class="form-control" maxlength="255"></div>
                <div class="col-12"><button class="btn btn-primary">{{ __('Add portal') }}</button></div>
            </form>
        </div>
    @endif
</div>
<script>
    $(function () {
        $('.tn-checked').on('click', function () {
            $.easyAjax({ url: $(this).data('url'), type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}' }, success: function (r) { if (r.status === 'success') { PageSwap.reload(); } } });
        });
    });
</script>
@endsection
