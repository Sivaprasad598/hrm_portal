<?php

namespace AppModules\CrmOpportunities\Services;

use App\Models\SmtpSetting;
use App\Services\Employee\OfferLetter;
use AppModules\Crm\Services\Accounts;
use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\ContactMatch;
use AppModules\Crm\Services\Notices;
use AppModules\Crm\Support\CrmSettings;
use AppModules\CrmAi\Services\Inbox;
use AppModules\CrmAi\Services\InboxMicrosoft;
use AppModules\Finance\Services\GstInvoice;
use AppModules\RecruitPlus\Services\GraphMailbox;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A quote for the client: a personal web address (no login) where they read it, download the PDF and accept or decline,
 * and sending that address by email or WhatsApp. One link per quote version, only once the quote is approved; a revised
 * quote's link stops. Costs, margins and staff notes are never on it. Added 2026-12-16.
 */
class QuoteLinks
{
    /** The client may open a quote in these states, and answer in the first two. */
    public const SHOWN = ['approved', 'sent', 'accepted', 'declined', 'expired'];

    public const OPEN = ['approved', 'sent'];

    // ------------------------------------------------------------------ the link

    public static function of(int $quoteId): ?object
    {
        return DB::table('crm_quote_links')->where('quote_id', $quoteId)->whereNull('cancelled_at')->orderByDesc('id')->first();
    }

    /** The quote's link, made when there is none yet. */
    public static function make(object $q): object
    {
        if ($link = self::of((int) $q->id)) {
            return $link;
        }

        $token = Str::random(48);
        $id = DB::table('crm_quote_links')->insertGetId(['company_id' => $q->company_id, 'quote_id' => $q->id, 'token_hash' => hash('sha256', $token), 'token' => Crypt::encryptString($token),
            'created_by' => user()?->id, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('crm_quote_links')->find($id);
    }

    /** A new address; the one given out before stops working. */
    public static function renew(object $q): object
    {
        DB::table('crm_quote_links')->where('quote_id', $q->id)->whereNull('cancelled_at')->update(['cancelled_at' => now(), 'updated_at' => now()]);
        Audit::event('quote', (int) $q->id, 'link_renewed');

        return self::make($q);
    }

    public static function url(object $link): string
    {
        return route('quote-link.show', Crypt::decryptString($link->token));
    }

    public static function find(string $token): ?object
    {
        return DB::table('crm_quote_links')->where('token_hash', hash('sha256', $token))->whereNull('cancelled_at')->first();
    }

    /** May this quote go to the client? Only the latest version, approved. */
    public static function sendable(object $q): bool
    {
        return in_array($q->status, self::OPEN, true) && (int) $q->is_latest === 1;
    }

    /** Can the client still answer (the day it is valid until counts)? */
    public static function answerable(object $q): bool
    {
        return self::sendable($q) && (!$q->validity_date || substr((string) $q->validity_date, 0, 10) >= now(company()->timezone)->toDateString());
    }

    /** The client opened it: counted, and the first time the owner is told. */
    public static function opened(object $link, object $q): void
    {
        DB::table('crm_quote_links')->where('id', $link->id)->update(['views' => DB::raw('views + 1'), 'last_viewed_at' => now()]);

        if (DB::table('crm_quote_links')->where('id', $link->id)->whereNull('first_viewed_at')->update(['first_viewed_at' => now()])) {
            Audit::event('quote', (int) $q->id, 'client_opened', $q->number);
            Notices::send([$q->owner_id, $q->prepared_by], 'quote_opened', 'The client opened ' . $q->number, $q->opp_name . ' · ' . $q->client_name, route('crm.quotes.show', $q->id));
        }
    }

    /** The client's answer from the page. @throws RuntimeException */
    public static function answer(object $link, string $answer, string $name, ?string $note, ?string $ip): void
    {
        DB::transaction(function () use ($link, $answer, $name, $note, $ip) {
            DB::table('crm_quotes')->where('id', $link->quote_id)->lockForUpdate()->first();   // two tabs, or staff at the same moment
            $q = Quotes::find((int) $link->quote_id);

            if (!$q || !self::answerable($q)) {
                throw new RuntimeException('This quotation has already been answered or is no longer open.');
            }

            Quotes::outcome($q, $answer, null, null);   // the client's words stay off the quote itself
            DB::table('crm_quote_links')->where('id', $link->id)->update(['response' => $answer, 'response_name' => mb_substr($name, 0, 150), 'response_note' => $note ? mb_substr($note, 0, 2000) : null,
                'response_ip' => $ip, 'responded_at' => now(), 'updated_at' => now()]);
            Audit::event('quote', (int) $q->id, 'client_' . $answer . '_online', $name . ($note ? ': ' . $note : ''));
            Notices::send([$q->owner_id, $q->prepared_by], 'quote_answer', $q->number . ' ' . $answer . ' by the client', $name . ($note ? ': ' . Str::limit($note, 150) : '') . ' · ' . $q->opp_name,
                route('crm.quotes.show', $q->id));
        });
    }

    // ------------------------------------------------------------------ what is on it

    /** Everything the printed quote shows. */
    public static function sheet(object $q, bool $forPdf): array
    {
        $q = clone $q;
        // "Accepted: ..." / "Declined: ..." are our own notes about the answer (Quotes::outcome), not part of the offer
        $q->notes = trim((string) preg_replace('/^(Accepted|Declined): .*$/ms', '', (string) $q->notes)) ?: null;
        $o = DB::table('crm_opportunities')->where('id', $q->opportunity_id)->first();
        $gst = class_exists(GstInvoice::class);

        return [
            'q' => $q, 'lines' => Quotes::lines((int) $q->id), 'account' => $q->client_id ? Accounts::find((int) $q->client_id) : null, 'forPdf' => $forPdf, 'letter' => OfferLetter::settings(),
            'contact' => $o->contact_id ? DB::table('client_contacts')->where('id', $o->contact_id)->first() : null, 'logo' => OfferLetter::logo($forPdf),
            'gst' => $gst ? GstInvoice::settings() : null, 'states' => $gst ? GstInvoice::STATES : [], 'preparer' => DB::table('users')->where('id', $q->prepared_by)->value('name'),
        ];
    }

    public static function pdf(object $q)
    {
        return Pdf::loadHTML(view('crmopportunities::quotes.sheet', self::sheet($q, true))->render())->setPaper('a4')->setOption('dpi', 96)->setOption('isFontSubsettingEnabled', true)
            ->download(str_replace('/', '-', $q->number) . '.pdf');
    }

    // ------------------------------------------------------------------ sending it

    /** Who can get it: the deal's contact first, the account, its other contacts; a deal without an account has its lead. @return array<string, array{name: string, email: ?string, number: ?string}> */
    public static function people(object $q): array
    {
        $o = DB::table('crm_opportunities')->where('id', $q->opportunity_id)->first();
        $people = [];
        $add = function (string $key, $name, $email, $phone) use (&$people) {
            $email = filter_var(trim((string) $email), FILTER_VALIDATE_EMAIL) ?: null;
            $number = ContactMatch::digits($phone);

            if ($email || $number) {
                $people[$key] = ['name' => trim((string) $name) ?: ($email ?: '+' . $number), 'email' => $email, 'number' => $number];
            }
        };

        if ($o->client_id) {
            foreach (DB::table('client_contacts')->where('user_id', $o->client_id)->where(fn ($w) => $w->whereNull('contact_status')->orWhereNotIn('contact_status', ['left', 'do_not_contact']))
                ->orderByRaw('id = ? desc', [(int) $o->contact_id])->orderBy('contact_name')->get() as $c) {
                $add('c' . $c->id, $c->contact_name, $c->email, $c->mobile ?: $c->phone);
            }

            $u = DB::table('users')->where('id', $o->client_id)->first(['id', 'name', 'email', 'mobile']);
            $u && $add('a' . $u->id, $u->name, $u->email, $u->mobile);
        } elseif ($o->lead_id && ($l = DB::table('crm_leads')->where('id', $o->lead_id)->whereNull('deleted_at')->first())) {
            $add('l' . $l->id, $l->first_name . ' ' . $l->last_name, $l->email, $l->mobile ?: $l->phone);
        }

        return $people;
    }

    /** Whose messages it belongs to, for WhatsApp. */
    public static function subject(object $q): ?object
    {
        if ($q->client_id) {
            return (object) ['type' => 'account', 'id' => (int) $q->client_id, 'client_id' => (int) $q->client_id];
        }

        $lead = DB::table('crm_opportunities')->where('id', $q->opportunity_id)->value('lead_id');

        return $lead ? (object) ['type' => 'lead', 'id' => (int) $lead, 'client_id' => null] : null;
    }

    /** The message as first written; {name} stays for the person chosen. */
    public static function text(object $q, string $url): string
    {
        $until = $q->validity_date ? ' It is valid until ' . \Carbon\Carbon::parse($q->validity_date)->format('d M Y') . '.' : '';

        return "Dear {name},\n\nOur quotation {$q->number} for {$q->opp_name} is ready: {$q->currency} " . \AppModules\Crm\Support\Money::num((float) $q->total, 2, $q->currency) . " including tax.{$until}\n\nYou can read it, download it and answer here:\n{$url}\n\nRegards,\n"
            . user()->name . "\n" . company()->company_name;
    }

    /** Can the portal send email at all? */
    public static function mailReady(): bool
    {
        return self::microsoft() || !in_array(config('mail.default'), [null, '', 'log', 'array'], true);
    }

    private static function microsoft(): bool
    {
        return InboxMicrosoft::on() && InboxMicrosoft::ready() && Inbox::settings()['username'] !== '';
    }

    /** From the sales mailbox on Microsoft 365 when that is connected, else the portal's own mail with answers to the sender. @throws \Throwable */
    public static function email(object $q, array $to, string $subject, string $text, string $url): void
    {
        if (!self::mailReady()) {
            throw new RuntimeException(__('No email account is connected yet. Copy the link and share it.'));
        }

        $html = view('crmopportunities::quotes.email', ['text' => $text, 'url' => $url, 'company' => company()])->render();

        if (self::microsoft()) {
            $s = InboxMicrosoft::settings();
            (new GraphMailbox($s['tenant'], $s['client'], Crypt::decryptString((string) CrmSettings::get('ai.mail.ms_secret', '')), Inbox::settings()['username']))
                ->send($to['email'], $to['name'], $subject, $html);
        } else {
            $from = SmtpSetting::first()?->mail_from_email ?: config('mail.from.address');
            $me = user();
            Mail::html($html, fn ($m) => $m->to($to['email'], $to['name'])->subject($subject)->from($from, company()->company_name)->replyTo($me->email, $me->name));
        }

        DB::table('crm_activities')->insert(['company_id' => company()->id, 'subject_type' => 'opportunity', 'subject_id' => $q->opportunity_id, 'client_id' => $q->client_id, 'type' => 'email',
            'summary' => 'Quote ' . $q->number . ' emailed to ' . $to['name'] . ' (' . $to['email'] . ')', 'happened_at' => now(), 'created_by' => user()->id, 'created_at' => now(), 'updated_at' => now()]);
    }
}
