<?php

namespace AppModules\CrmEngage\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Services\Activities;
use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Subjects;
use AppModules\Crm\Support\Options;
use AppModules\CrmEngage\Services\Engage;
use AppModules\CrmLeads\Services\FitScore;
use AppModules\CrmLeads\Services\Leads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * One-click contact on a lead or account: call (tel:), WhatsApp (wa.me with a template filled in), email (mailto: with
 * a template) - and then "How did it go?": a short form that logs the activity and sets the next action in one go.
 */
class ContactController extends CrmBaseController
{
    public function show(string $type, int $id)
    {
        [, $record] = Subjects::resolve($type, $id, false);
        $ctx = Engage::context($type, $record);
        $line = $type === 'lead' ? $record->service_line : null;

        $people = [];

        if ($type === 'lead') {
            $people[] = ['name' => Leads::name($record), 'role' => $record->title, 'mobile' => $record->mobile, 'phone' => $record->phone, 'email' => $record->email];
        } else {
            $people[] = ['name' => $record->name, 'role' => 'Main contact', 'mobile' => $record->mobile, 'phone' => null, 'email' => $record->email];

            foreach (DB::table('client_contacts')->where('user_id', $record->user_id)->where(fn ($q) => $q->whereNull('contact_status')->orWhereNotIn('contact_status', ['left', 'do_not_contact']))
                ->orderBy('contact_name')->get() as $c) {
                $people[] = ['name' => $c->contact_name, 'role' => $c->title, 'mobile' => $c->mobile ?: $c->phone, 'phone' => null, 'email' => $c->email_opt_out ? null : $c->email];
            }
        }

        $fill = function ($tpl, $person) use ($ctx) {
            $c = array_merge($ctx, ['first_name' => explode(' ', trim((string) $person['name']))[0] ?: $ctx['first_name'], 'name' => $person['name'] ?: $ctx['name']]);

            return ['subject' => Engage::fill($tpl->subject, $c), 'body' => Engage::fill($tpl->body, $c)];
        };

        foreach ($people as &$p) {
            $p['tel'] = Engage::telLink($p['mobile'] ?: $p['phone']);
            $p['wa'] = [];
            $p['mail'] = [];

            foreach (Engage::templates('whatsapp', $line) as $t) {
                $text = $fill($t, $p)['body'];
                $link = Engage::whatsappLink($p['mobile'] ?: $p['phone'], $text);

                if ($link) {
                    $p['wa'][] = ['name' => $t->name, 'link' => $link, 'text' => $text];
                }
            }

            if ($link = Engage::whatsappLink($p['mobile'] ?: $p['phone'])) {
                $p['wa_plain'] = $link;
            }

            foreach (Engage::templates('email', $line) as $t) {
                $f = $fill($t, $p);
                $link = Engage::mailtoLink($p['email'], $f['subject'], $f['body']);

                if ($link) {
                    $p['mail'][] = ['name' => $t->name, 'link' => $link, 'subject' => $f['subject']];
                }
            }

            $p['mail_plain'] = Engage::mailtoLink($p['email']);
        }
        unset($p);

        $this->type = $type;
        $this->record = $record;
        $this->people = $people;
        $this->logUrl = route('crm.quick-log', [$type, $id]);
        $this->backUrl = $type === 'lead' ? route('crm.leads.show', $id) : route('crm.accounts.show', $id);
        $this->canLog = Subjects::type($type)->canEdit($record);

        return $this->panel('crmengage::contact', __('Contact') . ' · ' . ($type === 'lead' ? $record->company_name : ($record->company_name ?: $record->name)));
    }

    public function logForm(Request $request, string $type, int $id)
    {
        [, $record] = Subjects::resolve($type, $id, true);
        $this->type = $type;
        $this->record = $record;
        $this->channel = Options::valid('activity_type', $request->channel) ? $request->channel : 'call';
        $this->summary = mb_substr((string) $request->summary, 0, 500);
        $this->needsNext = $type === 'lead' && in_array($record->status, Leads::OPEN, true);
        $this->backUrl = $request->back ?: ($type === 'lead' ? route('crm.leads.show', $id) : route('crm.accounts.show', $id));

        return $this->panel('crmengage::quick-log', __('How did it go?') . ' · ' . ($type === 'lead' ? $record->company_name : ($record->company_name ?: $record->name)));
    }

    public function log(Request $request, string $type, int $id)
    {
        [$handler, $record] = Subjects::resolve($type, $id, true);
        $now = now(company()->timezone);
        [$v, $errors] = Activities::validate($request->only(['type', 'summary', 'outcome', 'outcome_note', 'next_action', 'next_action_date']) + [
            'date' => $now->toDateString(), 'time' => $now->format('H:i'),
        ]);

        // an open lead always keeps a next step
        if ($type === 'lead' && in_array($record->status, Leads::OPEN, true) && !$v['next_action_date'] && !isset($errors['next_action_date'])) {
            $errors['next_action_date'] = 'An open lead needs its next step: what and when.';
        }

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        Activities::add($type, $id, $handler->clientId($record), $v);

        if ($type === 'lead' && $v['next_action_date']) {
            DB::table('crm_leads')->where('id', $id)->update(['next_action' => $v['next_action'], 'next_action_date' => $v['next_action_date'],
                'updated_by' => user()->id, 'updated_at' => now()]);
            Audit::changes('lead', $id, $record, ['next_action_date' => $v['next_action_date']], ['next_action_date'], 'Logged: ' . Options::label('activity_type', $v['type']));
        }

        if ($type === 'lead') {
            FitScore::refresh($id);   // "decision maker reached" counts a logged conversation
        }

        return Reply::successWithData('Logged.', ['back' => $request->back]);
    }
}
