<?php

namespace AppModules\CrmAi\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Services\CrmAccess;
use AppModules\Crm\Services\Subjects;
use AppModules\Crm\Support\CrmSettings;
use AppModules\CrmAi\Services\Ai;
use AppModules\CrmAi\Services\Brief;
use AppModules\CrmAi\Services\Fill;
use AppModules\CrmAi\Services\Messages;
use AppModules\CrmAi\Services\Notes;
use AppModules\CrmEngage\Services\Engage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The CRM's AI helpers (each with a plain fallback when AI is off or used up):
 *   fill    - lead / tender form from pasted text or an uploaded card, RFQ or tender PDF (JSON for the form)
 *   tidy    - call notes into summary, next step and date, and lead changes to tick (JSON), apply = save the ticked
 *   draft   - a WhatsApp / e-mail draft for a contact (JSON; opened in WhatsApp / mail by the person)
 *   brief   - "Brief me" on a lead, opportunity or account (side panel)
 *   settings - CRM Settings -> AI helpers: switches, daily limit, use.
 * Everything checks the person's own access to the record. Added 2026-12-12.
 */
class CrmAiController extends CrmBaseController
{
    public function fill(Request $request, string $kind)
    {
        $context = null;
        if ($kind === 'lead') {
            abort_403(!\AppModules\CrmLeads\Services\LeadAccess::canAdd() && \AppModules\CrmLeads\Services\LeadAccess::edit() === 'none');
        } elseif ($kind === 'tender') {
            abort_403(!class_exists(\AppModules\CrmTenders\Services\TenderAccess::class) || (!\AppModules\CrmTenders\Services\TenderAccess::canAdd() && \AppModules\CrmTenders\Services\TenderAccess::edit() === 'none'));
        } elseif ($kind === 'opportunity') {
            abort_403(!\AppModules\CrmOpportunities\Services\OppAccess::canAdd() && \AppModules\CrmOpportunities\Services\OppAccess::edit() === 'none');
        } elseif ($kind === 'po') {
            abort_403(!class_exists(\AppModules\CrmPurchaseOrders\Services\PoAccess::class) || !\AppModules\CrmPurchaseOrders\Services\PoAccess::canAdd());
            if ((int) $request->ref) {
                [, $context] = Subjects::resolve('opportunity', (int) $request->ref, false);
            }
        } elseif ($kind === 'empanelment') {
            abort_403(\AppModules\Crm\Services\CrmAccess::accounts('edit') === 'none');
        } else { // corrigendum: the tender's own edit right
            [, $context] = Subjects::resolve('tender', (int) $request->ref, true);
        }

        return $this->attempt(function () use ($request, $kind, $context) {
            $up = Ai::upload($request->file('file'));
            // the page sends < > as ‹ › so the site's tag filter keeps "Name <mail@x.com>" lines
            $text = trim(mb_substr(str_replace(['‹', '›'], ['<', '>'], (string) $request->text), 0, 30000) . ($up['text'] !== '' ? "\n\n" . $up['text'] : ''));
            if ($text === '' && !$up['file']) {
                throw new RuntimeException(__('Paste some text or choose a file first.'));
            }
            $r = match ($kind) {
                'lead' => Fill::lead($text, $up['file']),
                'tender' => Fill::tender($text, $up['file']),
                default => \AppModules\CrmAi\Services\FormFill::run($kind, $text, $up['file'], $context),
            };

            return Reply::dataOnly(['status' => 'success', 'fields' => (object) $r['fields'], 'mode' => $r['mode'], 'force' => $r['force'] ?? [], 'rows' => $r['rows'] ?? [],
                'message' => $r['fields'] ? ($r['mode'] === 'ai' ? __('Filled by AI - check the highlighted fields.') : __('Filled what could be read without AI - check the highlighted fields.'))
                    : __('Nothing to fill was found.'),
                'note' => $r['note'] ? __($r['note']) : null]);
        });
    }

    public function tidy(Request $request, string $type, int $id)
    {
        [, $record] = Subjects::resolve($type, $id, true);

        return $this->attempt(function () use ($request, $type, $record) {
            $notes = trim(mb_substr(str_replace(['‹', '›'], ['<', '>'], (string) $request->notes), 0, 8000));
            if (mb_strlen($notes) < 3) {
                throw new RuntimeException(__('Write a few words of notes first.'));
            }
            $r = Notes::tidy($notes, $type === 'lead' ? $record : null);

            return Reply::dataOnly(['status' => 'success'] + $r + ['note' => $r['note'] ? __($r['note']) : null]);
        });
    }

    public function apply(Request $request, int $id)
    {
        [, $lead] = Subjects::resolve('lead', $id, true);
        $done = Notes::apply($lead, array_intersect_key((array) $request->changes, Notes::UPDATES));

        return $done ? Reply::success(__('Lead updated: :fields.', ['fields' => implode(', ', array_map(fn ($l) => __($l), $done))]))
            : Reply::error(__('Nothing to change.'));
    }

    public function draft(Request $request, string $type, int $id)
    {
        [, $record] = Subjects::resolve($type, $id, false);
        $channel = $request->channel === 'email' ? 'email' : 'whatsapp';
        $purpose = array_key_exists((string) $request->purpose, Messages::PURPOSES) ? $request->purpose : 'follow_up';
        $lang = array_key_exists((string) $request->lang, Messages::LANGUAGES) ? $request->lang : 'en';

        return $this->attempt(function () use ($request, $type, $record, $channel, $purpose, $lang) {
            $r = Messages::draft($type, $record, mb_substr(trim((string) $request->to), 0, 120), $channel, $purpose, mb_substr((string) $request->points, 0, 1000), $lang);

            return Reply::dataOnly(['status' => 'success'] + $r + ['note' => $r['note'] ? __($r['note']) : null]);
        });
    }

    public function brief(Request $request, string $type, int $id)
    {
        abort_if(!in_array($type, Brief::TYPES, true), 404);
        [, $record] = Subjects::resolve($type, $id, false);
        $this->type = $type;
        $this->f = Brief::facts($type, $record);
        try {
            $this->b = Brief::write($type, $this->f, $request->boolean('fresh'));
        } catch (RuntimeException $e) {
            $this->b = ['headline' => $this->f['title'], 'stands' => [], 'risks' => $this->f['signals'], 'next' => $this->f['next'] ? [$this->f['next']] : [],
                'talk' => [], 'mode' => 'basic', 'note' => $e->getMessage()];
        }
        $this->self = route('crm-ai.brief', [$type, $id]);

        return $this->panel('crmai::brief', 'Brief');
    }

    // ------------------------------------------------------------------ settings

    public function settings()
    {
        abort_403(!CrmAccess::canManageSettings());
        $this->pageTitle = 'AI helpers';
        $ai = Ai::make();
        $this->aiSetting = $ai->setting();
        $this->ready = in_array($ai->why('fill'), ['AI is off (Settings → AI Settings).', 'No AI key is saved (Settings → AI Settings).'], true) ? $ai->why('fill') : null;
        $this->on = collect(Ai::HELPERS)->mapWithKeys(fn ($h, $k) => [$k => Ai::helperOn($k)])->all();
        $this->limit = Ai::dailyLimit();
        $this->nightlyMax = (int) CrmSettings::get('ai.nightly_max', 25);
        $this->staleDays = (int) CrmSettings::get('ai.stale_days', 14);
        $this->profile = (string) CrmSettings::get('ai.company_profile', '');
        $this->mail = \AppModules\CrmAi\Services\Inbox::settings();
        $this->mailMs = \AppModules\CrmAi\Services\InboxMicrosoft::settings() + ['on' => \AppModules\CrmAi\Services\InboxMicrosoft::on()];
        $this->mailLog = \AppModules\CrmAi\Services\MailLog::settings();
        $since = now()->subDays(30);
        $calls = DB::table('crm_ai_calls')->where('crm_ai_calls.company_id', company()->id)->where('crm_ai_calls.created_at', '>=', $since);
        $this->byHelper = (clone $calls)->selectRaw('helper, count(*) as n, sum(ok = 0) as failed, sum(input_tokens) as tin, sum(output_tokens) as tout')->groupBy('helper')->get()->keyBy('helper');
        $this->byPerson = (clone $calls)->leftJoin('users as u', 'u.id', '=', 'crm_ai_calls.user_id')
            ->selectRaw('u.name, count(*) as n')->groupBy('u.name')->orderByDesc('n')->limit(10)->get();
        $this->aiErrors = (clone $calls)->where('ok', 0)->orderByDesc('crm_ai_calls.id')->limit(5)->get(['helper', 'error', 'created_at']);

        return view('crmai::settings', $this->data);
    }

    /** Save the client e-mails now, instead of waiting for the next 15 minutes. */
    public function runMailLog()
    {
        abort_403(!CrmAccess::canManageSettings());
        if (!\AppModules\CrmAi\Services\MailLog::ready()) {
            return Reply::error(__('Switch it on and save the mailbox first.'));
        }
        try {
            \AppModules\CrmAi\Services\MailLog::run();
        } catch (\Throwable $e) {
            return Reply::error($e->getMessage());
        }

        return Reply::success(\AppModules\CrmAi\Services\MailLog::settings()['last_result']);
    }

    public function saveSettings(Request $request)
    {
        abort_403(!CrmAccess::canManageSettings());
        $limit = (int) $request->daily_limit;
        if ($limit < 0 || $limit > 1000) {
            return $this->fieldErrors(['daily_limit' => __('Between 0 and 1000.')]);
        }
        $errors = [];
        $nightly = $request->filled('nightly_max') ? (int) $request->nightly_max : (int) CrmSettings::get('ai.nightly_max', 25);
        $stale = $request->filled('stale_days') ? (int) $request->stale_days : (int) CrmSettings::get('ai.stale_days', 14);
        if ($nightly < 0 || $nightly > 200) {
            $errors['nightly_max'] = __('Between 0 and 200.');
        }
        if ($stale < 3 || $stale > 90) {
            $errors['stale_days'] = __('Between 3 and 90.');
        }
        $mailOn = $request->boolean('mail_on');
        $host = trim((string) $request->mail_host);
        if ($host !== '' && !preg_match('/^[a-z0-9.-]+$/i', $host)) {
            $errors['mail_host'] = __('Give the server name, e.g. imap.gmail.com.');
        }
        $microsoft = $request->mail_provider === 'microsoft';
        [$msValues, $msErrors] = \AppModules\CrmAi\Services\InboxMicrosoft::input($request, ($mailOn || $request->boolean('mail_log_on')) && $microsoft);
        if ($microsoft) {
            $errors += $msErrors;
            if ($mailOn && !filter_var(trim((string) $request->mail_username), FILTER_VALIDATE_EMAIL)) {
                $errors['mail_username'] = __('Enter the mailbox address.');
            }
        }
        // saving client e-mails uses the same mailbox, also when enquiries are not read from it
        [$logValues, $logErrors] = \AppModules\CrmAi\Services\MailLog::input($request, $microsoft);
        $errors += $logErrors;
        $mailOn = $mailOn || $request->boolean('mail_log_on');
        if ($mailOn && !$microsoft && ($host === '' || trim((string) $request->mail_username) === '' || ($request->mail_password === null && (string) CrmSettings::get('ai.mail.password', '') === ''))) {
            $errors['mail_host'] = __('To read the mailbox, give the server, the mailbox and its password.');
        }
        if ($errors) {
            return $this->fieldErrors($errors);
        }
        $values = ['ai.daily_limit' => (string) $limit, 'ai.nightly_max' => (string) $nightly, 'ai.stale_days' => (string) $stale,
            'ai.company_profile' => mb_substr(trim((string) $request->company_profile), 0, 4000),
            'ai.mail.on' => $request->boolean('mail_on') ? '1' : '0', 'ai.mail.host' => $host, 'ai.mail.port' => (string) max(1, min(65535, (int) $request->mail_port ?: 993)),
            'ai.mail.encryption' => in_array($request->mail_encryption, ['ssl', 'tls', 'starttls', 'notls'], true) ? $request->mail_encryption : 'ssl',
            'ai.mail.folder' => mb_substr(trim((string) $request->mail_folder) ?: 'INBOX', 0, 120), 'ai.mail.username' => mb_substr(trim((string) $request->mail_username), 0, 191),
            'ai.mail.lookback' => (string) max(1, min(30, (int) $request->mail_lookback ?: 3)), 'ai.mail.ignore' => mb_substr(trim((string) $request->mail_ignore), 0, 1000)];
        if (trim((string) $request->mail_password) !== '') {
            $values['ai.mail.password'] = \Illuminate\Support\Facades\Crypt::encryptString((string) $request->mail_password);
        }
        $values['ai.mail.provider'] = $microsoft ? 'microsoft' : 'imap';
        if ($microsoft) {
            $values += $msValues;
        }
        foreach (array_keys(Ai::HELPERS) as $k) {
            $values['ai.' . $k] = $request->boolean('on_' . $k) ? '1' : '0';
        }
        CrmSettings::put($values + $logValues);

        return Reply::success(__('Saved.'));
    }

    // ------------------------------------------------------------------

    /** Run a helper; its problems come back as a message the page shows. */
    private function attempt(callable $fn)
    {
        try {
            return $fn();
        } catch (RuntimeException $e) {
            return response()->json(['status' => 'fail', 'message' => __($e->getMessage())], 422);
        }
    }
}
