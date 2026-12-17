@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmleads::leads.styles')
@include('crmengage::styles')
@php
    use AppModules\Crm\Support\Options;
    use AppModules\CrmLeads\Services\Leads;
    use AppModules\CrmEngage\Services\Empanelments;
    $a = $account;
    $fmt = company()->date_format;
    $tz = company()->timezone;
    $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->translatedFormat($fmt) : '--';
    $panel = route('crm.accounts.show', $a->user_id);
    $self = route('crm.accounts.360', $a->user_id);
@endphp
<div class="content-wrapper" data-swap-links>
    {{-- header --}}
    <div class="crm-card mb-3">
        <div class="crm-card-body d-flex flex-wrap align-items-start" style="gap: 16px">
            <div class="mr-auto">
                <h4 class="mb-1 f-20">{{ $a->company_name ?: $a->name }}
                    @if ($a->client_code)<span class="crm-code ml-1">{{ $a->client_code }}</span>@else<span class="crm-code is-missing ml-1">{{ __('No Client Code') }}</span>@endif
                    <span class="crm-badge ml-1" data-v="{{ $a->lifecycle_status }}">{{ Options::show('lifecycle', $a->lifecycle_status) }}</span>
                </h4>
                <div class="crm-muted">
                    {{ \AppModules\Crm\Services\Accounts::number($a) }} · {{ __('Owner') }} {{ $a->owner_name ?: '--' }}
                    @if ($a->account_tier) · {{ __('Tier') }} {{ Options::show('account_tier', $a->account_tier) ?: $a->account_tier }}@endif
                    · {{ $a->default_currency ?: 'INR' }} @if ($a->gst_number) · {{ __('GSTIN') }} {{ $a->gst_number }}@endif
                    @if ($a->customer_since) · {{ __('Customer since') }} {{ $d($a->customer_since) }}@endif
                </div>
                <div class="mt-2 d-flex flex-wrap align-items-center" style="gap: 8px">
                    <span class="crm-muted">{{ __('Group:') }}</span>
                    @if ($group)<b>{{ $group->name }}</b>@else<span class="crm-muted">{{ __('none') }}</span>@endif
                    @if ($canEdit)<a href="#" class="f-13" id="eg-set-group">{{ $group ? __('change') : __('set') }}</a>@endif
                    @if ($siblings->isNotEmpty())
                        <span class="crm-muted">{{ __('· with') }}</span>
                        @foreach ($siblings as $s)<a href="{{ route('crm.accounts.360', $s->user_id) }}" class="crm-chip" style="padding: 2px 10px">{{ $s->client_code ?: $s->company_name }}</a>@endforeach
                    @endif
                </div>
            </div>
            <div class="text-right">
                <div class="eg-health mb-2" data-v="{{ $health['label'] }}" title="{{ __('Account health') }}">{{ $health['score'] }} · {{ __t($health['label']) }}</div>
                <div class="d-flex flex-wrap align-items-center justify-content-end" style="gap: 8px">
                    <a href="{{ route('crm.contact', ['account', $a->user_id]) }}" class="btn btn-primary btn-sm openRightModal"><i class="fa fa-phone-alt mr-1"></i>{{ __('Contact') }}</a>
                    @if (Route::has('crm-ai.brief'))<a href="{{ route('crm-ai.brief', ['account', $a->user_id]) }}" class="btn btn-outline-secondary btn-sm openRightModal"><i class="fa fa-magic mr-1"></i>{{ __('Brief me') }}</a>@endif
                    <a href="{{ $panel }}" class="btn btn-outline-secondary btn-sm openRightModal"><i class="fa fa-edit mr-1"></i>{{ __('Details') }}</a>
                    <a href="{{ route('crm.accounts.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('All accounts') }}</a>
                </div>
            </div>
        </div>
    </div>

    <div class="eg-grid2">
        {{-- health --}}
        <div class="crm-card"><div class="crm-card-head"><h5>{{ __('Health :v1 / 100', ['v1' => $health['score']]) }}</h5><p>{{ __('From recent contact, pipeline, meetings, projects and payments.') }}</p></div>
            <div class="crm-card-body eg-bars">
                @foreach (['recency' => 'Recent contact', 'engagement' => 'Engagement', 'pipeline' => 'Pipeline', 'meetings' => 'Meetings', 'business' => 'Business', 'payments' => 'Payments'] as $k => $label)
                    @php [$got, $max, $note] = $health['parts'][$k]; @endphp
                    <div class="eg-bar" title="{{ $note }}"><span>{{ __t($label) }}<div class="crm-muted">{{ $note }}</div></span>
                        <span class="t"><span style="width: {{ round($got / $max * 100) }}%; --c: {{ $got >= $max * .7 ? '#12b76a' : ($got > 0 ? '#f79009' : '#f04438') }}"></span></span><b>{{ $got }}/{{ $max }}</b></div>
                @endforeach
            </div>
        </div>

        {{-- contacts and who reports to whom --}}
        <div class="crm-card"><div class="crm-card-head"><h5>{{ __('Contacts') }} <span class="crm-muted">({{ $contacts->count() }})</span></h5><p>{{ __('People at the account and who reports to whom.') }}</p></div>
            <div class="crm-card-body">
                @forelse ($contacts as $c)
                    <div class="d-flex flex-wrap align-items-center mb-2" style="gap: 8px">
                        <a href="{{ route('crm.people.edit', $c->id) }}" class="f-w-500 text-dark openRightModal">{{ $c->contact_name }}</a>
                        @if ($c->title)<span class="crm-muted">{{ $c->title }}</span>@endif
                        @foreach (array_filter(explode(',', (string) $c->contact_roles)) as $role)<span class="crm-badge">{{ Options::show('contact_role', $role) ?: $role }}</span>@endforeach
                        @if ($c->reports_to_id && isset($contactNames[$c->reports_to_id]))<span class="crm-muted">{{ __('→ reports to :v1', ['v1' => $contactNames[$c->reports_to_id]]) }}</span>@endif
                        @if (($c->contact_status ?? 'active') === 'left')<span class="crm-badge is-off">{{ __('Left') }}</span>@endif
                        <span class="crm-muted ml-auto">{{ $c->mobile ?: $c->phone }} {{ $c->email }}</span>
                    </div>
                @empty
                    <p class="crm-muted mb-0">{{ __('No contacts yet.') }}</p>
                @endforelse
                @if ($canEdit)<a href="{{ route('crm.people.create', ['account' => $a->user_id]) }}" class="btn btn-outline-primary btn-sm openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Add contact') }}</a>@endif
            </div>
        </div>

        {{-- leads --}}
        <div class="crm-card"><div class="crm-card-head"><h5>{{ __('Leads') }}</h5><p>{{ __(':v1 open · :v2 closed (latest)', ['v1' => $openLeads->count(), 'v2' => $pastLeads->count()]) }}</p></div>
            <div class="crm-card-body">
                @forelse ($openLeads->concat($pastLeads) as $l)
                    <div class="d-flex flex-wrap align-items-center mb-2" style="gap: 8px">
                        <a href="{{ route('crm.leads.show', $l->id) }}" class="openRightModal f-w-500">{{ $l->number }}</a>
                        <span class="ld-status" style="--c: {{ Leads::STATUSES[$l->status][1] }}">{{ __t(Leads::STATUSES[$l->status][0]) }}</span>
                        <span class="crm-muted">{{ Leads::lines()[$l->service_line] ?? $l->service_line }}{{ $l->estimated_value !== null ? ' · ' . $l->currency . ' ' . \AppModules\Crm\Support\Money::num((float) $l->estimated_value, 0, $l->currency) : '' }}</span>
                        @if (in_array($l->status, Leads::OPEN, true) && $l->next_action)<span class="crm-muted ml-auto">{{ __('Next: :v1 :v2', ['v1' => $l->next_action, 'v2' => $d($l->next_action_date)]) }}</span>@endif
                    </div>
                @empty
                    <p class="crm-muted mb-0">{{ __('No leads linked to this account.') }}</p>
                @endforelse
            </div>
        </div>

        @include('crmengage::accounts.sales')

        {{-- tenders (phase 3) --}}
        @if (class_exists(\AppModules\CrmTenders\Services\Tenders::class))
            @php $acTenders = \AppModules\CrmTenders\Services\Tenders::query()->where('t.client_id', $a->user_id)->orderByDesc('t.deadline_at')->limit(10)->get(); @endphp
            <div class="crm-card"><div class="crm-card-head d-flex align-items-center"><div class="mr-auto"><h5>{{ __('Tenders') }}</h5>
                    <p>{{ __(':v1 open · :v2 awarded', ['v1' => $acTenders->whereIn('status', \AppModules\CrmTenders\Services\Tenders::OPEN)->count(), 'v2' => $acTenders->where('status', 'awarded')->count()]) }}</p></div>
                    @if ($canEdit && \AppModules\CrmTenders\Services\TenderAccess::canAdd())<a href="{{ route('crm.tenders.create', ['client' => $a->user_id]) }}" class="btn btn-outline-secondary btn-sm openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Register') }}</a>@endif</div>
                <div class="crm-card-body">
                    @forelse ($acTenders as $tn)
                        <div class="d-flex flex-wrap align-items-center mb-2" style="gap: 8px">
                            <a href="{{ route('crm.tenders.show', $tn->id) }}" class="openRightModal f-w-500">{{ $tn->number }}</a>
                            <span class="ld-status" style="--c: {{ \AppModules\CrmTenders\Services\Tenders::STATUSES[$tn->status][1] }}">{{ __t(\AppModules\CrmTenders\Services\Tenders::STATUSES[$tn->status][0]) }}</span>
                            <span class="crm-muted text-truncate" style="max-width: 220px">{{ $tn->title }}</span>
                            <span class="crm-muted ml-auto">{{ __('due') }} {{ \Carbon\Carbon::parse($tn->deadline_at)->timezone($tz)->translatedFormat('d M Y') }}</span>
                        </div>
                    @empty
                        <p class="crm-muted mb-0">{{ __('No tenders with this account.') }}</p>
                    @endforelse
                </div>
            </div>
        @endif

        {{-- money --}}
        <div class="crm-card"><div class="crm-card-head"><h5>{{ __('Projects and invoices') }}</h5><p>{{ __('Delivery and money with this account.') }}</p></div>
            <div class="crm-card-body">
                @forelse ($money as $m)
                    <div class="d-flex flex-wrap mb-2" style="gap: 18px">
                        <div><b>{{ $m->currency }} {{ \AppModules\Crm\Support\Money::num((float) $m->invoiced, 0, $m->currency) }}</b> <span class="crm-muted">{{ __('invoiced') }}</span></div>
                        <div><b>{{ \AppModules\Crm\Support\Money::num((float) $m->received, 0, $m->currency) }}</b> <span class="crm-muted">{{ __('received') }}</span></div>
                        <div><b>{{ \AppModules\Crm\Support\Money::num((float) $m->outstanding, 0, $m->currency) }}</b> <span class="crm-muted">{{ __('outstanding') }}</span></div>
                        <div><b class="{{ (float) $m->overdue > 0 ? 'text-danger' : '' }}">{{ \AppModules\Crm\Support\Money::num((float) $m->overdue, 0, $m->currency) }}</b> <span class="crm-muted">{{ __('overdue') }}</span></div>
                    </div>
                @empty
                    <p class="crm-muted">{{ __('No invoices yet.') }}</p>
                @endforelse
                @foreach ($projects as $p)
                    <div class="d-flex flex-wrap mb-1" style="gap: 8px"><span class="f-w-500">{{ $p->project_short_code ? $p->project_short_code . ' · ' : '' }}{{ $p->project_name }}</span><span class="crm-badge">{{ ucwords($p->status) }}</span>
                        <span class="crm-muted ml-auto">{{ $d($p->start_date) }}{{ $p->deadline ? ' - ' . $d($p->deadline) : '' }}</span></div>
                @endforeach
                @if ($projects->isEmpty())<p class="crm-muted mb-0">{{ __('No projects yet.') }}</p>@endif
            </div>
        </div>

        {{-- vendor empanelment --}}
        <div class="crm-card"><div class="crm-card-head d-flex align-items-center"><div class="mr-auto"><h5>{{ __('Vendor registration') }}</h5><p>{{ __('Empanelment with this client: status, vendor ID, certificate, renewal.') }}</p></div>
                @if ($canEdit)<a href="{{ route('crm.empanelment.create', ['client' => $a->user_id]) }}" class="btn btn-outline-secondary btn-sm text-nowrap openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Add') }}</a>@endif</div>
            <div class="crm-card-body">
                @forelse ($empanelments as $e)
                    <div class="d-flex flex-wrap align-items-center mb-2" style="gap: 8px">
                        <a href="{{ route('crm.empanelment.show', $e->id) }}" class="openRightModal f-w-500">{{ __t(Empanelments::TYPES[$e->registration_type] ?? $e->registration_type) }}</a>
                        <span class="ld-status" style="--c: {{ Empanelments::STATUSES[$e->status][1] }}">{{ __t(Empanelments::STATUSES[$e->status][0]) }}</span>
                        @if ($e->vendor_code)<span class="crm-code">{{ $e->vendor_code }}</span>@endif
                        <span class="crm-muted ml-auto">{{ $e->certificate_expiry ? __('Certificate to') . ' ' . $d($e->certificate_expiry) : '' }}{{ $e->renewal_due ? ' · ' . __('renew') . ' ' . $d($e->renewal_due) : '' }}</span>
                    </div>
                @empty
                    <p class="crm-muted mb-0">{{ __('Not registered as a vendor with this client.') }}</p>
                @endforelse
            </div>
        </div>

        {{-- meetings --}}
        <div class="crm-card"><div class="crm-card-head"><h5>{{ __('Meetings') }}</h5><p>{{ __(':v1 planned · :v2 held', ['v1' => $meetings->where('status', 'planned')->count(), 'v2' => $meetings->where('status', 'done')->count()]) }}</p></div>
            <div class="crm-card-body">
                @forelse ($meetings->take(8) as $m)
                    <div class="d-flex flex-wrap mb-2" style="gap: 8px"><span class="f-w-500">{{ $m->title }}</span>
                        <span class="crm-badge {{ $m->status === 'cancelled' ? 'is-off' : '' }}" data-v="{{ $m->status === 'done' ? 'active' : ($m->status === 'planned' ? 'prospect' : '') }}">{{ ucfirst($m->status) }}</span>
                        <span class="crm-muted ml-auto">{{ \Carbon\Carbon::parse($m->starts_at)->timezone($tz)->translatedFormat('d M Y, H:i') }}</span></div>
                @empty
                    <p class="crm-muted mb-0">{{ __('No meetings yet.') }}</p>
                @endforelse
                <a href="{{ $panel }}?tab=meetings" class="openRightModal f-13">{{ __('Plan a meeting') }}</a>
            </div>
        </div>
    </div>

    {{-- timeline + files --}}
    <div class="eg-grid2 mt-3">
        <div class="crm-card"><div class="crm-card-head d-flex align-items-center"><div class="mr-auto"><h5>{{ __('Timeline') }}</h5><p>{{ __('Every activity on the account and its leads.') }}</p></div>
                @if ($canEdit)<a href="{{ route('crm.quick-log', ['account', $a->user_id]) }}?back={{ urlencode($self) }}" class="btn btn-outline-secondary btn-sm openRightModal">{{ __('Log activity') }}</a>@endif</div>
            <div class="crm-card-body">
                <ul class="crm-timeline">
                    @forelse ($activities as $act)
                        <li><span class="crm-dot"></span>
                            <div class="crm-when">{{ \Carbon\Carbon::parse($act->happened_at)->timezone($tz)->translatedFormat('d M Y, H:i') }} · {{ Options::show('activity_type', $act->type) ?: $act->type }} · {{ $act->by_name }}
                                @if ($act->subject_type === 'lead') · <a href="{{ route('crm.leads.show', $act->subject_id) }}" class="openRightModal">{{ __('lead') }}</a>@endif</div>
                            <div class="crm-what">{{ \Illuminate\Support\Str::limit($act->summary, 300) }}</div>
                            @if ($act->next_action)<span class="crm-next"><i class="fa fa-flag mr-1"></i>{{ $act->next_action }} · {{ $d($act->next_action_date) }}</span>@endif
                        </li>
                    @empty
                        <li class="crm-muted">{{ __('Nothing logged yet.') }}</li>
                    @endforelse
                </ul>
            </div>
        </div>
        <div class="crm-card"><div class="crm-card-head"><h5>{{ __('Files') }} <span class="crm-muted">({{ $files->count() }})</span></h5></div>
            <div class="crm-card-body">
                @forelse ($files as $f)
                    <div class="d-flex mb-2" style="gap: 8px"><a href="{{ route('crm.files.download', $f->id) }}" download><i class="fa fa-file mr-1"></i>{{ $f->name }}</a>
                        <span class="crm-muted ml-auto">{{ \AppModules\Crm\Services\Files::size((int) $f->size) }}</span></div>
                @empty
                    <p class="crm-muted mb-0">{{ __('No files.') }}</p>
                @endforelse
                <a href="{{ $panel }}?tab=files" class="openRightModal f-13">{{ __('Add a file') }}</a>
            </div>
        </div>
    </div>
</div>
@if ($canEdit)
<script>
    $(function () {
        $('#eg-set-group').on('click', function (e) {
            e.preventDefault();
            var options = { '': '- No group -', '__new': '+ New group...' };
            @foreach ($groups as $g) options['{{ $g->id }}'] = @json($g->name); @endforeach
            Swal.fire({ title: {!! json_encode(__('Parent group')) !!}, input: 'select', inputOptions: options, inputValue: '{{ $group->id ?? '' }}', showCancelButton: true, confirmButtonText: {!! json_encode(__('Save')) !!},
                customClass: { confirmButton: 'btn btn-primary mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false })
                .then(function (res) {
                    if (!res.isConfirmed) { return; }
                    var send = function (data) {
                        $.easyAjax({ url: '{{ route('crm.accounts.group', $a->user_id) }}', type: 'POST', blockUI: true, data: $.extend({ _token: '{{ csrf_token() }}' }, data),
                            success: function (r) { if (r.status === 'success') { PageSwap.reload(); } } });
                    };
                    if (res.value !== '__new') { send({ group_id: res.value }); return; }
                    Swal.fire({ title: {!! json_encode(__('New group')) !!}, input: 'text', inputPlaceholder: {!! json_encode(__('e.g. Larsen & Toubro group')) !!}, showCancelButton: true, confirmButtonText: {!! json_encode(__('Create')) !!},
                        customClass: { confirmButton: 'btn btn-primary mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false })
                        .then(function (r2) { if (r2.isConfirmed && r2.value) { send({ new_group: r2.value }); } });
                });
        });
    });
</script>
@endif
@endsection
