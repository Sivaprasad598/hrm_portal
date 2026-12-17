<?php

namespace AppModules\CrmOpportunities\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\CrmEngage\Services\Engage;
use AppModules\CrmOpportunities\Services\OppAccess;
use AppModules\CrmOpportunities\Services\Opportunities;
use AppModules\CrmOpportunities\Services\QuoteLinks;
use AppModules\CrmOpportunities\Services\Quotes;
use AppModules\WhatsappLeads\Services\Chat;
use AppModules\WhatsappLeads\Services\WaConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Sales -> Quotes: "New quote" (choose the opportunity, then the builder), and "Send to client" on an approved quote:
 * the client's link, by email or WhatsApp. Who may edit the opportunity sends. Added 2026-12-16.
 */
class QuoteSendController extends CrmBaseController
{
    /** What an approved WhatsApp template can fill here. */
    public const FIELDS = ['first_name', 'name', 'my_name', 'my_phone', 'my_email', 'my_company', 'company', 'quote_number', 'amount', 'link', 'last_date'];

    public function choose()
    {
        abort_403(OppAccess::edit() === 'none');
        $this->opportunities = OppAccess::scope(Opportunities::query())->whereIn('o.stage', Opportunities::OPEN)
            // one being prepared or waiting for approval is finished first
            ->whereNotExists(fn ($q) => $q->from('crm_quotes as q')->whereColumn('q.opportunity_id', 'o.id')->whereNull('q.deleted_at')->where('q.is_latest', 1)->whereIn('q.status', ['draft', 'pending_approval', 'rejected']))
            ->orderByDesc('o.id')->get()->filter(fn ($o) => OppAccess::canEdit($o))->values();
        $this->canAdd = OppAccess::canAdd();

        return $this->panel('crmopportunities::quotes.choose', __('New quote'));
    }

    public function show(int $quote)
    {
        $q = $this->record($quote);
        $cid = (int) company()->id;
        $config = WaConfig::forCompany($cid);
        $this->quote = $q;
        $this->link = QuoteLinks::make($q);
        $this->url = QuoteLinks::url($this->link);
        $this->text = QuoteLinks::text($q, $this->url);
        $this->subject = 'Quotation ' . $q->number . ' · ' . $q->opp_name;
        $this->mailReady = QuoteLinks::mailReady();
        $this->waReady = Chat::ready($cid);
        $this->people = collect(QuoteLinks::people($q))->map(fn ($p) => $p + ['open' => $p['number'] && Chat::windowOpen($cid, $p['number']), 'stopped' => $p['number'] && Chat::optedOut($cid, $p['number'])])->all();
        $this->templates = DB::table('whatsapp_templates')->where('company_id', $cid)->where('is_active', 1)->orderBy('name')->get()
            ->filter(fn ($t) => Chat::approved($t, $config) && in_array('link', Chat::fields($t->body), true) && !array_diff(Chat::fields($t->body), self::FIELDS))->values();

        return $this->panel('crmopportunities::quotes.send', __('Send to client') . ' · ' . $q->number);
    }

    public function send(Request $request, int $quote)
    {
        $q = $this->record($quote);
        $to = QuoteLinks::people($q)[(string) $request->to] ?? null;

        if (!$to) {
            return $this->fieldErrors(['to' => __('Choose a person.')]);
        }

        $url = QuoteLinks::url(QuoteLinks::make($q));
        $text = trim(str_replace(["\r", '{name}'], ['', $to['name']], (string) $request->text));

        if ($text === '') {
            return $this->fieldErrors(['text' => __('Write the message.')]);
        }
        if (mb_strlen($text) > 1400) {
            return $this->fieldErrors(['text' => __('Keep the message under :n characters.', ['n' => 1400])]);
        }
        if (!str_contains($text, $url)) {   // whatever was changed, the link goes along
            $text .= "\n\n" . $url;
        }

        try {
            if ($request->channel === 'whatsapp') {
                $this->whatsapp($request, $q, $to, $text, $url);
            } else {
                if (!$to['email']) {
                    return $this->fieldErrors(['to' => __('This person has no email address.')]);
                }

                $subject = mb_substr(trim((string) preg_replace('/\s+/', ' ', (string) $request->subject)), 0, 190) ?: 'Quotation ' . $q->number;
                QuoteLinks::email($q, $to, $subject, $text, $url);
            }
        } catch (\RuntimeException $e) {
            return Reply::error(__($e->getMessage()));
        } catch (\Throwable $e) {
            report($e);

            return Reply::error(__('The mail server did not accept the email.'));
        }

        if ($q->status === 'approved') {
            Quotes::markSent($q, null);
        }

        return Reply::success($request->channel === 'whatsapp' ? __('Sent on WhatsApp.') : __('Email sent.'));
    }

    /** A new address, when the old one went to the wrong person. */
    public function renew(int $quote)
    {
        QuoteLinks::renew($this->record($quote));

        return Reply::success(__('New link made. The old one no longer works.'));
    }

    private function whatsapp(Request $request, object $q, array $to, string $text, string $url): void
    {
        $who = QuoteLinks::subject($q);

        if (!$to['number'] || !$who) {
            throw new \RuntimeException('This person has no mobile number.');
        }

        $cid = (int) company()->id;
        $template = null;

        if (!Chat::windowOpen($cid, $to['number'])) {
            $template = DB::table('whatsapp_templates')->where('company_id', $cid)->where('is_active', 1)->find((int) $request->template_id);

            if (!$template || array_diff(Chat::fields($template->body), self::FIELDS) || !str_contains($template->body, '{link}')) {
                throw new \RuntimeException('The client has not written in the last 24 hours, so WhatsApp takes only an approved template.');
            }
        }

        $who->secret = $url;   // the personal link is sent, but not kept in the chat
        $me = user();
        Chat::send(WaConfig::forCompany($cid), $who, $to['number'], $to['name'], $template ? null : $text, $template, ['first_name' => explode(' ', $to['name'])[0], 'name' => $to['name'],
            'my_name' => $me->name, 'my_phone' => (string) $me->mobile, 'my_email' => (string) $me->email, 'my_company' => (string) company()->company_name, 'company' => (string) $q->client_name,
            'quote_number' => $q->number, 'amount' => $q->currency . ' ' . \AppModules\Crm\Support\Money::num((float) $q->total, 2, $q->currency), 'link' => $url,
            'last_date' => $q->validity_date ? \Carbon\Carbon::parse($q->validity_date)->format('d M Y') : '-'], (int) $me->id);
    }

    private function record(int $id): object
    {
        $q = Quotes::find($id);
        abort_if(!$q, 404);
        $o = Quotes::opportunity($q);
        abort_403(!$o || !OppAccess::canEdit($o));
        abort_if(!QuoteLinks::sendable($q), 422, __('Only the latest approved quote can be sent.'));

        return $q;
    }
}
