<?php

namespace AppModules\Finance\Http\Controllers;

use App\Helper\Reply;
use AppModules\Finance\Services\GstInvoice;
use AppModules\Finance\Services\Receivables;
use AppModules\Finance\Services\RecurringInvoices;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Finance -> Recurring Invoices: schedules made from an invoice (its lines and wording), with how often, when the
 * first one is dated, when it stops, and whether each one is a draft to check or issued straight away. The content
 * is the invoice's: to change it, edit a draft the schedule made, or make a new schedule from an updated invoice.
 * Who: the Invoices roles (MoneyController); deleting a schedule: Admin / CFO (Receivables::canUndo).
 */
class RecurringInvoiceController extends MoneyController
{
    public function index(Request $request)
    {
        abort_if(!RecurringInvoices::ready(), 404);
        RecurringInvoices::catchUp();

        $this->pageTitle = 'Recurring Invoices';
        $show = in_array($request->show, ['paused', 'finished', 'all'], true) ? $request->show : 'active';
        $this->schedules = DB::table('finance_recurring_invoices as r')
            ->leftJoin('projects as p', 'p.id', '=', 'r.project_id')
            ->leftJoin('invoices as i', 'i.id', '=', 'r.last_invoice_id')
            ->where('r.company_id', company()->id)
            ->when($show !== 'all', fn ($q) => $q->where('r.status', $show))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('r.name', 'like', "%$s%")->orWhere('r.template', 'like', '%' . trim(json_encode($s), '"') . '%')))
            ->orderByRaw("r.status = 'active' desc")->orderBy('r.next_date')->orderBy('r.id')
            ->select('r.*', 'p.project_name', 'i.invoice_number as last_number', 'i.status as last_status')
            ->paginate(in_array((int) $request->per_page, [25, 50, 100], true) ? (int) $request->per_page : 25)->withQueryString();
        $this->schedules->getCollection()->transform(function ($r) {
            $form = json_decode((string) $r->template, true) ?: [];
            $r->client = $form['client_name'] ?? '—';
            $r->amount = RecurringInvoices::total($r);

            return $r;
        });

        $active = DB::table('finance_recurring_invoices')->where('company_id', company()->id)->where('status', 'active')->get();
        $this->summary = [
            'active' => $active->count(),
            'monthly' => $active->sum(fn ($r) => RecurringInvoices::total($r) / (RecurringInvoices::MONTHS[$r->frequency] ?? 1)),
            'next30' => $active->filter(fn ($r) => $r->next_date && $r->next_date <= now()->addDays(30)->toDateString())->count(),
            'drafts' => DB::table('invoices')->where('company_id', company()->id)->whereNotNull('finance_recurring_id')->where('status', 'draft')->count(),
        ];
        $this->show = $show;

        return view('finance-money.recurring', $this->data);
    }

    /** A new schedule, from an invoice (?invoice=), else pick one. */
    public function create(Request $request)
    {
        abort_if(!RecurringInvoices::ready(), 404);
        $this->invoice = $request->invoice ? $this->templateInvoice((int) $request->invoice) : null;
        $this->schedule = null;
        $this->picks = $this->invoice ? collect() : DB::table('invoices')->where('company_id', company()->id)->whereNotIn('status', ['canceled'])
            ->orderByDesc('id')->limit(200)->get(['id', 'invoice_number', 'status', 'total', 'details', 'issue_date'])
            ->map(fn ($i) => (object) ['id' => $i->id, 'label' => ($i->status === 'draft' ? 'Draft' : $i->invoice_number) . ' · ' . (Receivables::billTo($i)['name'] ?? '—') . ' · ' . Receivables::money($i->total)]);
        $this->defaults = $this->invoice ? $this->suggest($this->invoice) : null;

        return $this->panel('finance-money.recurring-form', 'Recurring invoice');
    }

    public function store(Request $request)
    {
        abort_if(!RecurringInvoices::ready(), 404);
        $invoice = $this->templateInvoice((int) $request->invoice_id);
        $v = $this->validated($request, null);
        $form = GstInvoice::toForm($invoice);
        unset($form['issue_date'], $form['due_date']);

        $id = DB::table('finance_recurring_invoices')->insertGetId($v + [
            'company_id' => company()->id, 'client_id' => $invoice->client_id, 'project_id' => $invoice->project_id, 'source_invoice_id' => $invoice->id,
            'template' => json_encode($form, JSON_UNESCAPED_UNICODE), 'made_count' => 0, 'status' => 'active', 'created_by' => user()->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $made = RecurringInvoices::catchUp();

        return Reply::successWithData('Recurring invoice saved' . ($made ? '; ' . $made . ' made now (dated today or earlier).' : '. The first is made on ' . Carbon::parse($v['next_date'])->format('d M Y') . '.'),
            ['redirectUrl' => route('finance.recurring.index'), 'id' => $id]);
    }

    public function edit($id)
    {
        $this->schedule = $this->schedule($id);
        $this->invoice = null;
        $this->picks = collect();
        $this->defaults = null;
        $this->made = DB::table('invoices')->where('finance_recurring_id', $this->schedule->id)->orderByDesc('issue_date')->orderByDesc('id')->limit(12)
            ->get(['id', 'invoice_number', 'status', 'issue_date', 'total']);

        return $this->panel('finance-money.recurring-form', 'Recurring invoice');
    }

    public function update(Request $request, $id)
    {
        $r = $this->schedule($id);
        if ($r->status === 'finished') {
            $this->fail('This schedule has finished. Make a new one from its last invoice.');
        }
        $v = $this->validated($request, $r);
        DB::table('finance_recurring_invoices')->where('id', $r->id)->update($v + ['updated_at' => now()]);
        RecurringInvoices::catchUp();

        return Reply::successWithData('Recurring invoice updated.', ['redirectUrl' => route('finance.recurring.index')]);
    }

    /** Pause or resume. Resuming never back-fills the dates missed while paused. */
    public function toggle($id)
    {
        $r = $this->schedule($id);
        if ($r->status === 'finished') {
            $this->fail('This schedule has finished.');
        }
        if ($r->status === 'active') {
            DB::table('finance_recurring_invoices')->where('id', $r->id)->update(['status' => 'paused', 'updated_at' => now()]);

            return Reply::success('Paused. No invoice is made until it is resumed.');
        }

        $next = Carbon::parse($r->next_date ?: now());
        while ($next->toDateString() < now()->toDateString()) {
            $next = RecurringInvoices::nextDate($next, $r->frequency, (int) $r->day_of_month);
        }
        if (RecurringInvoices::finishedAfter($r, $next)) {
            DB::table('finance_recurring_invoices')->where('id', $r->id)->update(['status' => 'finished', 'next_date' => $next->toDateString(), 'updated_at' => now()]);

            return Reply::success('Its end has passed, so it is marked finished.');
        }
        DB::table('finance_recurring_invoices')->where('id', $r->id)->update(['status' => 'active', 'next_date' => $next->toDateString(), 'updated_at' => now()]);
        RecurringInvoices::catchUp();

        return Reply::success('Resumed. Next invoice on ' . $next->format('d M Y') . '.');
    }

    /** Delete the schedule; the invoices it made stay. */
    public function destroy($id)
    {
        abort_403(!Receivables::canUndo());
        $r = $this->schedule($id);
        DB::transaction(function () use ($r) {
            DB::table('invoices')->where('finance_recurring_id', $r->id)->update(['finance_recurring_id' => null]);
            DB::table('finance_recurring_invoices')->where('id', $r->id)->delete();
        });

        return Reply::success('Schedule deleted. The invoices it made are kept.');
    }

    // ------------------------------------------------------------------

    private function templateInvoice(int $id): object
    {
        $invoice = $this->invoiceOr404($id);
        if ($invoice->status === 'canceled') {
            $this->fail('A cancelled invoice cannot be repeated.');
        }

        return $invoice;
    }

    /** Next month on the same day, a name from the client and the first line. */
    private function suggest(object $invoice): array
    {
        $form = GstInvoice::toForm($invoice);
        $date = Carbon::parse($invoice->issue_date ?: now());
        $next = RecurringInvoices::nextDate($date, 'monthly', $date->day);
        while ($next->toDateString() < now()->toDateString()) {
            $next = RecurringInvoices::nextDate($next, 'monthly', $date->day);
        }

        return [
            'name' => mb_substr(trim(($form['client_name'] ?? '') . ' · ' . ($form['lines'][0]['name'] ?? 'Invoice'), ' ·'), 0, 150),
            'next_date' => $next->toDateString(),
            'due_after' => max(0, (int) Carbon::parse($invoice->issue_date)->diffInDays(Carbon::parse($invoice->due_date), false)) ?: GstInvoice::settings()->due_after,
        ];
    }

    private function validated(Request $request, ?object $r): array
    {
        $name = trim((string) $request->name);
        if ($name === '') {
            $this->fail('Give the schedule a name.');
        }
        $frequency = (string) $request->frequency;
        if (!isset(RecurringInvoices::FREQUENCIES[$frequency])) {
            $this->fail('Choose how often.');
        }
        $next = Receivables::date($request->next_date);
        if (!$next) {
            $this->fail('Give the date of the next invoice.');
        }
        if ($next < now()->toDateString() && (!$r || $next !== $r->next_date)) {
            $this->fail('The next invoice cannot be dated in the past.');
        }
        $end = in_array($request->end_type, ['never', 'count', 'date'], true) ? $request->end_type : 'never';
        $count = $end === 'count' ? (int) $request->end_count : null;
        $endDate = $end === 'date' ? Receivables::date($request->end_date) : null;
        if ($end === 'count' && ($count < 1 || $count > 600)) {
            $this->fail('Say how many invoices in all (1 to 600).');
        }
        if ($end === 'count' && $r && $count <= (int) $r->made_count) {
            $this->fail('It has already made ' . $r->made_count . '; give a larger number, or pause it.');
        }
        if ($end === 'date' && (!$endDate || $endDate < $next)) {
            $this->fail('The last date must be on or after the next invoice date.');
        }
        $mode = isset(RecurringInvoices::MODES[$request->mode]) ? $request->mode : 'draft';

        return [
            'name' => mb_substr($name, 0, 150), 'frequency' => $frequency, 'day_of_month' => (int) Carbon::parse($next)->day,
            'start_date' => $r->start_date ?? $next, 'next_date' => $next, 'due_after' => max(0, min(365, (int) $request->due_after)),
            'end_type' => $end, 'end_count' => $count, 'end_date' => $endDate, 'mode' => $mode,
        ];
    }

    private function schedule($id): object
    {
        abort_if(!RecurringInvoices::ready(), 404);
        $r = DB::table('finance_recurring_invoices')->where('company_id', company()->id)->where('id', $id)->first();
        abort_if(!$r, 404);

        return $r;
    }
}
