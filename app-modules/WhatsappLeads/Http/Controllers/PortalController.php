<?php

namespace AppModules\WhatsappLeads\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Support\CrmSettings;
use AppModules\WhatsappLeads\Services\Chat;
use AppModules\WhatsappLeads\Services\PortalMessages;
use AppModules\WhatsappLeads\Services\WaConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * WhatsApp Leads -> Portal messages: the switches and texts of the messages to employees, candidates and clients
 * (PortalMessages), what is waiting, and the last ones sent. Only for who may change the CRM settings for all
 * (admin), not every Sales Manager: the list names payslips, leave and candidates. Added 2026-12-16.
 */
class PortalController extends CrmBaseController
{
    private static function may(): bool
    {
        return user()->permission('manage_crm_settings') === 'all';
    }

    /** For the button on the WhatsApp Leads page. */
    public static function allowed(): bool
    {
        return self::may();
    }

    public function settings()
    {
        abort_403(!self::may());
        $cid = (int) company()->id;
        $this->config = WaConfig::forCompany($cid);
        $this->on = Chat::on();
        $this->portal = PortalMessages::settings();
        $this->templates = DB::table('whatsapp_templates')->where('company_id', $cid)->where('is_active', 1)->orderBy('name')->get();
        $this->sent = PortalMessages::sentThisMonth($cid);
        $this->waiting = PortalMessages::waiting($cid);
        $this->last = DB::table('whatsapp_chats')->where('company_id', $cid)
            ->where(fn ($q) => $q->where('auto_key', 'like', 'p:%')->orWhereIn('subject_type', PortalMessages::PRIVATE))->orderByDesc('id')->limit(20)->get();

        return $this->panel('whatsappleads::portal-settings', __('Portal messages'));
    }

    public function save(Request $request)
    {
        abort_403(!self::may());
        $cid = (int) company()->id;
        $config = WaConfig::forCompany($cid);
        $old = PortalMessages::settings();
        $max = (int) $request->daily_max;
        $days = (int) $request->reminder_days;
        $values = ['wa.p.daily_max' => (string) $max, 'wa.p.reminder.days' => (string) $days];
        $errors = [];
        $minutes = (int) $request->meet_minutes;
        $values += ['wa.p.meetsoon.minutes' => (string) $minutes, 'wa.p.meet.thanks' => $request->boolean('meet_thanks') ? '1' : '0'];

        if ($minutes < 10 || $minutes > 240) {
            $errors['meet_minutes'] = __('Between 10 and 240.');
        }

        foreach (array_keys(PortalMessages::GROUPS) as $group) {
            $values['wa.p.group.' . strtolower($group)] = $request->boolean('group_' . strtolower($group)) ? '1' : '0';
        }

        if ($max < 1 || $max > 2000) {
            $errors['daily_max'] = __('Between 1 and 2000.');
        }
        if ($days < 1 || $days > 60) {
            $errors['reminder_days'] = __('Between 1 and 60.');
        }

        foreach (PortalMessages::kinds() as $kind) {
            $on = $request->boolean($kind . '_on');
            $text = trim(str_replace("\r", '', (string) $request->input($kind . '_text'))) ?: PortalMessages::TEXTS[$kind];
            $allowed = PortalMessages::fieldsOf($kind);
            $template = $request->input($kind . '_template') ? DB::table('whatsapp_templates')->where('company_id', $cid)->where('is_active', 1)->find((int) $request->input($kind . '_template')) : null;

            if (mb_strlen($text) > 1000) {
                $errors[$kind . '_text'] = __('Keep the message under :n characters.', ['n' => 1000]);
            } elseif ($bad = array_diff(Chat::fields($text), $allowed)) {
                $errors[$kind . '_text'] = __('Unknown field(s):') . ' {' . implode('}, {', $bad) . '}';
            }

            if ($request->input($kind . '_template') && (!$template || !Chat::approved($template, $config))) {
                $errors[$kind . '_template'] = __('Choose an approved template that has an ID for the connection in use.');
            } elseif ($template && ($cannot = array_diff(Chat::fields($template->body), $allowed))) {
                $errors[$kind . '_template'] = __('This template has fields this message cannot fill:') . ' {' . implode('}, {', $cannot) . '}';
            }

            $values['wa.p.' . $kind . '.on'] = $on ? '1' : '0';
            $values['wa.p.' . $kind . '.text'] = $text === PortalMessages::TEXTS[$kind] ? '' : $text;
            $values['wa.p.' . $kind . '.template'] = (string) ($template->id ?? '');

            if ($on && $request->boolean('group_' . strtolower(PortalMessages::groupOf($kind))) && !$old[$kind]['on']) {
                $values['wa.p.' . $kind . '.since'] = now()->toDateTimeString();   // only news from now on
            }
        }

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        CrmSettings::put($values);

        return Reply::success(__('Saved.'));
    }
}
