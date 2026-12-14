<?php

namespace AppModules\CrmAi\Services;

use AppModules\Crm\Support\Options;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * "Fill from text or file" on more CRM forms (phase 4, 2026-12-14). Same rules as Fill (lead / tender):
 * only what the document says, keyed by the form's input names, the page fills only EMPTY fields (plus the few
 * listed in "force", which always carry a default), highlighted, with Undo. Nothing is saved here.
 *   opportunity  - an RFQ / enquiry e-mail / meeting notes -> the opportunity form
 *   po           - the client's purchase order (PDF / photo / text) -> the PO form, with payment milestones
 *   empanelment  - a vendor registration notice / portal e-mail -> the vendor registration form
 *   corrigendum  - a tender corrigendum / addendum -> the corrigendum form (new deadline only when it changes)
 * Plus queries(): suggested pre-bid queries for a tender.
 */
class FormFill
{
    public const KINDS = ['opportunity', 'po', 'empanelment', 'corrigendum'];

    /** @return array{fields: array, mode: string, note: ?string, force: string[], rows?: array} */
    public static function run(string $kind, string $text, ?array $file, ?object $context = null): array
    {
        [$instructions, $schema, $clean, $basic, $force] = match ($kind) {
            'opportunity' => [self::oppInstructions(), self::oppSchema(), fn ($d) => self::cleanOpp($d), fn ($t) => self::basicOpp($t), []],
            'po' => [self::poInstructions($context), self::poSchema(), fn ($d) => self::cleanPo($d), fn ($t) => self::basicPo($t), ['currency', 'value']],
            'empanelment' => [self::empInstructions(), self::empSchema(), fn ($d) => self::cleanEmp($d), fn ($t) => self::basicEmp($t), ['registration_type']],
            'corrigendum' => [self::corrInstructions($context), self::corrSchema(), fn ($d) => self::cleanCorr($d, $context), fn ($t) => self::basicCorr($t, $context), ['issued_on']],
        };

        $ai = Ai::make();
        $why = $ai->why('fill');
        if ($why === null) {
            try {
                $data = $ai->json('fill', $instructions, $text, $schema, $file, 4000);
                $out = $clean($data);
                $rows = $out['_rows'] ?? null;
                unset($out['_rows']);

                return ['fields' => $out, 'mode' => 'ai', 'note' => null, 'force' => $force] + ($rows ? ['rows' => $rows] : []);
            } catch (RuntimeException $e) {
                if ($file || trim($text) === '') {
                    throw $e;
                }
                $why = Ai::FAILED;
            }
        }
        if ($file) {
            throw new RuntimeException(__('Reading a photo or PDF needs AI.') . ' ' . __($why) . ' ' . __('Paste the text instead.'));
        }

        return ['fields' => $basic($text), 'mode' => 'basic', 'note' => $why, 'force' => $force];
    }

    private static function us(): string
    {
        return company()->company_name ?? 'our company';
    }

    private static function today(): string
    {
        $tz = company()->timezone;

        return 'Today is ' . now($tz)->format('l j F Y') . ' (' . $tz . '); dates as YYYY-MM-DD. ';
    }

    private static function listText(string $list): string
    {
        return collect(Options::pairs($list))->map(fn ($l, $k) => $k . ' = ' . $l)->implode('; ');
    }

    private static function pick(string $list, $v): ?string
    {
        $v = Fill::str($v, 191);

        return $v !== null && Options::find($list, $v) ? $v : null;
    }

    private static function money($v): ?string
    {
        return is_numeric($v) && $v > 0 ? (string) round((float) $v, 2) : null;
    }

    /** An account whose name matches (exactly, then contains / is contained). */
    public static function accountLike(?string $name): ?int
    {
        $name = trim((string) $name);
        if (mb_strlen($name) < 3) {
            return null;
        }
        if ($id = Fill::account($name)) {
            return $id;
        }
        $core = trim(preg_replace('/\b(pvt|private|ltd|limited|llp|inc|corporation|corp|co|company|the)\b\.?/i', '', $name), " .,&-");
        if (mb_strlen($core) < 4) {
            return null;
        }
        $ids = DB::table('client_details')->where('company_id', company()->id)->where('company_name', 'like', '%' . addcslashes($core, '%_') . '%')->limit(2)->pluck('user_id');

        return $ids->count() === 1 ? (int) $ids[0] : null;
    }

    // ------------------------------------------------------------------ opportunity

    private const OPP_TEXT = ['name' => 255, 'description' => 4000, 'location' => 191, 'competitor' => 191, 'next_step' => 191];

    public static function oppSchema(): array
    {
        $s = ['type' => ['string', 'null']];
        $props = array_fill_keys(array_keys(self::OPP_TEXT), $s);
        $props['client_name'] = $s;
        foreach (['service_line' => 'service_line', 'procurement_type' => 'procurement_type', 'budget_status' => 'budget_status', 'currency' => 'currency', 'opp_type' => 'opportunity_type'] as $k => $list) {
            $props[$k] = Fill::enum(array_keys(Options::pairs($list)));
        }
        $props['estimated_value'] = ['type' => ['number', 'null']];
        foreach (['expected_close_date', 'expected_start_date', 'next_step_date'] as $k) {
            $props[$k] = $s;
        }

        return ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($props), 'properties' => $props];
    }

    private static function oppInstructions(): string
    {
        return 'You fill a sales opportunity (deal) form for ' . self::us() . ' (GIS, survey, CAD / BIM, engineering and software services) from an RFQ, '
            . 'an enquiry e-mail, meeting notes or a scope document. Use only what the input says; null for anything not in it - never guess. ' . self::today()
            . 'name: a short deal name, "<client short name> - <what>" (e.g. "NMDC - Drone survey of 3 mines"). client_name: the client company (not us). '
            . 'description: 3-6 short lines - problem, scope and quantities, deliverables, location, deadline. location: the site / city. '
            . 'estimated_value: a plain number (1 lakh = 100000, 1 crore = 10000000), only when a budget / value is stated. '
            . 'expected_close_date: when the client will decide or award; expected_start_date: when work starts. '
            . 'next_step: the obvious next step (e.g. "Send proposal by 20 Jan"), next_step_date its date. competitor: a named competitor or incumbent. '
            . 'For fields with a list, the key (left of "=") or null: service_line: ' . self::listText('service_line') . '. procurement_type: ' . self::listText('procurement_type')
            . '. budget_status: ' . self::listText('budget_status') . '. opp_type: ' . self::listText('opportunity_type') . '. currency: ' . self::listText('currency') . '.';
    }

    public static function cleanOpp(array $d): array
    {
        $out = [];
        foreach (self::OPP_TEXT as $k => $len) {
            if (($v = Fill::str($d[$k] ?? null, $len)) !== null) {
                $out[$k] = $v;
            }
        }
        foreach (['service_line' => 'service_line', 'procurement_type' => 'procurement_type', 'budget_status' => 'budget_status', 'currency' => 'currency', 'opp_type' => 'opportunity_type'] as $k => $list) {
            if ($v = self::pick($list, $d[$k] ?? null)) {
                $out[$k] = $v;
            }
        }
        if ($v = self::money($d['estimated_value'] ?? null)) {
            $out['estimated_value'] = $v;
        }
        foreach (['expected_close_date', 'expected_start_date', 'next_step_date'] as $k) {
            if ($v = Fill::futureDate($d[$k] ?? null)) {
                $out[$k] = $v;
            }
        }
        if ($c = self::accountLike($d['client_name'] ?? null)) {
            $out['client_id'] = (string) $c;
        }

        return $out;
    }

    public static function basicOpp(string $text): array
    {
        $out = [];
        $c = Basic::contact($text);
        if (!empty($c['company_name']) && ($id = self::accountLike($c['company_name']))) {
            $out['client_id'] = (string) $id;
        }
        if (preg_match('/^\s*(?:subject|sub|re)\s*[:\-]\s*(.+)$/im', $text, $m)) {
            $out['name'] = mb_substr(trim(preg_replace('/^(re|fw|fwd)\s*:\s*/i', '', $m[1])), 0, 255);
        }
        if ($a = Basic::amount($text)) {
            $out['estimated_value'] = (string) $a;
        }
        if ($n = Basic::nextStep($text)) {
            $out['next_step'] = $n;
        }
        if (mb_strlen(trim($text)) > 30) {
            $out['description'] = mb_substr(Basic::tidy($text), 0, 1500);
        }

        return $out;
    }

    // ------------------------------------------------------------------ purchase order

    public static function poSchema(): array
    {
        $s = ['type' => ['string', 'null']];
        $props = ['client_po_number' => $s, 'po_date' => $s, 'expiry_date' => $s, 'start_date' => $s, 'value' => ['type' => ['number', 'null']],
            'currency' => Fill::enum(array_keys(Options::pairs('currency'))), 'payment_terms' => Fill::enum(array_keys(Options::pairs('payment_terms'))),
            'billing_address' => $s, 'project_name' => $s, 'notes' => $s,
            'milestones' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['name', 'percent', 'trigger', 'due_date'],
                'properties' => ['name' => ['type' => 'string'], 'percent' => ['type' => ['number', 'null']], 'trigger' => Fill::enum(array_keys(Options::pairs('milestone_trigger'))), 'due_date' => $s]]]];

        return ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($props), 'properties' => $props];
    }

    private static function poInstructions(?object $o): string
    {
        return 'You read a client\'s purchase order (or work order / award letter) sent to ' . self::us() . ' and fill our PO record. '
            . ($o ? 'It should be for the deal "' . $o->name . '" with ' . ($o->client_name ?: 'the client') . '. ' : '')
            . 'Use only what the document says; null for anything not in it - never guess. ' . self::today()
            . 'client_po_number: the PO / WO / order number exactly as printed. po_date: the date on the PO. expiry_date: valid until / completion date if stated. '
            . 'start_date: work start date if stated. value: the total BEFORE tax (GST / VAT), plain number (1 lakh = 100000). '
            . 'billing_address: the client\'s bill-to address (not ours). project_name: a short name of the work. '
            . 'notes: 2-5 short lines - scope, deliverables, penalties / LD, retention, special conditions. '
            . 'payment_terms (days to pay after invoice), the key: ' . self::listText('payment_terms') . ' (milestone when payment is by stages). '
            . 'milestones: the payment stages with their % of the PO (they should add up to 100), trigger key: ' . self::listText('milestone_trigger')
            . ', due_date only when a date is printed; empty list if the PO has no stages. currency key: ' . self::listText('currency') . '.';
    }

    public static function cleanPo(array $d): array
    {
        $out = [];
        if ($v = Fill::str($d['client_po_number'] ?? null, 120)) {
            $out['client_po_number'] = $v;
        }
        foreach (['po_date' => false, 'expiry_date' => true, 'start_date' => false] as $k => $future) {
            if ($v = $future ? Fill::futureDate($d[$k] ?? null) : Fill::anyDate($d[$k] ?? null)) {
                $out[$k] = $v;
            }
        }
        if (isset($out['po_date']) && $out['po_date'] > now(company()->timezone)->toDateString()) {
            unset($out['po_date']);
        }
        if ($v = self::money($d['value'] ?? null)) {
            $out['value'] = $v;
        }
        foreach (['currency' => 'currency', 'payment_terms' => 'payment_terms'] as $k => $list) {
            if ($v = self::pick($list, $d[$k] ?? null)) {
                $out[$k] = $v;
            }
        }
        foreach (['billing_address' => 1000, 'project_name' => 191, 'notes' => 2000] as $k => $len) {
            if (($v = Fill::str($d[$k] ?? null, $len)) !== null) {
                $out[$k] = $v;
            }
        }
        $rows = [];
        foreach (array_slice((array) ($d['milestones'] ?? []), 0, 12) as $m) {
            $name = Fill::str($m['name'] ?? null, 191);
            $pct = is_numeric($m['percent'] ?? null) ? round((float) $m['percent'], 2) : null;
            if ($name === null || $pct === null || $pct <= 0 || $pct > 100) {
                continue;
            }
            $rows[] = ['name' => $name, 'percent' => $pct, 'trigger' => self::pick('milestone_trigger', $m['trigger'] ?? null) ?? '', 'due_date' => Fill::anyDate($m['due_date'] ?? null) ?? ''];
        }
        // only stages that add up to the whole PO are worth filling in
        if ($rows && abs(array_sum(array_column($rows, 'percent')) - 100) < 0.5) {
            $out['_rows'] = $rows;
        }

        return $out;
    }

    public static function basicPo(string $text): array
    {
        $out = [];
        if (preg_match('/\b(?:p\.?\s?o\.?|purchase order|work order|w\.?o\.?|order)\s*(?:no|number|#|ref)\.?\s*[:\-–]?\s*([A-Z0-9][A-Z0-9\/\-_.]{2,60})/i', $text, $m)) {
            $out['client_po_number'] = rtrim($m[1], '.');
        }
        $yearAgo = now(company()->timezone)->startOfDay()->subYears(1);
        if (preg_match('/\b(?:p\.?\s?o\.?|order)?\s*date\s*[:\-–]?\s*([^\n]{4,40})/i', $text, $m) && ($d = Basic::date($m[1], $yearAgo)) && $d <= now(company()->timezone)->toDateString()) {
            $out['po_date'] = $d;
        }
        foreach (['/\b(?:total|order value|po value|basic value|sub ?total|taxable value)\b[^\d\n]{0,25}(\d{1,3}(?:,\d{2,3})+(?:\.\d+)?|\d{4,}(?:\.\d+)?)/i'] as $re) {
            if (preg_match($re, $text, $m)) {
                $out['value'] = (string) (float) str_replace(',', '', $m[1]);
            }
        }
        if (!isset($out['value']) && ($a = Basic::amount($text))) {
            $out['value'] = (string) $a;
        }
        if (preg_match('/\b(\d{1,3})\s*days?\b[^\n]{0,30}\b(payment|credit|from (the )?(date of )?invoice)/i', $text, $m) && Options::find('payment_terms', $m[1])) {
            $out['payment_terms'] = $m[1];
        }
        if (mb_strlen(trim($text)) > 30) {
            $out['notes'] = mb_substr(Basic::tidy($text), 0, 1500);
        }

        return $out;
    }

    // ------------------------------------------------------------------ vendor registration

    public static function empSchema(): array
    {
        $s = ['type' => ['string', 'null']];
        $E = \AppModules\CrmEngage\Services\Empanelments::class;
        $props = ['client_name' => $s, 'registration_type' => Fill::enum(array_keys($E::TYPES)),
            'vendor_categories' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => $E::CATEGORIES]],
            'portal_url' => $s, 'reference_no' => $s, 'vendor_code' => $s, 'target_date' => $s, 'approved_on' => $s, 'certificate_expiry' => $s,
            'renewal_due' => $s, 'contact_email' => $s, 'contact_phone' => $s, 'next_action' => $s, 'next_action_date' => $s, 'remarks' => $s];

        return ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($props), 'properties' => $props];
    }

    private static function empInstructions(): string
    {
        $E = \AppModules\CrmEngage\Services\Empanelments::class;

        return 'You fill a vendor registration (empanelment) record for ' . self::us() . ' from a client\'s notice, invitation, portal e-mail or approval letter. '
            . 'Use only what the input says; null for anything not in it - never guess. ' . self::today()
            . 'client_name: the organisation we register with. registration_type: ' . collect($E::TYPES)->map(fn ($l, $k) => $k . ' = ' . $l)->implode('; ') . '. '
            . 'vendor_categories (any of): ' . implode(', ', $E::CATEGORIES) . '. portal_url: the registration link (https). '
            . 'target_date: the last date to apply / submit. reference_no: an application / acknowledgement number. vendor_code: a vendor / supplier code if already given. '
            . 'approved_on, certificate_expiry, renewal_due: only from an approval / certificate. contact_email / contact_phone: the client\'s person for the registration. '
            . 'next_action: the first thing to do (e.g. "Upload documents on the portal"), next_action_date its date. '
            . 'remarks: 2-6 short lines - documents needed, fee, validity, eligibility.';
    }

    public static function cleanEmp(array $d): array
    {
        $E = \AppModules\CrmEngage\Services\Empanelments::class;
        $out = [];
        if (isset($d['registration_type']) && array_key_exists($d['registration_type'], $E::TYPES)) {
            $out['registration_type'] = $d['registration_type'];
        }
        $cats = array_values(array_intersect((array) ($d['vendor_categories'] ?? []), $E::CATEGORIES));
        if ($cats) {
            $out['vendor_categories[]'] = $cats;
        }
        foreach (['portal_url' => 500, 'reference_no' => 100, 'vendor_code' => 100, 'contact_phone' => 30, 'next_action' => 191, 'remarks' => 2000] as $k => $len) {
            if (($v = Fill::str($d[$k] ?? null, $len)) !== null) {
                $out[$k] = $v;
            }
        }
        if (isset($out['portal_url']) && !preg_match('#^https?://#i', $out['portal_url'])) {
            unset($out['portal_url']);
        }
        if (($e = mb_strtolower((string) Fill::str($d['contact_email'] ?? null, 191))) && filter_var($e, FILTER_VALIDATE_EMAIL)) {
            $out['contact_email'] = $e;
        }
        foreach (['target_date' => true, 'approved_on' => false, 'certificate_expiry' => false, 'renewal_due' => false, 'next_action_date' => true] as $k => $future) {
            if ($v = $future ? Fill::futureDate($d[$k] ?? null) : Fill::anyDate($d[$k] ?? null)) {
                $out[$k] = $v;
            }
        }
        if ($c = self::accountLike($d['client_name'] ?? null)) {
            $out['client_id'] = (string) $c;
        }

        return $out;
    }

    public static function basicEmp(string $text): array
    {
        $out = [];
        $c = Basic::contact($text);
        if (!empty($c['email'])) {
            $out['contact_email'] = $c['email'];
        }
        if (!empty($c['mobile']) || !empty($c['phone'])) {
            $out['contact_phone'] = mb_substr((string) ($c['mobile'] ?: $c['phone']), 0, 30);
        }
        if (preg_match('/https?:\/\/[^\s"<>]+/i', $text, $u)) {
            $out['portal_url'] = rtrim($u[0], '.,;)');
        }
        if (preg_match('/\b(?:last date|closing date|due date|submit(?:ted)? (?:by|before)|on or before)\b[^\n]{0,40}/i', $text, $m) && ($d = Basic::date($m[0]))) {
            $out['target_date'] = $d;
        }
        if (preg_match('/\b(?:vendor|supplier)\s*(?:code|id|no)\.?\s*[:\-–]?\s*([A-Z0-9][A-Z0-9\/\-_.]{2,40})/i', $text, $m)) {
            $out['vendor_code'] = $m[1];
        }
        if (preg_match('/\brenewal\b/i', $text)) {
            $out['registration_type'] = 'renewal';
        }
        if (mb_strlen(trim($text)) > 30) {
            $out['remarks'] = mb_substr(Basic::tidy($text), 0, 1500);
        }

        return $out;
    }

    // ------------------------------------------------------------------ tender corrigendum

    public static function corrSchema(): array
    {
        $s = ['type' => ['string', 'null']];
        $props = ['number' => $s, 'issued_on' => $s, 'new_deadline_at' => $s, 'summary' => $s];

        return ['type' => 'object', 'additionalProperties' => false, 'required' => array_keys($props), 'properties' => $props];
    }

    private static function corrInstructions(?object $t): string
    {
        $tz = company()->timezone;

        return 'You read a tender corrigendum / addendum / amendment and fill its record. '
            . ($t ? 'The tender: "' . $t->title . '"' . ($t->reference_no ? ' (' . $t->reference_no . ')' : '') . '; its current submission deadline is '
                . ($t->deadline_at ? Carbon::parse($t->deadline_at)->timezone($tz)->format('Y-m-d H:i') : 'not set') . '. ' : '')
            . 'Use only what the document says; null for anything not in it. ' . self::today()
            . 'number: the corrigendum number. issued_on: its date (YYYY-MM-DD). new_deadline_at: the NEW last date and time for bid submission '
            . 'as YYYY-MM-DDTHH:MM (24 hours) only when the corrigendum changes it; otherwise null. '
            . 'summary: one or two plain sentences on what changes (dates, scope, quantities, eligibility, EMD, documents), at most 900 characters.';
    }

    public static function cleanCorr(array $d, ?object $t): array
    {
        $out = [];
        if ($v = Fill::str($d['number'] ?? null, 60)) {
            $out['number'] = $v;
        }
        if (($v = Fill::anyDate($d['issued_on'] ?? null)) && $v <= now(company()->timezone)->toDateString()) {
            $out['issued_on'] = $v;
        }
        if (!empty($d['new_deadline_at'])) {
            try {
                $new = Carbon::parse((string) $d['new_deadline_at'], company()->timezone);
                if (!$t || !$t->deadline_at || !$new->equalTo(Carbon::parse($t->deadline_at)->timezone(company()->timezone)->second(0))) {
                    $out['new_deadline_at'] = $new->format('Y-m-d\TH:i');
                }
            } catch (\Throwable) {
            }
        }
        if ($v = Fill::str($d['summary'] ?? null, 1000)) {
            $out['summary'] = $v;
        }

        return $out;
    }

    public static function basicCorr(string $text, ?object $t): array
    {
        $out = [];
        if (preg_match('/\b(?:corrigendum|addendum|amendment)\s*(?:no|number)?\.?\s*[:\-–]?\s*([A-Z0-9][A-Z0-9\/\-_.]{0,40})/i', $text, $m) && preg_match('/\d/', $m[1])) {
            $out['number'] = $m[1];
        }
        $yearAgo = now(company()->timezone)->startOfDay()->subYears(1);
        if (preg_match('/\b(?:dated|date)\s*[:\-–]?\s*([^\n]{4,30})/i', $text, $m) && ($d = Basic::date($m[1], $yearAgo)) && $d <= now(company()->timezone)->toDateString()) {
            $out['issued_on'] = $d;
        }
        // the rest of the line after "extended / revised / postponed / new last date"
        if (preg_match('/\b(?:extended|revised|postponed|new (?:last|due|closing) date)\b(?:\s+(?:up\s*to|upto|till|to|until|on|as))?\s*[:\-–]?\s*([^\n]{4,60})/i', $text, $m)
            && ($d = Basic::date($m[1]))) {
            $time = preg_match('/\b(\d{1,2})[:.](\d{2})\s*(am|pm|hrs|hours)?\b/i', $m[1], $tm)
                ? sprintf('%02d:%02d', in_array(strtolower($tm[3] ?? ''), ['am', 'pm'], true) ? ((int) $tm[1] % 12) + (strtolower($tm[3]) === 'pm' ? 12 : 0) : min(23, (int) $tm[1]), (int) $tm[2])
                : ($t && $t->deadline_at ? Carbon::parse($t->deadline_at)->timezone(company()->timezone)->format('H:i') : '17:00');
            $out['new_deadline_at'] = $d . 'T' . $time;
        }
        $out['summary'] = mb_substr(Basic::tidy($text), 0, 900);

        return $out;
    }

    // ------------------------------------------------------------------ pre-bid queries

    /** Standard queries used without AI, each asked only when the tender record does not answer it yet. */
    public const STANDARD = [
        'estimate' => 'Please share the estimated cost of the work.',
        'emd' => 'Please confirm whether MSME / Udyam registered firms are exempted from the EMD and the tender fee.',
        'scope' => 'Please share the exact quantities (area, length, number of sheets / layers) and the scale / accuracy required for each deliverable.',
        'data' => 'Please confirm which existing data (base maps, drawings, records, imagery) the department will provide, and in what format.',
        'format' => 'Please confirm the deliverable formats (e.g. SHP / GDB / DWG / PDF), the coordinate system and the software version expected.',
        'payment' => 'Please confirm the payment terms and the milestones on which payments will be released.',
        'jv' => 'Please confirm whether a joint venture / consortium or subcontracting of part of the work is allowed.',
        'experience' => 'Please confirm whether work done for PSUs / private clients counts toward the similar work experience.',
        'time' => 'Please confirm the completion period and whether it starts from the work order date or the date data is handed over.',
    ];

    /** @return array{queries: array<int, array{question: string, why: string}>, mode: string, note: ?string} */
    public static function queries(object $t, string $text, ?array $file): array
    {
        $asked = DB::table('crm_tender_queries')->where('tender_id', $t->id)->pluck('question')->map(fn ($q) => mb_strtolower(trim($q)))->all();
        $ai = Ai::make();
        $why = $ai->why('bid');
        if ($why === null && (trim($text) !== '' || $file)) {
            try {
                $profile = trim((string) \AppModules\Crm\Support\CrmSettings::get('ai.company_profile', ''));
                $data = $ai->json('bid', 'You help the bid team of ' . self::us() . ' (GIS, survey, CAD / BIM, engineering and software services) write pre-bid queries '
                    . 'to the tendering authority for "' . $t->title . '"' . ($t->authority ? ' (' . $t->authority . ')' : '') . '. From the tender text, list the 3-8 most '
                    . 'useful queries: unclear scope or quantities, missing data or formats, tight eligibility we may not meet, one-sided terms (penalties, payment, '
                    . 'liability), short timelines, EMD / fee exemptions. Each is one polite, specific question the authority can answer, quoting the clause or page '
                    . 'when known; why = in 10 words, what it protects for us. Do not ask what the text already answers. English.'
                    . ($profile !== '' ? "\nOur company: " . mb_substr($profile, 0, 3000) : '')
                    . ($asked ? "\nAlready asked (do not repeat): " . implode(' | ', array_slice($asked, 0, 20)) : ''),
                    $text, ['type' => 'object', 'additionalProperties' => false, 'required' => ['queries'], 'properties' => ['queries' => ['type' => 'array',
                        'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['question', 'why'], 'properties' => ['question' => ['type' => 'string'], 'why' => ['type' => 'string']]]]]],
                    $file, 3000);
                $out = [];
                foreach ((array) ($data['queries'] ?? []) as $q) {
                    $question = Fill::str($q['question'] ?? null, 1000);
                    if ($question !== null && !in_array(mb_strtolower($question), $asked, true)) {
                        $out[] = ['question' => $question, 'why' => (string) Fill::str($q['why'] ?? '', 191)];
                    }
                }

                return ['queries' => array_slice($out, 0, 8), 'mode' => 'ai', 'note' => null];
            } catch (RuntimeException $e) {
                if ($file) {
                    throw $e;
                }
                $why = Ai::FAILED;
            }
        }
        if ($file && $why !== null) {
            throw new RuntimeException(__('Reading a photo or PDF needs AI.') . ' ' . __($why) . ' ' . __('Paste the text instead.'));
        }

        $skip = [];
        if ((float) $t->estimated_value > 0) {
            $skip[] = 'estimate';
        }
        if (!empty($t->emd_exempt) || (isset($t->emd_amount) && (float) $t->emd_amount <= 0 && $t->emd_amount !== null)) {
            $skip[] = 'emd';
        }
        $out = [];
        foreach (self::STANDARD as $k => $q) {
            if (!in_array($k, $skip, true) && !in_array(mb_strtolower($q), $asked, true)) {
                $out[] = ['question' => $q, 'why' => ''];
            }
        }

        return ['queries' => $out, 'mode' => 'basic', 'note' => $why];
    }
}
