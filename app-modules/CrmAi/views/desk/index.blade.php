@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
@include('crmai::styles')
@php
    use AppModules\CrmOpportunities\Services\Opportunities;
    $tz = company()->timezone;
    $fmt = company()->date_format;
    $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->translatedFormat($fmt) : '';
    $url = fn ($extra = []) => route('crm-ai.desk', array_filter(['tab' => $tab, 'owner' => $owner ?: null] + $extra));
    $money = fn ($v, $c = 'INR') => trim($c . ' ' . \AppModules\Crm\Support\Money::num((float) $v, 0, $c));
@endphp
{{-- Sales -> AI desk (CRM AI phases 2 and 3): next steps to accept, deals at risk, enquiry e-mails, the monthly review. --}}
<div class="content-wrapper" data-swap-links>
    <div class="crm-card">
        <div class="crm-card-head d-flex flex-wrap align-items-center" style="gap: 10px">
            <div class="mr-auto">
                <h5><i class="fa fa-magic cai-spark mr-1"></i>{{ __('AI desk') }}</h5>
                <p>{{ __('Suggestions made each night from the CRM: check them, change them if needed, and accept. Nothing changes until you do.') }}</p>
            </div>
            @if ($isManager && $people->isNotEmpty())
                <form method="GET" action="{{ route('crm-ai.desk') }}" class="d-flex" onchange="PageSwap.submit(this)">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    @if ($tab === 'review')<input type="hidden" name="month" value="{{ $month }}">@endif
                    <select name="owner" class="form-control form-control-sm" style="min-width: 180px" aria-label="{{ __('Person') }}">
                        <option value="">{{ $tab === 'review' ? __('Whole team') : __('Everyone') }}</option>
                        @foreach ($people as $id => $name)<option value="{{ $id }}" @selected($owner === (int) $id)>{{ $name }}</option>@endforeach
                    </select>
                </form>
            @endif
            @if (Route::has('crm-ai.settings') && \AppModules\Crm\Services\CrmAccess::canManageSettings())
                <a href="{{ route('crm-ai.settings') }}" class="btn btn-secondary rounded f-14"><i class="fa fa-cog mr-1"></i>{{ __('AI helpers') }}</a>
            @endif
        </div>
        <div class="px-4 pt-2">
            <div class="crm-tabs">
                @foreach ($tabs as $k => $label)
                    <a href="{{ route('crm-ai.desk', array_filter(['tab' => $k, 'owner' => $owner ?: null])) }}" class="{{ $tab === $k ? 'is-active' : '' }}">{{ __($label) }}
                        @if (($counts[$k] ?? 0) > 0)<span class="crm-count">{{ $counts[$k] }}</span>@endif</a>
                @endforeach
            </div>
        </div>
        <div class="crm-card-body pt-2">

        @if ($tab === 'steps')
            <div class="d-flex flex-wrap align-items-center mb-3" style="gap: 8px">
                <span class="crm-muted f-13 mr-auto">{{ __('Leads and deals whose next step is overdue or missing, or with no contact for a while. AI words the biggest ones.') }}</span>
                @if ($isManager)
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="cai-run"><i class="fa fa-sync-alt mr-1"></i>{{ __('Make today\'s list now') }}</button>
                @endif
            </div>
            @forelse ($items as $s)
                @php
                    $isLead = $s->subject_type === 'lead';
                    $link = $isLead ? route('crm.leads.show', $s->subject_id) : route('crm.opportunities.show', $s->subject_id);
                    $title = $isLead ? $s->lead_number . ' · ' . $s->lead_company : $s->opp_number . ' · ' . $s->opp_name;
                    $now = $isLead ? $s->lead_next : $s->opp_next;
                    $nowDate = $isLead ? $s->lead_next_date : $s->opp_next_date;
                @endphp
                <div class="cai-card {{ $s->kind === 'risk' ? 'border-danger' : '' }}" data-s="{{ $s->id }}">
                    <div class="d-flex flex-wrap align-items-center" style="gap: 8px">
                        @if ($s->kind === 'risk')<span class="cai-risk-badge is-high"><i class="fa fa-heartbeat"></i>{{ __('Risk') }} {{ $s->score }}</span>@endif
                        <a href="{{ $link }}" class="openRightModal f-w-500 text-dark">{{ $title }}</a>
                        <span class="crm-muted f-12">{{ $isLead ? __('Lead') : __('Deal') }}@if ($isManager) · {{ $s->owner_name ?: '--' }}@endif</span>
                        @if ($s->mode === 'ai')<span class="cai-mode">{{ __('AI') }}</span>@endif
                        @php $msgTo = $isLead ? ['lead', $s->subject_id] : ($s->opp_client ? ['account', $s->opp_client] : null); @endphp
                        @if ($msgTo && Route::has('crm.contact'))<a href="{{ route('crm.contact', $msgTo) }}" class="openRightModal f-12 ml-auto"><i class="fab fa-whatsapp mr-1"></i>{{ __('Write a message') }}</a>@endif
                        <a href="javascript:;" class="crm-muted f-12 {{ $msgTo ? '' : 'ml-auto' }} cai-dismiss" title="{{ __('Remove from the list') }}"><i class="fa fa-times"></i></a>
                    </div>
                    @if ($s->kind === 'risk')
                        <ul class="mb-0 mt-1 pl-3 f-13 text-danger">@foreach (array_filter(explode('; ', (string) $s->reason)) as $r)<li>{{ $r }}</li>@endforeach</ul>
                    @else
                        <div class="crm-muted f-12 mt-1">{{ $s->reason }}@if ($now){{ $s->reason ? ' · ' : '' }}{{ __('Now:') }} {{ $now }}{{ $nowDate ? ' (' . $d($nowDate) . ')' : '' }}@endif</div>
                        <div class="cai-row">
                            <input type="text" class="form-control form-control-sm cai-s-text" style="flex: 1 1 260px" maxlength="191" value="{{ $s->text }}" aria-label="{{ __('Next step') }}">
                            <input type="date" class="form-control form-control-sm cai-s-date" style="width: 160px" min="{{ now($tz)->toDateString() }}" value="{{ $s->due_date && $s->due_date >= now($tz)->toDateString() ? $s->due_date : now($tz)->toDateString() }}" aria-label="{{ __('When') }}">
                            <button type="button" class="btn btn-sm btn-primary cai-accept"><i class="fa fa-check mr-1"></i>{{ __('Accept') }}</button>
                        </div>
                    @endif
                </div>
            @empty
                <div class="crm-note"><i class="fa fa-check-circle text-success mr-1"></i>{{ __('Nothing waiting. Every lead and deal has a next step on time.') }}</div>
            @endforelse

        @elseif ($tab === 'leads')
            <p class="crm-muted f-13">{{ __('Open leads in the order to call them: the fit score plus timing - a new enquiry not yet called, a follow-up due, the client\'s decision date, a recent good conversation and the value. 60+ is "Call today".') }}</p>
            <div class="table-responsive">
                <table class="crm-table">
                    <thead><tr><th>{{ __('Priority') }}</th><th>{{ __('Lead') }}</th><th>{{ __('Status') }}</th><th class="text-right">{{ __('Value') }}</th><th>{{ __('Owner') }}</th><th>{{ __('Why') }}</th></tr></thead>
                    <tbody>
                        @forelse ($leads as $l)
                            <tr>
                                <td><span class="cai-risk-badge is-{{ ['today' => 'high', 'week' => 'medium', 'later' => 'low'][$l->priority['level']] }}">{{ $l->priority['score'] }} · {{ __(\AppModules\CrmAi\Services\LeadPriority::LEVELS[$l->priority['level']]) }}</span></td>
                                <td><a href="{{ route('crm.leads.show', $l->id) }}" class="openRightModal f-w-500">{{ $l->number }}</a><div class="f-13">{{ $l->company_name ?: trim($l->first_name . ' ' . $l->last_name) }}</div>
                                    @if ($l->next_action)<div class="crm-muted f-12">{{ __('Next:') }} {{ $l->next_action }}{{ $l->next_action_date ? ' (' . \Carbon\Carbon::parse($l->next_action_date)->translatedFormat($fmt) . ')' : '' }}</div>@endif</td>
                                <td class="text-nowrap">{{ __t(\AppModules\CrmLeads\Services\Leads::STATUSES[$l->status][0] ?? ucfirst($l->status)) }}</td>
                                <td class="text-right text-nowrap">{{ (float) $l->estimated_value > 0 ? $money($l->estimated_value, $l->currency) : '--' }}</td>
                                <td>{{ $l->owner_name ?: '--' }}</td>
                                <td class="f-12">{!! $l->priority['reasons'] ? '<ul class="mb-0 pl-3">' . collect($l->priority['reasons'])->map(fn ($r) => '<li>' . e($r) . '</li>')->implode('') . '</ul>' : '<span class="crm-muted">--</span>' !!}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="crm-muted">{{ __('No open leads.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

        @elseif ($tab === 'risk')
            <p class="crm-muted f-13">{{ __('Open deals scored from what the CRM knows: overdue steps, no contact, close date passed, stuck in a stage, quote waiting or expired. 60+ is high.') }}</p>
            <div class="table-responsive">
                <table class="crm-table">
                    <thead><tr><th>{{ __('Risk') }}</th><th>{{ __('Deal') }}</th><th>{{ __('Stage') }}</th><th class="text-right">{{ __('Value') }}</th><th>{{ __('Owner') }}</th><th>{{ __('Why') }}</th></tr></thead>
                    <tbody>
                        @forelse ($deals as $o)
                            <tr>
                                <td><span class="cai-risk-badge is-{{ $o->risk['level'] }}">{{ $o->risk['score'] }} · {{ __(ucfirst($o->risk['level'])) }}</span></td>
                                <td><a href="{{ route('crm.opportunities.show', $o->id) }}" class="openRightModal f-w-500">{{ $o->number }}</a><div class="f-13">{{ $o->name }}</div><div class="crm-muted f-12">{{ $o->client_name }}</div></td>
                                <td class="text-nowrap">{{ __(Opportunities::STAGES[$o->stage][0] ?? $o->stage) }}</td>
                                <td class="text-right text-nowrap">{{ $money($o->estimated_value, $o->currency) }}</td>
                                <td>{{ $o->owner_name ?: '--' }}</td>
                                <td class="f-12">{!! $o->risk['reasons'] ? '<ul class="mb-0 pl-3">' . collect($o->risk['reasons'])->map(fn ($r) => '<li>' . e($r) . '</li>')->implode('') . '</ul>' : '<span class="crm-muted">' . e(__('Nothing worrying found.')) . '</span>' !!}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="crm-muted">{{ __('No open deals.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

        @elseif ($tab === 'inbox')
            <div class="d-flex flex-wrap align-items-center mb-3" style="gap: 8px">
                <div class="crm-tabs mb-0 mr-auto" style="border: 0">
                    <a href="{{ route('crm-ai.desk', ['tab' => 'inbox']) }}" class="{{ $view === 'new' ? 'is-active' : '' }}">{{ __('Waiting') }}</a>
                    <a href="{{ route('crm-ai.desk', ['tab' => 'inbox', 'view' => 'done']) }}" class="{{ $view === 'done' ? 'is-active' : '' }}">{{ __('Handled') }}</a>
                </div>
                <span class="crm-muted f-12">
                    @if (\AppModules\CrmAi\Services\Inbox::ready())
                        {{ $mail['username'] }} · {{ $mail['last_fetched'] ? __('read :when', ['when' => \Carbon\Carbon::parse($mail['last_fetched'])->timezone($tz)->format($fmt . ' H:i')]) : __('not read yet') }}
                    @else
                        {{ __('The enquiry mailbox is not set up (CRM Settings → AI helpers).') }}
                    @endif
                </span>
                @if (\AppModules\Crm\Services\CrmAccess::canManageSettings() && \AppModules\CrmAi\Services\Inbox::ready())
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="cai-fetch"><i class="fa fa-inbox mr-1"></i>{{ __('Read the mailbox now') }}</button>
                @endif
            </div>
            <div class="table-responsive">
                <table class="crm-table">
                    <thead><tr><th>{{ __('Received') }}</th><th>{{ __('From') }}</th><th>{{ __('Subject') }}</th><th>{{ __('Found') }}</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($rows as $r)
                            @php $f = json_decode((string) $r->fields, true) ?: []; @endphp
                            <tr data-i="{{ $r->id }}">
                                <td class="text-nowrap f-13">{{ $r->received_at ? \Carbon\Carbon::parse($r->received_at)->timezone($tz)->format($fmt . ' H:i') : '' }}</td>
                                <td class="f-13">{{ $r->from_name ?: '' }}<div class="crm-muted f-12">{{ $r->from_email }}</div></td>
                                <td class="f-13" style="max-width: 320px"><a href="{{ route('crm-ai.inbox.show', $r->id) }}" class="openRightModal">{{ $r->subject ?: __('(no subject)') }}</a>
                                    <div class="crm-muted f-12">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', (string) $r->body), 110) }}</div></td>
                                <td class="f-12">{{ trim(implode(' · ', array_filter([$f['company_name'] ?? null, trim(($f['first_name'] ?? '') . ' ' . ($f['last_name'] ?? '')), $f['mobile'] ?? null]))) ?: '--' }}
                                    @if ($r->status === 'duplicate' && $r->lead_id)<div><span class="cai-risk-badge is-medium">{{ __('Already a lead') }}</span> <a href="{{ route('crm.leads.show', $r->lead_id) }}" class="openRightModal">{{ $r->lead_number }}</a></div>@endif
                                    @if ($r->status === 'lead')<div class="crm-muted">{{ __('Opened as a lead by :name', ['name' => $r->handled_name]) }}@if ($r->lead_id) · <a href="{{ route('crm.leads.show', $r->lead_id) }}" class="openRightModal">{{ $r->lead_number }}</a>@endif</div>@endif
                                    @if ($r->status === 'ignored')<div class="crm-muted">{{ $r->handled_name ? __('Ignored by :name', ['name' => $r->handled_name]) : __('Skipped (not an enquiry)') }}</div>@endif
                                </td>
                                <td class="text-right text-nowrap">
                                    @if ($view === 'new')
                                        <button type="button" class="btn btn-sm btn-primary cai-lead"><i class="fa fa-plus mr-1"></i>{{ __('Make lead') }}</button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary cai-ignore">{{ __('Ignore') }}</button>
                                    @else
                                        <button type="button" class="btn btn-sm btn-outline-secondary cai-restore">{{ __('Back to waiting') }}</button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="crm-muted">{{ $view === 'new' ? __('No enquiries waiting.') : __('Nothing handled yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

        @elseif ($tab === 'alike')
            @include('crmai::desk.alike')

        @else
            @php $rv = $review; $n = $rv->data['now'] ?? []; $p = $rv->data['prev'] ?? []; @endphp
            <form method="GET" action="{{ route('crm-ai.desk') }}" class="d-flex flex-wrap align-items-center mb-3" style="gap: 8px" onchange="PageSwap.submit(this)">
                <input type="hidden" name="tab" value="review">
                @if ($owner)<input type="hidden" name="owner" value="{{ $owner }}">@endif
                <select name="month" class="form-control form-control-sm" style="width: 170px" aria-label="{{ __('Month') }}">
                    @foreach ($months as $m)<option value="{{ $m }}" @selected($m === $month)>{{ \Carbon\Carbon::parse($m . '-01')->translatedFormat('F Y') }}</option>@endforeach
                </select>
                <span class="crm-muted f-13 mr-auto">{{ $who ? ($people[$who] ?? user()->name) : __('Whole team') }}</span>
                <button type="button" class="btn btn-sm cai-btn" id="cai-review"><i class="fa fa-magic mr-1"></i>{{ $rv ? __('Build again') : __('Build the review') }}</button>
            </form>
            @if (!$rv)
                <div class="crm-note"><i class="fa fa-info-circle mr-1"></i>{{ __('Not built yet for this month. It is built on the 1st of each month, or now with the button.') }}</div>
            @else
                <div class="cai-brief">
                    <div class="cai-headline">{{ $rv->summary['headline'] ?? '' }} <span class="cai-mode {{ $rv->mode === 'ai' ? '' : 'is-plain' }} ml-1">{{ $rv->mode === 'ai' ? __('AI') : __('Without AI') }}</span></div>
                    @if (!empty($rv->summary['note']))<div class="crm-muted f-12 mt-1">{{ __($rv->summary['note']) }}</div>@endif
                    <div class="row">
                        <div class="col-md-4">@if (!empty($rv->summary['went_well']))<h5><i class="fa fa-thumbs-up mr-1"></i>{{ __('Went well') }}</h5><ul class="cai-next">@foreach ($rv->summary['went_well'] as $x)<li>{{ $x }}</li>@endforeach</ul>@endif</div>
                        <div class="col-md-4">@if (!empty($rv->summary['watch']))<h5><i class="fa fa-exclamation-triangle mr-1"></i>{{ __('Watch out') }}</h5><ul class="cai-risk">@foreach ($rv->summary['watch'] as $x)<li>{{ $x }}</li>@endforeach</ul>@endif</div>
                        <div class="col-md-4">@if (!empty($rv->summary['actions']))<h5><i class="fa fa-flag mr-1"></i>{{ __('Next month') }}</h5><ul>@foreach ($rv->summary['actions'] as $x)<li>{{ $x }}</li>@endforeach</ul>@endif</div>
                    </div>
                    <h5>{{ __('The figures') }}</h5>
                    <div class="table-responsive">
                        <table class="crm-table">
                            <thead><tr><th></th><th class="text-right">{{ \Carbon\Carbon::parse($month . '-01')->translatedFormat('M Y') }}</th><th class="text-right">{{ \Carbon\Carbon::parse($month . '-01')->subMonth()->translatedFormat('M Y') }}</th></tr></thead>
                            <tbody>
                                @foreach (['leads_in' => 'New leads', 'leads_converted' => 'Leads converted', 'deals_new' => 'New deals', 'deals_won' => 'Deals won', 'deals_won_value' => 'Value won',
                                    'deals_lost' => 'Deals lost', 'win_rate' => 'Win rate %', 'quotes_sent' => 'Quotes sent', 'quotes_accepted' => 'Quotes accepted', 'pos' => 'Purchase orders',
                                    'pos_value' => 'Purchase order value', 'tenders_submitted' => 'Tenders submitted', 'tenders_won' => 'Tenders won', 'activities' => 'Activities logged',
                                    'meetings' => 'Meetings and visits', 'pipeline_value' => 'Open pipeline (now)', 'overdue_now' => 'Follow-ups overdue (now)'] as $k => $label)
                                    @continue(!array_key_exists($k, $n))
                                    <tr><td>{{ __($label) }}</td><td class="text-right"><b>{{ $n[$k] === null ? '--' : \AppModules\Crm\Support\Money::num((float) $n[$k]) }}</b></td><td class="text-right crm-muted">{{ ($p[$k] ?? null) === null ? '--' : \AppModules\Crm\Support\Money::num((float) $p[$k]) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if (!empty($n['leads_by_source']))<h5>{{ __('Leads by source') }}</h5><ul>@foreach ($n['leads_by_source'] as $x)<li>{{ $x['source'] }}: {{ $x['n'] }}</li>@endforeach</ul>@endif
                    @if (!empty($n['loss_reasons']))<h5>{{ __('Why deals were lost') }}</h5><ul>@foreach ($n['loss_reasons'] as $x)<li>{{ $x['reason'] }}: {{ $x['n'] }}</li>@endforeach</ul>@endif
                    @if (!empty($n['by_person']))<h5>{{ __('Activity by person') }}</h5><ul>@foreach ($n['by_person'] as $x)<li>{{ $x['name'] }}: {{ $x['activities'] }}</li>@endforeach</ul>@endif
                </div>
            @endif
            @include('crmai::desk.winloss')
        @endif
        </div>
    </div>
</div>
<script>
    $(function () {
        var post = function (url, data, done, $btn) { caiPost(url, data || {}, done || function (r) { if (r.message) { Swal.fire({ icon: 'success', text: r.message, timer: 1400, showConfirmButton: false }); } PageSwap.reload(); }, $btn); };
        $('#cai-run').on('click', function () { post(@json(route('crm-ai.desk.run')), {}, null, $(this)); });
        $('.cai-accept').on('click', function () {
            var $c = $(this).closest('[data-s]');
            post(@json(url('account/crm/ai/steps')) + '/' + $c.data('s') + '/accept', { text: $c.find('.cai-s-text').val(), date: $c.find('.cai-s-date').val() },
                function () { $c.slideUp(150, function () { $c.remove(); }); }, $(this));
        });
        $('.cai-dismiss').on('click', function () {
            var $c = $(this).closest('[data-s]');
            post(@json(url('account/crm/ai/steps')) + '/' + $c.data('s') + '/dismiss', {}, function () { $c.slideUp(150, function () { $c.remove(); }); });
        });
        $('#cai-fetch').on('click', function () { post(@json(route('crm-ai.inbox.fetch')), {}, null, $(this)); });
        $('.cai-lead').on('click', function () {
            var $tr = $(this).closest('[data-i]');
            post(@json(url('account/crm/ai/inbox')) + '/' + $tr.data('i') + '/lead', {}, function (r) { $tr.remove(); caiOpenPanel(r.url); }, $(this));
        });
        $('.cai-ignore').on('click', function () { var $tr = $(this).closest('[data-i]'); post(@json(url('account/crm/ai/inbox')) + '/' + $tr.data('i') + '/ignore', {}, function () { $tr.remove(); }); });
        $('.cai-restore').on('click', function () { var $tr = $(this).closest('[data-i]'); post(@json(url('account/crm/ai/inbox')) + '/' + $tr.data('i') + '/restore', {}, function () { $tr.remove(); }); });
        $('#cai-review').on('click', function () { post(@json(route('crm-ai.review')), { month: @json($month ?? ''), owner: @json($owner ?: '') }, null, $(this)); });
    });
</script>
@endsection
