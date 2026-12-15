@include('crm::partials.styles')
@include('crmleads::leads.styles')
@php use AppModules\CrmLeads\Services\Leads; $self = route('crm.leads.merge.form', $lead->id); @endphp
{{-- Merge a duplicate into this lead: it keeps this lead, takes over the other's activities, meetings, files and answers. --}}
<div class="crm-panel" id="eg-merge">
    <div class="crm-panel-head">
        <h4>{{ __('Merge a duplicate into :v1', ['v1' => $lead->number]) }}</h4>
        <a href="{{ route('crm.leads.show', $lead->id) }}" class="btn btn-outline-secondary btn-sm ml-auto" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-arrow-left mr-1"></i>{{ __('Back') }}</a>
    </div>
    <div class="crm-note mb-3"><b>{{ $lead->company_name }}</b> ({{ $lead->number }}) is kept. The lead you choose is closed: its activities, meetings,
        files and questionnaire answers move here, and fields empty here are filled from it. Both histories record the merge.</div>
    <form class="d-flex mb-3" style="gap: 8px" onsubmit="event.preventDefault(); crmReloadPanel('{{ $self }}?find=' + encodeURIComponent(this.find.value))">
        <input type="text" name="find" class="form-control" placeholder="{{ __('Find by LD- number, company or email') }}" value="{{ request('find') }}">
        <button class="btn btn-secondary">{{ __('Find') }}</button>
    </form>
    <div class="crm-card">
        <table class="crm-table">
            <thead><tr><th>{{ __('Lead') }}</th><th>{{ __('Contact') }}</th><th>{{ __('Status') }}</th><th>{{ __('Owner') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($candidates as $c)
                    <tr>
                        <td><b>{{ $c->company_name }}</b><div class="crm-muted">{{ $c->number }} · {{ __('added') }} {{ \Carbon\Carbon::parse($c->created_at)->format(company()->date_format) }}</div></td>
                        <td>{{ Leads::name($c) }}<div class="crm-muted">{{ $c->email ?: $c->mobile }}</div></td>
                        <td><span class="ld-status" style="--c: {{ Leads::STATUSES[$c->status][1] }}">{{ __t(Leads::STATUSES[$c->status][0]) }}</span></td>
                        <td>{{ $c->owner_name ?: '--' }}</td>
                        <td class="text-right"><button type="button" class="btn btn-outline-danger btn-sm eg-merge-go" data-id="{{ $c->id }}" data-n="{{ $c->number }}">{{ __('Merge into :v1', ['v1' => $lead->number]) }}</button></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center crm-muted py-4">{{ __('No look-alike found (same email, phone, website or company name). Search above.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<script>
    $(function () {
        @if (request()->ajax()) $(RIGHT_MODAL_TITLE).text({!! json_encode(__('Merge into :v1', ['v1' => $lead->number])) !!}); @endif
        $('.eg-merge-go').on('click', function () {
            var id = $(this).data('id'), n = $(this).data('n');
            Swal.fire({ title: {!! json_encode(__('Merge :v1 into :v2?', ['v2' => $lead->number])) !!}.replace(':v1', n), text: {!! json_encode(__(':v1 will be closed and everything on it moves here. This cannot be undone.')) !!}.replace(':v1', n), icon: 'warning',
                showCancelButton: true, confirmButtonText: {!! json_encode(__('Merge')) !!}, customClass: { confirmButton: 'btn btn-danger mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false })
                .then(function (res) {
                    if (!res.isConfirmed) { return; }
                    $.easyAjax({ url: '{{ route('crm.leads.merge', $lead->id) }}', type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}', other_id: id },
                        success: function (r) { if (r.status === 'success') { crmReloadPanel('{{ route('crm.leads.show', $lead->id) }}?tab=history'); } } });
                });
        });
    });
</script>
