<?php

namespace AppModules\CrmAi\Services;

use AppModules\Crm\Support\Options;
use AppModules\CrmLeads\Services\Leads;
use AppModules\CrmLeads\Services\Questionnaire;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "Fill from text or file" on the lead and tender forms: what a salesperson pastes (an e-mail, a WhatsApp chat, a
 * signature, notes) or uploads (a business card photo, an RFQ or tender PDF, an e-mail / vCard file) becomes form fields.
 * With AI: everything it can find, in the form's own lists. Without AI (off, no key, limit used): the plain reader
 * (Basic) - contact details, amounts, dates, reference numbers.
 *
 * Returns the fields keyed by the form's input names (e.g. "country_id", "service_lines[]", "answers[gis][software][]"),
 * only what was found; the page fills the empty fields and shows what it filled. Nothing is saved here.
 */
class Fill
{
    // ------------------------------------------------------------------ leads

    public const LEAD_LISTS = ['industry' => 'industry', 'client_type' => 'client_type', 'salutation' => 'salutation', 'contact_role' => 'contact_role',
        'source' => 'lead_source', 'budget_status' => 'budget_status', 'procurement_type' => 'procurement_type', 'currency' => 'currency',
        'expected_timeline' => 'expected_timeline', 'preferred_contact' => 'preferred_contact'];

    private const LEAD_TEXT = ['company_name' => 191, 'website' => 191, 'first_name' => 100, 'last_name' => 100, 'title' => 120, 'email' => 191, 'email2' => 191,
        'mobile' => 30, 'phone' => 30, 'state' => 120, 'city' => 120, 'street' => 255, 'postcode' => 20, 'campaign' => 191, 'trigger' => 4000,
        'decision_maker_name' => 150, 'decision_maker_title' => 150, 'competitor' => 191, 'next_action' => 191, 'description' => 4000];

    /** @return array{fields: array, mode: string, note: ?string} */
    public static function lead(string $text, ?array $file, string $helper = 'fill'): array
    {
        $ai = Ai::make();
        $why = $ai->why($helper);
        if ($why === null) {
            try {
                $data = $ai->json($helper, self::leadInstructions(!$file || $file[1] === 'application/pdf' || trim($text) !== ''), $text, self::leadSchema(), $file);

                return ['fields' => self::cleanLead($data), 'mode' => 'ai', 'note' => null];
            } catch (\RuntimeException $e) {
                if ($file || trim($text) === '') {
                    throw $e;
                }
                $why = Ai::FAILED; // AI did not answer: the plain reader still fills what it can
            }
        }
        if ($file) {
            throw new \RuntimeException(__('Reading a photo or PDF needs AI.') . ' ' . __($why) . ' ' . __('Paste the text instead.'));
        }

        return ['fields' => self::basicLead($text), 'mode' => 'basic', 'note' => $why];
    }

    public static function leadSchema(): array
    {
        $s = ['type' => ['string', 'null']];
        $props = array_fill_keys(array_keys(self::LEAD_TEXT), $s);
        foreach (self::LEAD_LISTS as $field => $list) {
            $props[$field] = self::enum(array_keys(Options::pairs($list)));
        }
        $props['service_line'] = self::enum(array_keys(Leads::lines()));
        $props['service_lines'] = ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_values(array_map('strval', array_keys(Options::pairs('service_line'))))]];
        $props['country'] = $s;
        $props['estimated_value'] = ['type' => ['number', 'null']];
        $props['employees_count'] = ['type' => ['integer', 'null']];
        $props['expected_decision_date'] = $s;
        $props['next_action_date'] = $s;
        $props['preferred_meeting_date'] = $s;
        $props['requirements'] = ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['key', 'answer'],
            'properties' => ['key' => ['type' => 'string'], 'answer' => ['type' => 'string']]]];

        return ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($props), 'properties' => $props];
    }

    /** @param  bool  $work  with the service-line questions (most of the request); a photo alone is a visiting card, which has no answers to them */
    private static function leadInstructions(bool $work = true): string
    {
        $tz = company()->timezone;
        $lists = collect(self::LEAD_LISTS)->map(fn ($list, $field) => $field . ': ' . collect(Options::pairs($list))->map(fn ($l, $k) => $k . ' = ' . $l)->implode('; '))->implode("\n");
        $lines = collect(Leads::lines())->map(fn ($l, $k) => $k . ' = ' . $l)->implode('; ');
        $questions = collect(Questionnaire::all())->map(fn ($qs, $line) => collect($qs)->map(fn ($q, $key) => '  ' . $line . '.' . $key . ' (' . $q[0] . ', ' . $q[1]
            . ($q[2] ? ': ' . implode(' | ', $q[2]) : '') . ')')->implode("\n"))->implode("\n");

        return 'You fill a sales lead form for ' . (company()->company_name ?? 'our company') . ' (GIS, survey, CAD / BIM, engineering and software services) '
            . 'from what a salesperson pasted or uploaded: an e-mail, a WhatsApp chat, a business card, a signature, an RFQ or meeting notes. '
            . 'Use only what the input says; null (or an empty list) for anything not in it - never guess or invent. '
            . 'The lead is the CLIENT (the other company), not ' . (company()->company_name ?? 'us') . ': skip our own people, address and signature. '
            . 'Today is ' . now($tz)->format('l j F Y') . ' (' . $tz . '); dates as YYYY-MM-DD, relative dates ("next Friday") turned into dates. '
            . 'estimated_value: a plain number in the stated currency (1 lakh = 100000, 1 crore = 10000000). website without http. '
            . 'If only one name of the person is known, put it in last_name. mobile = a mobile number, phone = a landline. '
            . 'description: 2-4 short lines on what they need (scope, quantities, location, deadline). trigger: why they want it now, if said. '
            . 'next_action: the obvious next step if the input implies one (e.g. "Send proposal"), with next_action_date if a date is implied. '
            . 'For fields with a list, answer with the key (left of "=") or null:' . "\n" . $lists . "\nservice_line: " . $lines
            . "\nservice_lines: two or more keys when service_line = multiple, else empty.\n"
            . (!$work ? 'requirements: an empty list.' : 'requirements: answers to these service-line questions, only when the input answers them; key as "line.key"; for a select the answer is '
            . 'exactly one of its options; for a multi, the options joined with ", "; bool as yes / no; date as YYYY-MM-DD:' . "\n" . $questions);
    }

    /** The AI's answer checked against the form: unknown list values, bad e-mails, past dates and unknown questions dropped. */
    public static function cleanLead(array $d): array
    {
        $out = [];
        foreach (self::LEAD_TEXT as $k => $len) {
            $v = self::str($d[$k] ?? null, $len);
            if ($v !== null) {
                $out[$k] = $v;
            }
        }
        foreach (['email', 'email2'] as $k) {
            if (isset($out[$k])) {
                $out[$k] = mb_strtolower($out[$k]);
                if (!filter_var($out[$k], FILTER_VALIDATE_EMAIL)) {
                    unset($out[$k]);
                }
            }
        }
        if (isset($out['website'])) {
            $out['website'] = preg_replace('#^https?://(www\.)?#i', '', rtrim($out['website'], '/'));
        }
        foreach (self::LEAD_LISTS as $field => $list) {
            $v = self::str($d[$field] ?? null, 191);
            if ($v !== null && Options::find($list, $v)) {
                $out[$field] = $v;
            }
        }
        $line = self::str($d['service_line'] ?? null, 60);
        if ($line && array_key_exists($line, Leads::lines())) {
            $chosen = array_values(array_intersect((array) ($d['service_lines'] ?? []), array_keys(Options::pairs('service_line'))));
            if ($line !== 'multiple' || count($chosen) >= 2) {
                $out['service_line'] = $line;
                if ($line === 'multiple') {
                    $out['service_lines[]'] = $chosen;
                }
            }
        }
        if (is_numeric($d['estimated_value'] ?? null) && $d['estimated_value'] > 0) {
            $out['estimated_value'] = round((float) $d['estimated_value'], 2);
        }
        if (is_numeric($d['employees_count'] ?? null) && $d['employees_count'] > 0) {
            $out['employees_count'] = (int) $d['employees_count'];
        }
        if ($c = self::country($d['country'] ?? null)) {
            $out['country_id'] = $c;
        }
        foreach (['expected_decision_date', 'next_action_date', 'preferred_meeting_date'] as $k) {
            if ($v = self::futureDate($d[$k] ?? null)) {
                $out[$k] = $v;
            }
        }

        // the questionnaire answers, as the form names them
        $all = Questionnaire::all();
        foreach ((array) ($d['requirements'] ?? []) as $r) {
            [$ln, $key] = array_pad(explode('.', (string) ($r['key'] ?? ''), 2), 2, null);
            $q = $all[$ln][$key] ?? null;
            $answer = trim((string) ($r['answer'] ?? ''));
            if (!$q || $answer === '') {
                continue;
            }
            [, $type, $options] = $q;
            $name = "answers[$ln][$key]";
            $match = fn ($a) => collect($options)->first(fn ($o) => mb_strtolower($o) === mb_strtolower(trim($a)));
            switch ($type) {
                case 'multi':
                    $vals = array_values(array_filter(array_map($match, preg_split('/\s*[,;|]\s*/', $answer))));
                    if ($vals) {
                        $out[$name . '[]'] = $vals;
                    }
                    break;
                case 'select':
                    if ($m = $match($answer)) {
                        $out[$name] = $m;
                    }
                    break;
                case 'bool':
                    $b = preg_match('/^(yes|y|true|1)$/i', $answer) ? '1' : (preg_match('/^(no|n|false|0)$/i', $answer) ? '0' : null);
                    if ($b !== null) {
                        $out[$name] = $b;
                    }
                    break;
                case 'number':
                    if (is_numeric($answer)) {
                        $out[$name] = $answer;
                    }
                    break;
                case 'date':
                    if ($v = self::anyDate($answer)) {
                        $out[$name] = $v;
                    }
                    break;
                default:
                    $out[$name] = mb_substr($answer, 0, $type === 'long' ? 4000 : 255);
            }
        }

        return $out;
    }

    /** The plain reader: contact details, an amount, the text as the description. */
    public static function basicLead(string $text): array
    {
        $c = Basic::contact($text);
        $out = [];
        foreach (['company_name', 'website', 'first_name', 'last_name', 'title', 'email', 'email2', 'mobile', 'phone', 'street', 'city', 'state', 'postcode'] as $k) {
            if (!empty($c[$k])) {
                $out[$k] = mb_substr((string) $c[$k], 0, self::LEAD_TEXT[$k] ?? 191);
            }
        }
        if ($id = self::country($c['country'] ?? null)) {
            $out['country_id'] = $id;
        }
        if ($amount = Basic::amount($text)) {
            $out['estimated_value'] = $amount;
        }
        if (stripos($text, 'BEGIN:VCARD') === false && mb_strlen(trim($text)) > 30) {
            $out['description'] = mb_substr(Basic::tidy($text), 0, 1500);
        }

        return $out;
    }

    // ------------------------------------------------------------------ tenders

    public static function tender(string $text, ?array $file): array
    {
        $ai = Ai::make();
        $why = $ai->why('fill');
        if ($why === null) {
            try {
                $data = $ai->json('fill', self::tenderInstructions(), $text, self::tenderSchema(), $file, 6000);

                return ['fields' => self::cleanTender($data), 'mode' => 'ai', 'note' => null];
            } catch (\RuntimeException $e) {
                if ($file || trim($text) === '') {
                    throw $e;
                }
                $why = Ai::FAILED; // AI did not answer: the plain reader still fills what it can
            }
        }
        if ($file) {
            throw new \RuntimeException(__('Reading a photo or PDF needs AI.') . ' ' . __($why) . ' ' . __('Paste the text instead.'));
        }

        return ['fields' => self::basicTender($text), 'mode' => 'basic', 'note' => $why];
    }

    private const TENDER_TEXT = ['title' => 255, 'authority' => 191, 'reference_no' => 120, 'portal_url' => 500, 'prebid_link' => 500,
        'emd_exempt_details' => 255, 'next_action' => 191, 'description' => 4000];

    public static function tenderSchema(): array
    {
        $s = ['type' => ['string', 'null']];
        $props = array_fill_keys(array_keys(self::TENDER_TEXT), $s);
        $props['type'] = self::enum(array_keys(\AppModules\CrmTenders\Services\Tenders::TYPES));
        $props['service_line'] = self::enum(array_keys(Options::pairs('service_line')));
        $props['currency'] = self::enum(array_keys(Options::pairs('currency')));
        foreach (['deadline_at', 'prebid_at', 'tech_opening_at', 'fin_opening_at'] as $k) {
            $props[$k] = $s;
        }
        foreach (['publication_date', 'bid_validity_until', 'next_action_date'] as $k) {
            $props[$k] = $s;
        }
        foreach (['estimated_value', 'tender_fee', 'emd_amount'] as $k) {
            $props[$k] = ['type' => ['number', 'null']];
        }
        $props['emd_exempt'] = ['type' => ['boolean', 'null']];
        $props['checklist'] = ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_values(array_map('strval', array_keys(Options::pairs('tender_document'))))]];

        return ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($props), 'properties' => $props];
    }

    private static function tenderInstructions(): string
    {
        $tz = company()->timezone;
        $docs = collect(Options::pairs('tender_document'))->map(fn ($l, $k) => $k . ' = ' . $l)->implode('; ');

        return 'You register a tender / RFP / RFQ for ' . (company()->company_name ?? 'our company') . ' from its notice or document (pasted text or a PDF). '
            . 'Use only what the document says; null for anything not in it - never guess. Today is ' . now($tz)->format('j F Y') . ' (' . $tz . '). '
            . 'title: the name of work. authority: the tendering department / organisation. reference_no: the tender / NIT / RFP number. '
            . 'Date-times (deadline_at = last date and time of bid submission, prebid_at, tech_opening_at, fin_opening_at) as YYYY-MM-DDTHH:MM in 24 hours; '
            . 'dates (publication_date, bid_validity_until) as YYYY-MM-DD; when validity is given as days, count from the submission deadline. '
            . 'Amounts as plain numbers (1 lakh = 100000, 1 crore = 10000000). emd_exempt true only if the document exempts e.g. MSME / NSIC bidders and says so. '
            . 'type: government, psu or private (by the authority). service_line keys: ' . collect(Options::pairs('service_line'))->map(fn ($l, $k) => $k . ' = ' . $l)->implode('; ') . '. '
            . 'checklist: the documents the bid must include, as these keys: ' . $docs . '. '
            . 'description: 4-8 short lines - scope and quantities, location, duration, key eligibility (turnover, experience, certifications), '
            . 'payment terms and anything unusual. next_action: the first thing to do (e.g. "Attend pre-bid", "Buy tender document", "Prepare EMD").';
    }

    public static function cleanTender(array $d): array
    {
        $out = [];
        foreach (self::TENDER_TEXT as $k => $len) {
            if (($v = self::str($d[$k] ?? null, $len)) !== null) {
                $out[$k] = $v;
            }
        }
        foreach (['portal_url', 'prebid_link'] as $k) {
            if (isset($out[$k]) && !preg_match('#^https?://#i', $out[$k])) {
                unset($out[$k]);
            }
        }
        if (isset($d['type']) && array_key_exists($d['type'], \AppModules\CrmTenders\Services\Tenders::TYPES)) {
            $out['type'] = $d['type'];
        }
        foreach (['service_line' => 'service_line', 'currency' => 'currency'] as $k => $list) {
            if (!empty($d[$k]) && Options::find($list, (string) $d[$k])) {
                $out[$k] = (string) $d[$k];
            }
        }
        foreach (['deadline_at', 'prebid_at', 'tech_opening_at', 'fin_opening_at'] as $k) {
            if (!empty($d[$k])) {
                try {
                    $out[$k] = Carbon::parse((string) $d[$k], company()->timezone)->format('Y-m-d\TH:i');
                } catch (\Throwable) {
                }
            }
        }
        foreach (['publication_date', 'bid_validity_until'] as $k) {
            if ($v = self::anyDate($d[$k] ?? null)) {
                $out[$k] = $v;
            }
        }
        if ($v = self::futureDate($d['next_action_date'] ?? null)) {
            $out['next_action_date'] = $v;
        }
        foreach (['estimated_value', 'tender_fee', 'emd_amount'] as $k) {
            if (is_numeric($d[$k] ?? null) && $d[$k] >= 0) {
                $out[$k] = (string) round((float) $d[$k], 2);
            }
        }
        if (($d['emd_exempt'] ?? null) === true) {
            $out['emd_exempt'] = '1';
        }
        $docs = array_values(array_intersect((array) ($d['checklist'] ?? []), array_keys(Options::pairs('tender_document'))));
        if ($docs) {
            $out['checklist[]'] = $docs;
        }
        if (!empty($out['authority']) && ($client = self::account($out['authority']))) {
            $out['client_id'] = (string) $client;
        }

        return $out;
    }

    /** The plain reader for a tender notice: reference, title, dates by their labels, fee, EMD, value, link. */
    public static function basicTender(string $text): array
    {
        $out = [];
        $lines = preg_split('/\r?\n/', $text);
        $after = function (string $label) use ($lines) {
            foreach ($lines as $i => $l) {
                if (preg_match('/' . $label . '/i', $l)) {
                    $rest = trim(preg_replace('/^.*?(' . $label . ')[^:\-–]*[:\-–]?/i', '', $l));

                    return $rest !== '' ? $rest : trim($lines[$i + 1] ?? '');
                }
            }

            return null;
        };
        $when = function (?string $s, bool $withTime) {
            if (!$s || !($date = Basic::date($s, now(company()->timezone)->startOfDay()->subYears(1)))) {
                return null;
            }
            if (!$withTime) {
                return $date;
            }
            $time = preg_match('/\b(\d{1,2})[:.](\d{2})\s*(am|pm|hrs|hours)?\b/i', $s, $t)
                ? sprintf('%02d:%02d', in_array(strtolower($t[3] ?? ''), ['am', 'pm'], true) ? ((int) $t[1] % 12) + (strtolower($t[3]) === 'pm' ? 12 : 0) : min(23, (int) $t[1]), (int) $t[2]) : '17:00';

            return $date . 'T' . $time;
        };

        if (preg_match('/\b(?:tender|bid|nit|rfp|rfq|e-?tender|enquiry)\s*(?:no|number|id|ref(?:erence)?)\.?\s*[:\-–]?\s*([A-Z0-9][A-Z0-9\/\-_.]{3,60})/i', $text, $m)) {
            $out['reference_no'] = $m[1];
        }
        if ($v = $after('name of (the )?work|work name|title of (the )?(work|tender)|subject|tender title')) {
            $out['title'] = mb_substr(trim($v, ' :-'), 0, 255);
        }
        if ($v = $after('tendering authority|organisation|organization|department|issued by')) {
            $out['authority'] = mb_substr(trim($v, ' :-'), 0, 191);
        }
        if ($v = $when($after('last date|bid submission end|submission deadline|closing date|due date|bid due'), true)) {
            $out['deadline_at'] = $v;
        }
        if ($v = $when($after('pre[- ]?bid'), true)) {
            $out['prebid_at'] = $v;
        }
        if ($v = $when($after('technical bid opening|bid opening|opening of technical'), true)) {
            $out['tech_opening_at'] = $v;
        }
        if ($v = $when($after('publish(ed)? date|publication date|date of issue'), false)) {
            $out['publication_date'] = $v;
        }
        foreach (['emd_amount' => 'emd|earnest money|bid security', 'tender_fee' => 'tender fee|document fee|cost of (the )?tender', 'estimated_value' => 'estimated (cost|value)|project cost|tender value|ecv'] as $k => $label) {
            $v = $after($label);
            if ($v && (($a = Basic::amount($v)) || (preg_match('/(\d{1,3}(?:,\d{2,3})+|\d{3,})(?:\.\d+)?/', $v, $n) && ($a = (float) str_replace(',', '', $n[1]))))) {
                $out[$k] = (string) $a;
            }
        }
        if (preg_match('/https?:\/\/[^\s"<>]+/i', $text, $u)) {
            $out['portal_url'] = rtrim($u[0], '.,;)');
        }
        if (preg_match('/\b(msme|nsic|udyam)\b.{0,60}\bexempt/i', $text)) {
            $out['emd_exempt'] = '1';
        }
        $out['description'] = mb_substr(Basic::tidy($text), 0, 2000);

        return $out;
    }

    // ------------------------------------------------------------------ helpers

    public static function enum(array $keys): array
    {
        $keys = array_values(array_map('strval', $keys));

        return $keys ? ['type' => ['string', 'null'], 'enum' => array_merge($keys, [null])] : ['type' => ['string', 'null']];
    }

    public static function str($v, int $len): ?string
    {
        if (!is_scalar($v)) {
            return null;
        }
        $v = trim((string) $v);

        return $v === '' || strtolower($v) === 'null' ? null : mb_substr($v, 0, $len);
    }

    public static function anyDate($v): ?string
    {
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}/', $v)) {
            return null;
        }
        try {
            return Carbon::parse(substr($v, 0, 10))->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    public static function futureDate($v): ?string
    {
        $d = self::anyDate($v);

        return $d && $d >= now(company()->timezone)->toDateString() ? $d : null;
    }

    public static function country($name): ?int
    {
        $name = is_string($name) ? trim($name) : '';
        if ($name === '') {
            return null;
        }
        $id = DB::table('countries')->where(fn ($q) => $q->where('nicename', $name)->orWhere('name', $name)->orWhere('iso', strtoupper($name))->orWhere('iso3', strtoupper($name)))->value('id');

        return $id ? (int) $id : null;
    }

    /** An existing account whose name matches (for a tender's authority). */
    public static function account(string $name): ?int
    {
        $id = DB::table('client_details')->where('company_id', company()->id)->where('company_name', $name)->value('user_id');

        return $id ? (int) $id : null;
    }
}
