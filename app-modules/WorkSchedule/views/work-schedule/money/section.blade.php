{{-- Project -> Profitability, below the numbers (included when app-modules/WorkSchedule is present; added 2026-12-14):
     billing milestones (ready to bill when their Epic is delivered, raise / link the invoice), the project's expenses
     (add one, claims waiting approval), and the staff cost settings (contract rates, paid overtime, margin alert).
     Same viewers as the tab (ProjectFinance::canSee). Amounts before GST. --}}
@php
    use AppModules\WorkSchedule\Services\Billing;
    $fmtDate = company()->date_format;
    $inr = fn ($v) => '₹' . number_format((float) $v);
    $milestones = Billing::forProject($project);
    $budget = (float) $project->project_budget;
    $planned = (float) $milestones->sum('amount');
    $billed = (float) $milestones->whereIn('state', ['invoiced', 'draft'])->sum('amount');
    $toBill = $milestones->where('state', 'ready');
    $canInvoice = Route::has('invoices.create') && class_exists(\AppModules\Finance\Services\GstInvoice::class) && \AppModules\Finance\Services\GstInvoice::canUse();
    $canExpense = Route::has('finance.expenses.create');
    $isFinance = $canExpense && class_exists(\AppModules\Finance\Services\Expenses::class) && \AppModules\Finance\Services\Expenses::isFinance();

    $expenses = DB::table('expenses as e')->leftJoin('expenses_category as c', 'c.id', '=', 'e.category_id')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
        ->where('e.project_id', $project->id)->orderByRaw("e.status = 'pending' desc")->orderByDesc('e.purchase_date')->orderByDesc('e.id')->limit(12)
        ->get(['e.id', 'e.item_name', 'e.purchase_date', 'e.price', 'e.status', 'e.kind', 'e.paid_at', 'c.category_name', 'c.cost_type', 'u.name as by_name']);
    $expTotals = DB::table('expenses')->where('project_id', $project->id)
        ->selectRaw("sum(case when status = 'approved' then price else 0 end) as approved, sum(case when status = 'pending' then price else 0 end) as waiting, sum(status = 'pending') as waiting_n, count(*) as n")->first();
    $state = function ($e) {
        if ($e->status === 'rejected') return ['Rejected', 'red'];
        if ($e->status === 'pending') return ['Waiting approval', 'amber'];
        if (($e->kind ?? 'company') === 'claim') return [$e->paid_at ? 'Reimbursed' : 'To reimburse', $e->paid_at ? 'green' : 'blue'];
        return [$e->paid_at ? 'Paid' : 'To pay', $e->paid_at ? 'green' : 'blue'];
    };
@endphp
<div class="wsm" data-swap-links>
    {{-- Billing milestones --}}
    <div class="rc-list-card mb-3">
        <div class="wsm-head">
            <div>
                <h5><i class="fa fa-flag-checkered mr-1"></i>{{ __('Billing milestones') }}</h5>
                <span class="wsm-sub">
                    @if ($milestones->isEmpty())
                        {{ __('Split the contract into parts to bill, e.g. one per Epic. Each is ready to bill when its Epic is delivered.') }}
                    @else
                        {{ __(':v1 in milestones', ['v1' => $inr($planned)]) }}@if ($budget > 0) {{ __('of the :v1 budget', ['v1' => $inr($budget)]) }}@endif
                        · {{ __(':v1 invoiced', ['v1' => $inr($billed)]) }}
                        @if ($toBill->isNotEmpty()) · <b class="wsm-amber">{{ __(':v1 ready to bill', ['v1' => $inr($toBill->sum('amount'))]) }}</b>@endif
                        @if ($budget > 0 && $planned > $budget + 0.5) · <b class="text-danger">{{ __('more than the budget') }}</b>@endif
                    @endif
                </span>
            </div>
            <div class="wsm-btns">
                <a href="{{ route('work-schedule.money.rates') }}" class="btn btn-secondary btn-sm openRightModal" title="{{ __('Contract rates, overtime and the margin alert') }}"><i class="fa fa-sliders-h mr-1"></i>{{ __('Cost settings') }}</a>
                <a href="{{ route('work-schedule.milestones.create', $project->id) }}" class="btn btn-primary btn-sm openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Add milestone') }}</a>
            </div>
        </div>
        @if ($milestones->isNotEmpty())
            <div class="table-responsive">
                <table class="pd-money pf-table">
                    <thead><tr><th>{{ __('Milestone') }}</th><th>{{ __('Due') }}</th><th>{{ __('Amount') }}</th><th>{{ __('Status') }}</th><th>{{ __('Invoice') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($milestones as $m)
                            @php [$label, $tone] = Billing::STATES[$m->state]; @endphp
                            <tr>
                                <td><b class="wsm-name">{{ $m->name }}</b>
                                    <small class="d-block text-dark-grey">
                                        @if ($m->epic_id)
                                            <i class="fa fa-layer-group mr-1"></i>{{ $m->epic ?? __('Epic removed') }} · {{ __(':v1 of :v2 done', ['v1' => $m->done, 'v2' => $m->total]) }}
                                        @else
                                            {{ __('marked delivered by hand') }}
                                        @endif
                                        @if ($m->delivered_at) · {{ __('delivered :v1', ['v1' => \Carbon\Carbon::parse($m->delivered_at)->format($fmtDate)]) }}@endif
                                    </small></td>
                                <td>{{ $m->due_on ? \Carbon\Carbon::parse($m->due_on)->format($fmtDate) : '—' }}</td>
                                <td>{{ $inr($m->amount) }}</td>
                                <td><span class="wsm-tag is-{{ $tone }}">{{ __($label) }}</span></td>
                                <td>
                                    @if ($m->invoice)
                                        <a href="{{ route('invoices.show', $m->invoice->id) }}">{{ $m->invoice->invoice_number ?: __('Draft') }}</a>
                                    @elseif ($canInvoice && $m->state === 'ready')
                                        <a href="{{ route('invoices.create', ['project' => $project->id, 'milestone' => $m->id]) }}" class="btn btn-primary btn-sm"><i class="fa fa-file-invoice mr-1"></i>{{ __('Raise invoice') }}</a>
                                    @elseif ($canInvoice)
                                        <a href="{{ route('invoices.create', ['project' => $project->id, 'milestone' => $m->id]) }}" class="text-dark-grey f-12" title="{{ __('Bill it before delivery, e.g. an advance') }}">{{ __('Invoice now') }}</a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="text-right text-nowrap">
                                    @if (!$m->epic_id && !$m->invoice_id)
                                        <a href="javascript:;" class="wsm-icon" data-wsm-post="{{ route('work-schedule.milestones.deliver', [$project->id, $m->id]) }}" data-undo="{{ $m->delivered_at ? 1 : 0 }}"
                                            title="{{ $m->delivered_at ? __('Back to planned') : __('Mark delivered') }}"><i class="fa {{ $m->delivered_at ? 'fa-undo' : 'fa-check' }}"></i></a>
                                    @endif
                                    <a href="{{ route('work-schedule.milestones.edit', [$project->id, $m->id]) }}" class="wsm-icon openRightModal" title="{{ __('Edit') }}"><i class="fa fa-pen"></i></a>
                                    @if (!$m->invoice_id)
                                        <a href="javascript:;" class="wsm-icon" data-wsm-del="{{ route('work-schedule.milestones.destroy', [$project->id, $m->id]) }}" title="{{ __('Delete') }}"><i class="fa fa-trash"></i></a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- The project's expenses --}}
    <div class="rc-list-card mb-3">
        <div class="wsm-head">
            <div>
                <h5><i class="fa fa-receipt mr-1"></i>{{ __('Project expenses') }}</h5>
                <span class="wsm-sub">{{ __(':v1 approved', ['v1' => $inr($expTotals->approved ?? 0)]) }}
                    @if ((int) ($expTotals->waiting_n ?? 0) > 0) · <b class="wsm-amber">{{ __(':v1 waiting approval (:v2)', ['v1' => $inr($expTotals->waiting), 'v2' => (int) $expTotals->waiting_n]) }}</b>@endif
                    · {{ __('only approved expenses count in the cost') }}</span>
            </div>
            @if ($canExpense)
                <div class="wsm-btns">
                    <a href="{{ route('finance.expenses.create', ['kind' => 'claim', 'project' => $project->id]) }}" class="btn btn-secondary btn-sm openRightModal" title="{{ __('An expense you paid yourself: it waits for approval') }}"><i class="fa fa-receipt mr-1"></i>{{ __('Claim') }}</a>
                    @if ($isFinance)
                        <a href="{{ route('finance.expenses.create', ['project' => $project->id]) }}" class="btn btn-primary btn-sm openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Add expense') }}</a>
                    @endif
                </div>
            @endif
        </div>
        @if ($expenses->isNotEmpty())
            <div class="table-responsive">
                <table class="pd-money pf-table">
                    <thead><tr><th>{{ __('Expense') }}</th><th>{{ __('Date') }}</th><th>{{ __('Amount') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($expenses as $e)
                            @php [$label, $tone] = $state($e); @endphp
                            <tr>
                                <td><b class="wsm-name">{{ $e->item_name }}</b>
                                    <small class="d-block text-dark-grey">{{ $e->category_name ?: __('No category') }}@if ($e->cost_type === 'shared') · {{ __('shared: spread as overhead') }}@endif · {{ $e->by_name }}</small></td>
                                <td>{{ \Carbon\Carbon::parse($e->purchase_date)->format($fmtDate) }}</td>
                                <td>{{ $inr($e->price) }}</td>
                                <td><span class="wsm-tag is-{{ $tone }}">{{ __($label) }}</span></td>
                                <td class="text-right">
                                    @if ($canExpense)
                                        <a href="{{ route('finance.expenses.show', $e->id) }}" class="{{ $e->status === 'pending' ? 'btn btn-primary btn-sm' : 'wsm-icon' }} openRightModal" title="{{ __('Open') }}">
                                            @if ($e->status === 'pending'){{ __('Decide') }}@else<i class="fa fa-chevron-right"></i>@endif</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ((int) $expTotals->n > $expenses->count() && Route::has('finance.expenses.index'))
                <div class="px-4 pb-3 f-13"><a href="{{ route('finance.expenses.index', ['project' => $project->id, 'show' => 'all', 'period' => 'all']) }}">{{ __('All :v1 expenses of this project', ['v1' => (int) $expTotals->n]) }}</a></div>
            @endif
        @else
            <p class="px-4 pb-3 mb-0 f-13 text-dark-grey">{{ __('No expenses entered against this project yet.') }}</p>
        @endif
    </div>
</div>

<style>
    .wsm-head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 10px; padding: 16px 16px 10px; }
    .wsm-head h5 { font-size: 15px; font-weight: 600; margin: 0 0 3px; color: #101828; }
    .wsm-sub { font-size: 12.5px; color: #667085; }
    .wsm-btns { display: flex; flex-wrap: wrap; gap: 8px; }
    .wsm-amber { color: #b54708; font-weight: 600; }
    .wsm-name { font-weight: 500; color: #101828; }
    .wsm .pf-table td:first-child { min-width: 200px; }
    .wsm .pf-table td { vertical-align: middle; }
    .wsm-icon { display: inline-block; padding: 4px 7px; color: #667085; }
    .wsm-icon:hover { color: var(--epic-blue, #cb6b4f); }
    .wsm-tag { display: inline-block; font-size: 11.5px; font-weight: 600; border-radius: 10px; padding: 2px 9px; white-space: nowrap; }
    .wsm-tag.is-grey { background: #f2f4f7; color: #475467; }
    .wsm-tag.is-amber { background: #fffaeb; color: #b54708; }
    .wsm-tag.is-blue { background: #eff8ff; color: #175cd3; }
    .wsm-tag.is-green { background: #ecfdf3; color: #067647; }
    .wsm-tag.is-red { background: #fef3f2; color: #b42318; }
</style>
<script>
    $(function () {
        var post = function (url, data) {
            $.easyAjax({ url: url, type: 'POST', blockUI: true, data: $.extend({ _token: '{{ csrf_token() }}' }, data || {}),
                success: function (r) { if (r.status === 'success') { PageSwap.reload(); } } });
        };
        $('.wsm').on('click', '[data-wsm-post]', function () { post($(this).data('wsm-post'), { undo: $(this).data('undo') }); });
        $('.wsm').on('click', '[data-wsm-del]', function () {
            var url = $(this).data('wsm-del');
            Swal.fire({ title: @json(__('Delete this milestone?')), icon: 'warning', showCancelButton: true, confirmButtonText: @json(__('Delete')), cancelButtonText: @json(__('Cancel')),
                customClass: { confirmButton: 'btn btn-primary mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false })
                .then(function (res) { if (res.isConfirmed) { post(url, { _method: 'DELETE' }); } });
        });
    });
</script>
