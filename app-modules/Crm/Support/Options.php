<?php

namespace AppModules\Crm\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The admin-editable CRM lists (crm_options): lead sources, currencies, payment terms, service lines ...
 * An option is never deleted (records keep pointing at it); it is switched off instead.
 */
class Options
{
    /** list => [title, what it is for]; the order of CRM Settings -> Lists. */
    public const LISTS = [
        'lead_source' => ['Lead sources', 'Where a lead came from.'],
        'industry' => ['Industries', 'Industry / sector of a lead or account.'],
        'client_type' => ['Client types', 'Government, PSU, Private ... on leads.'],
        'organisation_type' => ['Organisation types', 'What kind of organisation an account is.'],
        'currency' => ['Currencies', 'Currencies a deal, quote or PO can be in.'],
        'payment_terms' => ['Payment terms', 'Defaults on accounts, copied to quotes, POs and invoices.'],
        'gst_registration' => ['GST registration types', 'Registered accounts need a GSTIN.'],
        'contact_role' => ['Contact roles', 'The part a person plays in a deal.'],
        'activity_type' => ['Activity types', 'Calls, meetings, emails ... logged on a record.'],
        'activity_outcome' => ['Activity outcomes', 'How an activity went.'],
        'lifecycle' => ['Customer lifecycle', 'Prospect, Active, At risk, Dormant, Reactivated.'],
        'account_tier' => ['Account tiers', 'Strategic, Key, Standard.'],
        'unit' => ['Units', 'Quote and invoice line units.'],
        'gst_rate' => ['GST rates', 'Rates a quote or invoice line can carry.'],
        'file_category' => ['File categories', 'How documents on a record are grouped.'],
    ];

    protected static array $cache = [];

    /** Lists added by other CRM modules (Leads, Tenders ...), shown in CRM Settings -> Lists after these. */
    protected static array $more = [];

    public static function register(string $list, string $title, string $about): void
    {
        self::$more[$list] = [$title, $about];
    }

    /** list => [title, about]: the foundation's and every module's. */
    public static function lists(): array
    {
        return self::LISTS + self::$more;
    }

    /** All options of a list (active first by order), as objects with ->meta decoded. */
    public static function of(string $list, bool $activeOnly = true): \Illuminate\Support\Collection
    {
        $key = company()->id . ':' . $list;
        $rows = self::$cache[$key] ??= DB::table('crm_options')->where('company_id', company()->id)->where('list', $list)
            ->orderBy('sort_order')->orderBy('label')->get()
            ->map(function ($o) {
                $o->meta = json_decode((string) $o->meta, true) ?: [];

                return $o;
            });

        return $activeOnly ? $rows->where('is_active', 1)->values() : $rows;
    }

    /** value => label, for a select. */
    public static function pairs(string $list, bool $activeOnly = true): array
    {
        return self::of($list, $activeOnly)->pluck('label', 'value')->all();
    }

    public static function label(string $list, ?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return self::of($list, false)->firstWhere('value', $value)->label ?? $value;
    }

    /** label() in the user's language, for showing on a page only: exports, quotes, audits and AI prompts use label(). */
    public static function show(string $list, ?string $value): ?string
    {
        return __t(self::label($list, $value));
    }

    /** pairs() in the user's language, for a select whose value is the key (never where the label itself is saved). */
    public static function choices(string $list, bool $activeOnly = true): array
    {
        return array_map(fn ($label) => __t($label), self::pairs($list, $activeOnly));
    }

    public static function find(string $list, ?string $value): ?object
    {
        return $value === null ? null : self::of($list, false)->firstWhere('value', $value);
    }

    public static function valid(string $list, ?string $value): bool
    {
        return $value !== null && self::of($list)->contains('value', $value);
    }

    /** A new option: its value is made from the label (unique in the list). */
    public static function add(string $list, string $label, array $meta = []): string
    {
        $base = Str::slug($label, '_') ?: 'option';
        $value = Str::limit($base, 55, '');
        $n = 2;

        while (DB::table('crm_options')->where(['company_id' => company()->id, 'list' => $list, 'value' => $value])->exists()) {
            $value = Str::limit($base, 52, '') . '_' . $n++;
        }

        DB::table('crm_options')->insert([
            'company_id' => company()->id, 'list' => $list, 'value' => $value, 'label' => $label,
            'meta' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
            'sort_order' => (int) DB::table('crm_options')->where(['company_id' => company()->id, 'list' => $list])->max('sort_order') + 1,
            'is_active' => 1, 'is_system' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        self::forget();

        return $value;
    }

    public static function forget(): void
    {
        self::$cache = [];
    }
}
