<?php

namespace AppModules\CrmAi\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Services\CrmAccess;
use AppModules\Crm\Services\Subjects;
use AppModules\CrmAi\Services\Ai;
use AppModules\CrmAi\Services\AssistActions;
use AppModules\CrmAi\Services\BidAdvisor;
use AppModules\CrmAi\Services\DealRisk;
use AppModules\CrmAi\Services\FormFill;
use AppModules\CrmAi\Services\Inbox;
use AppModules\CrmAi\Services\LeadPriority;
use AppModules\CrmAi\Services\MonthlyReview;
use AppModules\CrmAi\Services\NextSteps;
use AppModules\CrmAi\Services\QuoteHelper;
use AppModules\CrmLeads\Services\LeadAccess;
use AppModules\CrmOpportunities\Services\OppAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * CRM AI phases 2 and 3 (2026-12-13):
 *   desk      - Sales -> AI desk: Next steps (tonight's suggestions), Deals at risk, Enquiries (mailbox), Monthly review
 *   quote     - past rates + wording on the quote builder
 *   bid       - suggested scorecard ratings on a tender
 *   actions   - Confirm / Cancel what Arowana Assist prepared
 * Phase 4 (2026-12-14): "Call first" tab (LeadPriority), suggested pre-bid queries on a tender.
 * Every record is checked against the person's own CRM access.
 */
class DeskController extends CrmBaseController
{
    public const TABS = ['steps' => 'Next steps', 'leads' => 'Call first', 'risk' => 'Deals at risk', 'inbox' => 'Enquiries', 'alike' => 'Look-alikes', 'review' => 'Monthly review'];

    private static function manager(): bool
    {
        return LeadAccess::isManager() || OppAccess::isManager() || CrmAccess::canManageSettings();
    }

    public function desk(Request $request)
    {
        abort_403(!LeadAccess::canSeeLeads() && !OppAccess::canSee());
        $tabs = self::TABS;
        if (!OppAccess::canSee()) {
            unset($tabs['risk']);
        }
        if (!LeadAccess::canSeeLeads()) {
            unset($tabs['leads']);
        }
        if (!LeadAccess::canAdd()) {
            unset($tabs['inbox']);
        }
        if (!self::manager()) {
            unset($tabs['alike']);
        }
        $this->tabs = $tabs;
        $this->tab = array_key_exists((string) $request->tab, $tabs) ? $request->tab : 'steps';
        $this->pageTitle = 'AI desk';
        $this->isManager = self::manager();
        $this->owner = $this->isManager ? (int) $request->owner : 0;
        $this->people = $this->isManager ? DB::table('users as u')->join('role_user as ru', 'ru.user_id', '=', 'u.id')->join('roles as r', 'r.id', '=', 'ru.role_id')
            ->whereIn('r.name', ['bd_sales', 'bd_sdr', 'bd_master'])->where('u.status', 'active')->where('u.company_id', company()->id)
            ->distinct()->orderBy('u.name')->pluck('u.name', 'u.id') : collect();
        $this->counts = ['steps' => NextSteps::open($this->owner ?: null, $this->isManager && !$this->owner)->count(),
            'inbox' => isset($tabs['inbox']) ? DB::table('crm_ai_inbox')->where('company_id', company()->id)->whereIn('status', ['new', 'duplicate'])->count() : 0];

        if ($this->tab === 'steps') {
            $this->items = NextSteps::open($this->owner ?: null, $this->isManager && !$this->owner);
        } elseif ($this->tab === 'leads') {
            $this->leads = LeadPriority::board($this->owner ?: null);
        } elseif ($this->tab === 'risk') {
            $this->deals = DealRisk::board($this->owner ?: null);
        } elseif ($this->tab === 'inbox') {
            $this->view = $request->view === 'done' ? 'done' : 'new';
            $this->rows = Inbox::rows($this->view);
            $this->mail = Inbox::settings();
        } elseif ($this->tab === 'alike') {
            $this->alike = \AppModules\CrmAi\Services\LookAlikes::find();
        } else {
            $this->months = collect(range(1, 12))->map(fn ($i) => now(company()->timezone)->startOfMonth()->subMonths($i)->format('Y-m'))->all();
            $this->month = in_array($request->month, $this->months, true) ? $request->month : $this->months[0];
            $who = $this->isManager ? $this->owner : (int) user()->id;
            $this->review = MonthlyReview::find($this->month, $who);
            $this->who = $who;
            $this->winLoss = \AppModules\CrmAi\Services\WinLoss::board($who);
        }

        return view('crmai::desk.index', $this->data);
    }

    // ------------------------------------------------------------------ next steps

    public function accept(Request $request, int $id)
    {
        $s = DB::table('crm_ai_suggestions')->where('company_id', company()->id)->where('id', $id)->where('status', 'open')->first();
        abort_if(!$s || $s->kind !== 'next_step', 404);
        Subjects::resolve($s->subject_type, (int) $s->subject_id, true);
        $text = trim((string) $request->text);
        $date = (string) $request->date;
        if ($text === '') {
            return $this->fieldErrors(['text' => __('Write the next step.')]);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < now(company()->timezone)->toDateString()) {
            return $this->fieldErrors(['date' => __('Give a date from today on.')]);
        }
        NextSteps::accept($s, $text, $date);

        return Reply::success(__('Next step set.'));
    }

    public function dismiss(int $id)
    {
        $s = DB::table('crm_ai_suggestions')->where('company_id', company()->id)->where('id', $id)->where('status', 'open')->first();
        abort_if(!$s, 404);
        Subjects::resolve($s->subject_type, (int) $s->subject_id, false);
        DB::table('crm_ai_suggestions')->where('id', $id)->update(['status' => 'dismissed', 'handled_by' => user()->id, 'handled_at' => now(), 'updated_at' => now()]);

        return Reply::success(__('Removed from the list.'));
    }

    /** Build today's list now (managers) - the same as the nightly run. */
    public function runNow()
    {
        abort_403(!self::manager());
        $c = NextSteps::build();

        return Reply::success(__(':steps next steps and :risk deals at risk listed.', ['steps' => $c['next_step'], 'risk' => $c['risk']]));
    }

    // ------------------------------------------------------------------ enquiries

    private function inboxRow(int $id): object
    {
        abort_403(!LeadAccess::canAdd());
        $r = DB::table('crm_ai_inbox')->where('company_id', company()->id)->where('id', $id)->first();
        abort_if(!$r, 404);

        return $r;
    }

    /** Open as a lead: the add-lead form, filled from the e-mail. */
    public function makeLead(int $id)
    {
        $r = $this->inboxRow($id);
        DB::table('crm_ai_inbox')->where('id', $id)->update(['status' => 'lead', 'handled_by' => user()->id, 'handled_at' => now(), 'updated_at' => now()]);

        return Reply::dataOnly(['status' => 'success', 'url' => route('crm.leads.create', ['ai_inbox' => $r->id])]);
    }

    public function ignore(int $id)
    {
        $this->inboxRow($id);
        DB::table('crm_ai_inbox')->where('id', $id)->update(['status' => 'ignored', 'handled_by' => user()->id, 'handled_at' => now(), 'updated_at' => now()]);

        return Reply::success(__('Ignored.'));
    }

    public function restore(int $id)
    {
        $r = $this->inboxRow($id);
        DB::table('crm_ai_inbox')->where('id', $id)->update(['status' => $r->lead_id ? 'duplicate' : 'new', 'handled_by' => null, 'handled_at' => null, 'updated_at' => now()]);

        return Reply::success(__('Back in the list.'));
    }

    public function mail(int $id)
    {
        $this->r = $this->inboxRow($id);
        $this->fields = json_decode((string) $this->r->fields, true) ?: [];

        return $this->panel('crmai::desk.mail', 'Enquiry');
    }

    public function fetch()
    {
        abort_403(!CrmAccess::canManageSettings());
        if (!Inbox::ready()) {
            return Reply::error(__('Fill in and switch on the enquiry mailbox in CRM Settings → AI helpers first.'));
        }
        try {
            $r = Inbox::fetch();
        } catch (\Throwable $e) {
            return Reply::error(__('Could not read the mailbox: :error', ['error' => mb_strimwidth($e->getMessage(), 0, 200, '…')]));
        }

        return Reply::success(__(':read read, :added new enquiries, :duplicate from known leads, :skipped skipped.', $r));
    }

    public function testMail()
    {
        abort_403(!CrmAccess::canManageSettings());
        try {
            return Reply::success(Inbox::test());
        } catch (\Throwable $e) {
            return Reply::error(__('Could not connect: :error', ['error' => mb_strimwidth($e->getMessage(), 0, 200, '…')]));
        }
    }

    // ------------------------------------------------------------------ monthly review

    public function review(Request $request)
    {
        $month = (string) $request->month;
        abort_if(!preg_match('/^\d{4}-\d{2}$/', $month) || $month > now(company()->timezone)->format('Y-m'), 422);
        $owner = self::manager() ? (int) $request->owner : (int) user()->id;
        abort_403(!LeadAccess::canSeeLeads() && !OppAccess::canSee());
        MonthlyReview::build($month, $owner);

        return Reply::success(__('Review ready.'));
    }

    // ------------------------------------------------------------------ quote helper

    public function rates(int $opportunity)
    {
        [, $o] = Subjects::resolve('opportunity', $opportunity, true);

        return Reply::dataOnly(['status' => 'success', 'rates' => QuoteHelper::rates($o)]);
    }

    public function quoteWrite(Request $request, int $opportunity)
    {
        [, $o] = Subjects::resolve('opportunity', $opportunity, true);
        $lines = [];
        foreach (array_values((array) $request->lines) as $i => $l) {
            if (trim((string) ($l['service'] ?? '')) !== '') {
                $lines[$i] = ['service' => mb_substr(trim((string) $l['service']), 0, 191), 'description' => mb_substr((string) ($l['description'] ?? ''), 0, 1000),
                    'qty' => $l['qty'] ?? 1, 'unit' => $l['unit'] ?? null];
            }
        }
        $r = QuoteHelper::write($o, $lines);

        return Reply::dataOnly(['status' => 'success'] + $r + ['note' => $r['note'] ? __($r['note']) : null]);
    }

    // ------------------------------------------------------------------ bid / no-bid

    public function bid(Request $request, int $tender)
    {
        [, $t] = Subjects::resolve('tender', $tender, true);
        try {
            $up = Ai::upload($request->file('file'));
            $text = trim(mb_substr(str_replace(['‹', '›'], ['<', '>'], (string) $request->text), 0, 30000) . ($up['text'] !== '' ? "\n\n" . $up['text'] : ''));
            $r = BidAdvisor::suggest($t, $text, $up['file']);
        } catch (RuntimeException $e) {
            return response()->json(['status' => 'fail', 'message' => __($e->getMessage())], 422);
        }

        return Reply::dataOnly(['status' => 'success'] + $r + ['note' => $r['note'] ? __($r['note']) : null]);
    }

    /** Suggested pre-bid queries for a tender (its Corrigenda & queries tab); the person picks which to add. */
    public function queries(Request $request, int $tender)
    {
        [, $t] = Subjects::resolve('tender', $tender, true);
        try {
            $up = Ai::upload($request->file('file'));
            $text = trim(mb_substr(str_replace(['‹', '›'], ['<', '>'], (string) $request->text), 0, 30000) . ($up['text'] !== '' ? "\n\n" . $up['text'] : ''));
            $r = FormFill::queries($t, $text, $up['file']);
        } catch (RuntimeException $e) {
            return response()->json(['status' => 'fail', 'message' => __($e->getMessage())], 422);
        }
        // the queries go to the tendering authority, so they stay in English

        return Reply::dataOnly(['status' => 'success'] + $r + ['note' => $r['note'] ? __($r['note']) : null]);
    }

    // ------------------------------------------------------------------ Assist actions

    public function confirm(int $id)
    {
        $a = DB::table('crm_ai_actions')->where('company_id', company()->id)->where('user_id', user()->id)->where('id', $id)->first();
        abort_if(!$a, 404);
        if ($a->status !== 'pending') {
            return Reply::error(__('This was already :status.', ['status' => __($a->status === 'done' ? 'done' : 'cancelled')]));
        }
        try {
            $msg = DB::transaction(fn () => AssistActions::confirm($a));
        } catch (\InvalidArgumentException $e) {
            return Reply::error($e->getMessage());
        }

        return Reply::success($msg);
    }

    public function cancel(int $id)
    {
        $n = DB::table('crm_ai_actions')->where('company_id', company()->id)->where('user_id', user()->id)->where('id', $id)->where('status', 'pending')
            ->update(['status' => 'cancelled', 'done_at' => now(), 'updated_at' => now()]);
        abort_if(!$n, 404);

        return Reply::success(__('Cancelled. Nothing was changed.'));
    }
}
