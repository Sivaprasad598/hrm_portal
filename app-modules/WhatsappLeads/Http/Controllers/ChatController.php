<?php

namespace AppModules\WhatsappLeads\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Services\Subjects;
use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use AppModules\CrmEngage\Services\Engage;
use AppModules\CrmLeads\Services\LeadAccess;
use AppModules\WhatsappLeads\Services\AutoMessages;
use AppModules\WhatsappLeads\Services\Chat;
use AppModules\WhatsappLeads\Services\PortalMessages;
use AppModules\WhatsappLeads\Services\WaConfig;
use AppModules\WhatsappLeads\Services\WaSender;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * WhatsApp with a client, from the Contact panel of a lead or account (who may see the record sees the messages, who may
 * change it sends), and WhatsApp Leads -> Client messages: the switches, the approved templates and the last messages
 * (Sales Managers and admin, as the rest of WhatsApp Leads). Added 2026-12-16.
 */
class ChatController extends CrmBaseController
{
    // ------------------------------------------------------------------ one client (side panel)

    public function show(Request $request, string $type, int $id)
    {
        [$handler, $record] = Subjects::resolve($type, $id, false);
        $cid = (int) company()->id;
        $this->people = Chat::people($type, $record);
        $this->number = array_key_exists((string) $request->to, $this->people) ? (string) $request->to : (string) (array_key_first($this->people) ?? '');
        $this->type = $type;
        $this->record = $record;
        $this->who = $type === 'lead' ? $record->company_name : ($record->company_name ?: $record->name);
        $this->messages = $this->number === '' ? collect() : DB::table('whatsapp_chats as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')->where('c.company_id', $cid)->where('c.number', $this->number)
            ->whereNotIn('c.subject_type', PortalMessages::PRIVATE)   // an employee's or candidate's messages are not for the sales team
            ->orderByDesc('c.id')->limit(60)->get(['c.*', 'u.name as by_name'])->reverse()->values();
        $this->ready = Chat::ready($cid);
        $this->canSend = $this->ready && $this->number !== '' && $handler->canEdit($record);
        $this->open = $this->number !== '' && Chat::windowOpen($cid, $this->number);
        $this->stopped = $this->number !== '' && Chat::optedOut($cid, $this->number);
        $context = $this->context($type, $record);
        $config = WaConfig::forCompany($cid);

        // ready texts for own words (the CRM's message templates), and the approved ones that work for this connection
        $this->texts = $this->open ? Engage::templates('whatsapp', $type === 'lead' ? $record->service_line : null)->map(fn ($t) => ['name' => $t->name, 'text' => Engage::fill($t->body, $context)])->values() : collect();
        $this->approved = DB::table('whatsapp_templates')->where('company_id', $cid)->where('is_active', 1)->orderBy('name')->get()
            ->filter(fn ($t) => Chat::approved($t, $config) && !array_intersect(Chat::fields($t->body), array_keys(Chat::AUTO_FIELDS + PortalMessages::FIELDS)))
            ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'text' => Engage::fill($t->body, $context)])->values();
        $this->backUrl = route('crm.contact', [$type, $id]);

        return $this->panel('whatsappleads::chat', __('WhatsApp') . ' · ' . $this->who);
    }

    public function send(Request $request, string $type, int $id)
    {
        [$handler, $record] = Subjects::resolve($type, $id, true);
        $people = Chat::people($type, $record);
        $number = (string) $request->to;

        if (!isset($people[$number])) {   // only numbers on the record
            return Reply::error(__('Choose a person with a mobile number.'));
        }

        $template = $request->template_id ? DB::table('whatsapp_templates')->where('company_id', company()->id)->where('is_active', 1)->find((int) $request->template_id) : null;

        if ($request->template_id && !$template) {
            return Reply::error(__('Choose a template.'));
        }

        try {
            Chat::send(WaConfig::forCompany((int) company()->id), (object) ['type' => $type, 'id' => $id, 'client_id' => $handler->clientId($record)], $number, $people[$number],
                $template ? null : (string) $request->text, $template, $this->context($type, $record, $people[$number]), (int) user()->id);
        } catch (\RuntimeException $e) {
            return Reply::error($e->getMessage());
        }

        return Reply::success(__('Sent on WhatsApp.'));
    }

    private function context(string $type, object $record, ?string $name = null): array
    {
        $context = Engage::context($type, $record);
        $name ??= $this->number !== '' ? $this->people[$this->number] : null;

        return $name ? ['name' => $name, 'first_name' => $type === 'lead' ? $context['first_name'] : explode(' ', trim($name))[0]] + $context : $context;
    }

    // ------------------------------------------------------------------ the settings (side panel)

    private function managersOnly(): void
    {
        abort_403(!(user()->permission('manage_crm_settings') === 'all' || LeadAccess::isManager()));
    }

    public function settings()
    {
        $this->managersOnly();
        $cid = (int) company()->id;
        $this->config = WaConfig::forCompany($cid);
        $this->on = Chat::on();
        $this->auto = AutoMessages::settings();
        $this->answer = ['on' => (string) CrmSettings::get('wa.answer.on', '0') === '1', 'text' => (string) CrmSettings::get('wa.answer.text', Chat::ANSWER)];
        $this->templates = DB::table('whatsapp_templates')->where('company_id', $cid)->orderBy('name')->get();
        $this->sources = Options::pairs('lead_source');
        $this->last = DB::table('whatsapp_chats')->where('company_id', $cid)->whereNotIn('subject_type', PortalMessages::PRIVATE)->orderByDesc('id')->limit(15)->get();

        return $this->panel('whatsappleads::client-settings', __('Client messages'));
    }

    public function saveSettings(Request $request)
    {
        $this->managersOnly();
        $cid = (int) company()->id;
        $config = WaConfig::forCompany($cid);
        $on = $request->boolean('on');
        $errors = [];
        $from = (int) $request->hour_from;
        $to = (int) $request->hour_to;
        $max = (int) $request->daily_max;
        $days = (int) $request->quote_days;
        $sources = array_values(array_filter((array) $request->sources, fn ($s) => Options::valid('lead_source', (string) $s)));

        if ($on && !$config->canSend()) {
            $errors['on'] = __('Save the WhatsApp connection first.');
        }
        if ($from < 0 || $to > 24 || $from >= $to) {
            $errors['hour_to'] = __('The end hour must be after the start hour.');
        }
        if ($max < 1 || $max > 1000) {
            $errors['daily_max'] = __('Between 1 and 1000.');
        }
        if ($days < 1 || $days > 60) {
            $errors['quote_days'] = __('Between 1 and 60.');
        }

        $answer = mb_substr(trim(str_replace("\r", '', (string) $request->answer_text)), 0, 500);

        if ($request->boolean('answer_on') && $answer === '') {
            $errors['answer_text'] = __('Write the message.');
        }

        $old = AutoMessages::settings();
        $values = ['wa.on' => $on ? '1' : '0', 'wa.hour_from' => (string) $from, 'wa.hour_to' => (string) $to, 'wa.daily_max' => (string) $max, 'wa.quote.days' => (string) $days,
            'wa.welcome.sources' => implode(',', $sources), 'wa.answer.on' => $request->boolean('answer_on') ? '1' : '0', 'wa.answer.text' => $answer];

        foreach (array_keys(AutoMessages::KINDS) as $kind) {
            $active = $request->boolean($kind . '_on');
            $template = DB::table('whatsapp_templates')->where('company_id', $cid)->where('is_active', 1)->find((int) $request->input($kind . '_template'));

            if ($active) {
                // a field this kind of message cannot fill would reach the client as {field}
                $cannot = $template ? array_diff(array_intersect(Chat::fields($template->body), array_keys(Chat::AUTO_FIELDS + PortalMessages::FIELDS)),
                    ['welcome' => [], 'meeting' => ['meeting_title', 'meeting_date', 'meeting_time'], 'quote' => ['quote_number']][$kind]) : [];

                if (!$template || !Chat::approved($template, $config)) {
                    $errors[$kind . '_template'] = __('Choose an approved template that has an ID for the connection in use.');
                } elseif ($cannot) {
                    $errors[$kind . '_template'] = __('This template has fields this message cannot fill:') . ' {' . implode('}, {', $cannot) . '}';
                }
            }

            $values['wa.' . $kind . '.on'] = $active ? '1' : '0';
            $values['wa.' . $kind . '.template'] = (string) ($template->id ?? '');
        }

        if ($request->boolean('welcome_on') && !$sources) {
            $errors['sources'] = __('Choose at least one lead source.');
        }
        if ($errors) {
            return $this->fieldErrors($errors);
        }

        // only leads added from now on are welcomed
        if ($on && $request->boolean('welcome_on') && !($old['welcome']['on'] && Chat::on())) {
            $values['wa.welcome.since'] = now()->toDateTimeString();
        }

        CrmSettings::put($values);

        return Reply::success(__('Saved.'));
    }

    // ------------------------------------------------------------------ approved templates

    public function template(?int $id = null)
    {
        $this->managersOnly();
        $this->t = $id ? $this->row($id) : (object) ['id' => null, 'name' => '', 'body' => '', 'meta_name' => '', 'meta_language' => 'en', 'twilio_sid' => '', 'is_active' => 1];
        $this->fields = Engage::FIELDS + Chat::AUTO_FIELDS + PortalMessages::FIELDS;

        return $this->panel('whatsappleads::template', $id ? __('Edit template') : __('Add template'));
    }

    public function saveTemplate(Request $request, ?int $id = null)
    {
        $this->managersOnly();
        $row = $id ? $this->row($id) : null;
        $v = ['name' => mb_substr(trim((string) $request->name), 0, 100), 'body' => trim(str_replace("\r", '', (string) $request->body)), 'meta_name' => trim((string) $request->meta_name) ?: null,
            'meta_language' => trim((string) $request->meta_language) ?: 'en', 'twilio_sid' => trim((string) $request->twilio_sid) ?: null, 'is_active' => $request->boolean('is_active') ? 1 : 0, 'updated_at' => now()];
        $e = [];

        if ($v['name'] === '') {
            $e['name'] = __('Give the template a name.');
        }
        if ($v['body'] === '') {
            $e['body'] = __('Write the message.');
        } elseif (mb_strlen($v['body']) > 1024) {
            $e['body'] = __('Keep the message under :n characters.', ['n' => 1024]);
        } elseif (str_contains($v['body'], '{{')) {
            $e['body'] = __('Write the fields by name, for example {first_name}, where WhatsApp has {{1}}.');
        } elseif ($bad = array_diff(Chat::fields($v['body']), array_keys(Engage::FIELDS + Chat::AUTO_FIELDS + PortalMessages::FIELDS))) {
            $e['body'] = __('Unknown field(s):') . ' {' . implode('}, {', $bad) . '}';
        }
        if ($v['meta_name'] && !preg_match('/^[a-z0-9_]{1,191}$/', $v['meta_name'])) {
            $e['meta_name'] = __('Meta template names have small letters, numbers and _ only.');
        }
        if (!preg_match('/^[a-z]{2,3}(_[A-Z]{2})?$/', $v['meta_language'])) {
            $e['meta_language'] = __('For example en, en_US, te or hi.');
        }
        if ($v['twilio_sid'] && !preg_match('/^HX[0-9a-fA-F]{32}$/', $v['twilio_sid'])) {
            $e['twilio_sid'] = __('The Content SID starts with HX and has 34 characters.');
        }
        if (!$v['meta_name'] && !$v['twilio_sid'] && !$e) {
            $e['meta_name'] = __('Give the Meta template name or the Twilio Content SID.');
        }
        if ($e) {
            return $this->fieldErrors($e);
        }

        $row ? DB::table('whatsapp_templates')->where('id', $row->id)->update($v)
            : DB::table('whatsapp_templates')->insert($v + ['company_id' => company()->id, 'created_by' => user()->id, 'created_at' => now()]);

        return Reply::success(__('Template saved.'));
    }

    public function deleteTemplate(int $id)
    {
        $this->managersOnly();
        $this->row($id);
        $auto = AutoMessages::settings();
        $used = array_filter(array_keys(AutoMessages::KINDS), fn ($k) => $auto[$k]['on'] && $auto[$k]['template'] === $id);
        $portal = PortalMessages::settings();
        $used = $used ?: array_filter(PortalMessages::kinds(), fn ($k) => $portal[$k]['ticked'] && $portal[$k]['template'] === $id);

        if ($used) {
            return Reply::error(__('An automatic message uses this template. Switch that message off first.'));
        }

        DB::table('whatsapp_templates')->where('id', $id)->delete();

        return Reply::success(__('Template removed.'));
    }

    private function row(int $id): object
    {
        $row = DB::table('whatsapp_templates')->where('company_id', company()->id)->find($id);
        abort_if(!$row, 404);

        return $row;
    }
}
