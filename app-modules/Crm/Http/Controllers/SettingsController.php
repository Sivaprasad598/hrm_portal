<?php

namespace AppModules\Crm\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Services\CrmAccess;
use AppModules\Crm\Services\Numbering;
use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Limits;
use AppModules\Crm\Support\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Sales -> CRM Settings: general values, the lists, service lines, numbering and approvers. */
class SettingsController extends CrmBaseController
{
    public const TABS = ['general' => 'General', 'lists' => 'Lists', 'lines' => 'Service lines', 'numbering' => 'Numbering', 'approvals' => 'Approvals', 'connections' => 'Connections'];

    /** Lists whose stored value is typed in (a code), not made from the label. */
    public const CODED = [
        'currency' => ['/^[A-Z]{3}$/', 'Code: 3 capital letters (ISO), e.g. SGD'],
        'gst_rate' => ['/^\d{1,2}(\.\d{1,2})?$/', 'Rate: a number, e.g. 18'],
        'payment_terms' => ['/^\d{1,3}$/', 'Days: a number, e.g. 90'],
    ];

    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'CRM Settings';

        $this->middleware(function ($request, $next) {
            abort_403(!CrmAccess::canManageSettings());

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->tab = array_key_exists($request->tab, self::TABS) ? $request->tab : 'general';
        $this->tabs = self::TABS;
        $this->settings = CrmSettings::all();
        $this->currencies = Options::pairs('currency');

        if ($this->tab === 'lists') {
            $this->lists = Options::lists();
            $this->list = array_key_exists($request->list, Options::lists()) ? $request->list : array_key_first(Options::lists());
            $this->options = Options::of($this->list, false);
            $this->coded = self::CODED[$this->list] ?? null;
            $this->used = $this->usage($this->list);
        }

        if ($this->tab === 'lines') {
            $this->lines = Options::of('service_line', false);
            $this->projectTypes = DB::table('project_types')->where('company_id', company()->id)->orderBy('name')->pluck('name', 'id')->all()
                ?: DB::table('project_types')->orderBy('name')->pluck('name', 'id')->all();
            $this->staffList = $this->staff();
        }

        if ($this->tab === 'numbering') {
            $this->series = collect(Numbering::SERIES)->map(function ($label, $key) {
                $lines = $key === 'project' ? Options::of('service_line')->map(fn ($l) => strtoupper($l->meta['prefix'] ?? ''))->filter()->values()->all() : [null];

                return [
                    'label' => $label, 'format' => CrmSettings::get('number.' . $key), 'reset' => CrmSettings::get('number.' . $key . '.reset', '1') !== '0',
                    'next' => collect($lines)->mapWithKeys(fn ($line) => [(string) $line => Numbering::peek($key, null, $line)])->all(),
                ];
            })->all();
            $this->fy = Numbering::financialYear(now());
        }

        if ($this->tab === 'approvals') {
            $this->roles = DB::table('roles')->where('company_id', company()->id)->whereNotIn('name', ['client', 'employee'])->orderBy('display_name')->pluck('display_name', 'name')->all();
        }

        return view('crm::settings.index', $this->data);
    }

    public function saveGeneral(Request $request)
    {
        $errors = [];
        $in = [
            'default_currency' => (string) $request->default_currency,
            'fit_threshold' => (int) $request->fit_threshold,
            'lead_accept_sla_days' => (int) $request->lead_accept_sla_days,
            'followup_stale_days' => (int) $request->followup_stale_days,
            'deal_stale_days' => (int) $request->deal_stale_days,
            'file_max_mb' => (int) $request->file_max_mb,
            'reminders.email' => $request->input('reminders_email') ? '1' : '0',
            'cal.push' => $request->input('cal_push') ? '1' : '0',
            'cal.pull' => $request->input('cal_pull') ? '1' : '0',
            'cal.provider' => $request->input('cal_provider') === 'google' ? 'google' : 'microsoft',
        ];

        if (!Options::valid('currency', $in['default_currency'])) {
            $errors['default_currency'] = 'Choose a currency.';
        }

        foreach (['fit_threshold' => [0, 100], 'lead_accept_sla_days' => [1, 30], 'followup_stale_days' => [1, 60], 'deal_stale_days' => [1, 180], 'file_max_mb' => [1, 50]] as $key => [$min, $max]) {
            if ($in[$key] < $min || $in[$key] > $max) {
                $errors[$key] = "Between $min and $max.";
            }
        }

        [$limits, $problems] = Limits::read($request);
        $errors += $problems;

        // Google service account key (pasted JSON): kept encrypted, replaced only when a new one is pasted
        $gkey = trim((string) $request->input('cal_google_key'));
        if ($gkey !== '') {
            $k = json_decode($gkey, true);
            if (empty($k['client_email']) || empty($k['private_key']) || !openssl_pkey_get_private($k['private_key'])) {
                $errors['cal_google_key'] = 'Paste the whole service account key file (JSON with client_email and private_key).';
            } else {
                $limits['cal.google_key'] = \Illuminate\Support\Facades\Crypt::encryptString($gkey);
            }
        }

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        // the key the alerts, the pipeline and the dashboards read
        $in['opportunity.stale_days'] = $in['deal_stale_days'];
        CrmSettings::put($in + $limits);

        return Reply::success('Settings saved.');
    }

    /** One list: labels, order, on / off of the options on file, and new ones. Options are never deleted. */
    public function saveList(Request $request, string $list)
    {
        abort_if(!array_key_exists($list, Options::lists()), 404);
        $rows = Options::of($list, false)->keyBy('id');
        $errors = [];
        $updates = [];

        foreach ((array) $request->input('options', []) as $id => $row) {
            if (!$rows->has((int) $id)) {
                continue;
            }

            $label = trim((string) ($row['label'] ?? ''));

            if ($label === '') {
                $errors["options.$id.label"] = 'The name cannot be empty.';
                continue;
            }

            $updates[(int) $id] = ['label' => mb_substr($label, 0, 191), 'sort_order' => (int) ($row['sort'] ?? 0), 'is_active' => !empty($row['active']) ? 1 : 0];
        }

        $newLabel = trim((string) $request->new_label);

        // a list with nothing switched on breaks every form that uses it
        if ($updates && !collect($updates)->contains(fn ($u) => $u['is_active']) && $newLabel === '') {
            $errors['options'] = 'Keep at least one option switched on.';
        }

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        foreach ($updates as $id => $values) {
            DB::table('crm_options')->where('id', $id)->where('company_id', company()->id)->update($values + ['updated_at' => now()]);
        }


        if ($newLabel !== '') {
            if ($rows->contains(fn ($o) => mb_strtolower($o->label) === mb_strtolower($newLabel))) {
                $errors['new_label'] = '"' . $newLabel . '" is already in the list.';
            } elseif (isset(self::CODED[$list])) {
                $code = strtoupper(trim((string) $request->new_value));

                if (!preg_match(self::CODED[$list][0], $code)) {
                    $errors['new_value'] = self::CODED[$list][1];
                } elseif ($rows->contains('value', $code)) {
                    $errors['new_value'] = $code . ' is already in the list.';
                } else {
                    DB::table('crm_options')->insert(['company_id' => company()->id, 'list' => $list, 'value' => $code, 'label' => $newLabel,
                        'meta' => $list === 'payment_terms' ? json_encode(['days' => (int) $code]) : null,
                        'sort_order' => (int) $rows->max('sort_order') + 1, 'is_active' => 1, 'is_system' => 0, 'created_at' => now(), 'updated_at' => now()]);
                }
            } else {
                Options::add($list, mb_substr($newLabel, 0, 191));
            }
        }

        Options::forget();

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        return Reply::success(Options::lists()[$list][0] . ' saved.');
    }

    /** Service lines: name, project-number prefix, the Divisions (project types) a won PO becomes, default owner, reviewer. */
    public function saveLines(Request $request)
    {
        $rows = Options::of('service_line', false)->keyBy('id');
        $errors = [];
        $prefixes = [];
        $updates = [];

        foreach ((array) $request->input('lines', []) as $id => $row) {
            if (!$rows->has((int) $id)) {
                continue;
            }

            [$values, $problems] = $this->lineValues($row, "lines.$id", $prefixes);
            $errors += $problems;
            $updates[(int) $id] = $values;
        }

        $new = (array) $request->input('new', []);

        if (trim((string) ($new['label'] ?? '')) !== '') {
            [$newValues, $problems] = $this->lineValues($new + ['active' => 1], 'new', $prefixes);
            $errors += $problems;
        }

        if (!collect($updates)->contains(fn ($v) => $v['is_active']) && empty($newValues)) {
            $errors['lines'] = 'Keep at least one service line switched on.';
        }

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        foreach ($updates as $id => $values) {
            DB::table('crm_options')->where('id', $id)->where('company_id', company()->id)->update($values + ['updated_at' => now()]);
        }

        if (!empty($newValues)) {
            Options::add('service_line', $newValues['label'], json_decode($newValues['meta'], true));
        }

        Options::forget();
        CrmAccess::forgetLines();

        return Reply::success('Service lines saved.');
    }

    public function saveNumbering(Request $request)
    {
        $errors = [];
        $put = [];
        $starts = [];

        foreach (array_keys(Numbering::SERIES) as $key) {
            $format = trim((string) $request->input("format.$key"));

            if (!preg_match('/\{#+\}/', $format)) {
                $errors["format.$key"] = 'The format needs the number: {###} or {####}.';
            } elseif ($key === 'project' && !str_contains($format, '{LINE}')) {
                $errors["format.$key"] = 'Project numbers need {LINE} (the service line prefix, e.g. TK).';
            } elseif (mb_strlen($format) > 40) {
                $errors["format.$key"] = 'Keep the format under 40 characters.';
            }

            $put['number.' . $key] = $format;
            $put['number.' . $key . '.reset'] = $request->boolean("reset.$key") ? '1' : '0';

            foreach ((array) $request->input("next.$key", []) as $line => $next) {
                if ($next !== null && $next !== '') {
                    $starts[] = [$key, (int) $next, $line === '' ? null : $line, "next.$key.$line"];
                }
            }
        }

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        CrmSettings::put($put);

        foreach ($starts as [$key, $next, $line, $field]) {
            try {
                $current = Numbering::peek($key, null, $line);

                if ((int) preg_replace('/.*?(\d+)$/', '$1', $current) !== $next) {
                    Numbering::startAt($key, $next, null, $line);
                }
            } catch (\InvalidArgumentException $e) {
                $errors[$field] = $e->getMessage();
            }
        }

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        return Reply::success('Numbering saved.');
    }

    public function saveApprovals(Request $request)
    {
        $roles = DB::table('roles')->where('company_id', company()->id)->pluck('name')->all();
        $errors = [];
        $pick = fn ($v) => array_values(array_intersect((array) $v, $roles));

        $values = [
            'approval.tender_go.roles' => $pick($request->tender_go),
            'approval.quote.level1' => in_array($request->quote_level1, $roles, true) ? $request->quote_level1 : '',
            'approval.quote.level2' => in_array($request->quote_level2, $roles, true) ? $request->quote_level2 : '',
            'po.verify.roles' => $pick($request->po_verify),
            'quote.margin_to_preparer' => $request->quote_margin_to_preparer === '1' ? '1' : '0',
        ];

        foreach (['discount_pct' => [0, 100], 'margin_pct' => [-100, 100], 'value' => [0, null], 'level2_value' => [0, null]] as $key => [$min, $max]) {
            $raw = trim((string) $request->input("quote_$key"));

            if ($raw !== '' && (!is_numeric($raw) || $raw < $min || ($max !== null && $raw > $max))) {
                $errors["quote_$key"] = $max === null ? 'A number, 0 or more.' : "A number between $min and $max.";
            }

            $values["approval.quote.$key"] = $raw;
        }

        if (!$values['approval.tender_go.roles']) {
            $errors['tender_go'] = 'Choose who approves Go / No-Go.';
        }

        if (!$values['approval.quote.level1']) {
            $errors['quote_level1'] = 'Choose who approves quotes first.';
        }

        if (!$values['po.verify.roles']) {
            $errors['po_verify'] = 'Choose who verifies POs.';
        }

        if ($values['approval.quote.level2_value'] !== '' && $values['approval.quote.value'] !== '' && (float) $values['approval.quote.level2_value'] < (float) $values['approval.quote.value']) {
            $errors['quote_level2_value'] = 'The second-level limit should be above the first.';
        }

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        CrmSettings::put($values);

        return Reply::success('Approvers saved.');
    }

    /** @return array{0: array, 1: array} */
    protected function lineValues(array $row, string $field, array &$prefixes): array
    {
        $errors = [];
        $label = trim((string) ($row['label'] ?? ''));
        $prefix = strtoupper(trim((string) ($row['prefix'] ?? '')));

        if ($label === '') {
            $errors["$field.label"] = 'Give the line a name.';
        }

        if (!preg_match('/^[A-Z]{2,3}$/', $prefix)) {
            $errors["$field.prefix"] = '2-3 capital letters (TK, GS, RV).';
        } elseif (isset($prefixes[$prefix])) {
            $errors["$field.prefix"] = $prefix . ' is used by another line.';
        }

        $prefixes[$prefix] = true;
        $types = array_values(array_map('intval', array_filter((array) ($row['project_types'] ?? []))));
        $owner = (int) ($row['owner_id'] ?? 0) ?: null;
        $reviewer = (int) ($row['reviewer_id'] ?? 0) ?: null;
        $staffIds = $this->staff()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $managers = array_values(array_intersect(array_map('intval', (array) ($row['managers'] ?? [])), $staffIds));
        $rr = array_values(array_intersect(array_map('intval', (array) ($row['round_robin'] ?? [])), $staffIds));
        $rrAbroad = array_values(array_intersect(array_map('intval', (array) ($row['round_robin_abroad'] ?? [])), $staffIds));
        $sac = trim((string) ($row['sac'] ?? ''));

        if ($sac !== '' && !preg_match('/^\d{4,8}$/', $sac)) {
            $errors["$field.sac"] = 'The SAC code is 4 to 8 digits.';
        }

        return [[
            'label' => mb_substr($label, 0, 191),
            'meta' => json_encode(['prefix' => $prefix, 'project_types' => $types, 'owner_id' => $owner, 'reviewer_id' => $reviewer, 'sac' => $sac ?: null, 'managers' => $managers, 'round_robin' => $rr, 'round_robin_abroad' => $rrAbroad]),
            'is_active' => !empty($row['active']) ? 1 : 0,
            'sort_order' => (int) ($row['sort'] ?? 0),
        ], $errors];
    }

    /** How many accounts use each option of a list (for the lists that accounts use). */
    protected function usage(string $list): array
    {
        $column = ['organisation_type' => 'organisation_type', 'industry' => 'industry', 'currency' => 'default_currency',
            'payment_terms' => 'default_payment_terms', 'gst_registration' => 'gst_registration_type', 'lifecycle' => 'lifecycle_status', 'account_tier' => 'account_tier'][$list] ?? null;

        if (!$column) {
            return [];
        }

        return DB::table('client_details')->where('company_id', company()->id)->whereNotNull($column)
            ->groupBy($column)->selectRaw("$column as v, count(*) as n")->pluck('n', 'v')->all();
    }
}
