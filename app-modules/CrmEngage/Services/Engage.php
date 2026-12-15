<?php

namespace AppModules\CrmEngage\Services;

use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Small shared pieces of the CRM workspace:
 *  - ageing: how long since a lead was last touched (an activity, or its creation) - green / amber / red, with the
 *    day counts from CRM settings (ageing.amber_days 7, ageing.red_days 14);
 *  - contact links: tel:, WhatsApp (wa.me with a prepared message) and mailto:, from the numbers on the record.
 */
class Engage
{
    /** The last activity on each lead: lead id => datetime string. */
    public static function lastTouch(array $leadIds): array
    {
        if (!$leadIds) {
            return [];
        }

        return DB::table('crm_activities')->where('subject_type', 'lead')->whereIn('subject_id', $leadIds)->whereNull('deleted_at')
            ->groupBy('subject_id')->selectRaw('subject_id, MAX(happened_at) as at')->pluck('at', 'subject_id')->all();
    }

    /** @return array{0: string, 1: int} band (fresh / ageing / cold) and days since the last touch */
    public static function band(?string $lastTouch, ?string $createdAt): array
    {
        $since = $lastTouch ?: $createdAt;

        if (!$since) {
            return ['fresh', 0];
        }

        $days = (int) Carbon::parse($since)->startOfDay()->diffInDays(now()->startOfDay());
        $amber = max(1, (int) CrmSettings::get('ageing.amber_days', 7));
        $red = max($amber + 1, (int) CrmSettings::get('ageing.red_days', 14));

        return [$days >= $red ? 'cold' : ($days >= $amber ? 'ageing' : 'fresh'), $days];
    }

    public static function bandLabel(string $band, int $days): string
    {
        return __m(($days === 0 ? 'Touched today' : ($days === 1 ? 'Touched yesterday' : "Last touched $days days ago"))
            . ($band === 'cold' ? ' - going cold' : ($band === 'ageing' ? ' - follow up soon' : '')));
    }

    /** Digits for wa.me: an Indian 10-digit mobile gets 91 in front; anything shorter than 10 digits is no number. */
    public static function phoneDigits(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if (strlen($digits) < 10) {
            return null;
        }

        if (strlen($digits) === 10) {
            return '91' . $digits;
        }

        return ltrim($digits, '0');
    }

    public static function whatsappLink(?string $phone, string $text = ''): ?string
    {
        $digits = self::phoneDigits($phone);

        return $digits ? 'https://wa.me/' . $digits . ($text !== '' ? '?text=' . rawurlencode($text) : '') : null;
    }

    public static function telLink(?string $phone): ?string
    {
        $clean = preg_replace('/[^\d+]/', '', (string) $phone);

        return strlen(preg_replace('/\D/', '', $clean)) >= 6 ? 'tel:' . $clean : null;
    }

    public static function mailtoLink(?string $email, string $subject = '', string $body = ''): ?string
    {
        if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $q = array_filter(['subject' => $subject, 'body' => $body], fn ($v) => $v !== '');

        return 'mailto:' . $email . ($q ? '?' . implode('&', array_map(fn ($k, $v) => $k . '=' . rawurlencode($v), array_keys($q), $q)) : '');
    }

    /** The fields a template can use, for a lead or an account. */
    public static function context(string $subjectType, object $record): array
    {
        $me = user();
        $company = company();
        $base = [
            'my_name' => $me->name ?? '', 'my_phone' => $me->mobile ?? '', 'my_email' => $me->email ?? '',
            'my_company' => $company->company_name ?? '',
        ];

        if ($subjectType === 'lead') {
            $lines = array_filter(array_merge([$record->service_line], explode(',', (string) $record->service_lines)), fn ($l) => $l && $l !== 'multiple');

            return $base + [
                'first_name' => $record->first_name ?: $record->last_name, 'name' => trim($record->first_name . ' ' . $record->last_name),
                'company' => $record->company_name, 'number' => $record->number,
                'service_line' => implode(' / ', array_map(fn ($l) => Options::label('service_line', $l) ?: $l, array_unique($lines))) ?: 'our',
                'owner' => DB::table('users')->where('id', $record->owner_id)->value('name') ?: ($me->name ?? ''),
            ];
        }

        return $base + [
            'first_name' => $record->name ?? '', 'name' => $record->name ?? '', 'company' => $record->company_name ?: ($record->name ?? ''),
            'number' => $record->client_code ?? '', 'service_line' => 'our', 'owner' => $record->owner_name ?? ($me->name ?? ''),
        ];
    }

    public static function fill(?string $text, array $context): string
    {
        return preg_replace_callback('/\{([a-z_]+)\}/', fn ($m) => (string) ($context[$m[1]] ?? $m[0]), (string) $text);
    }

    public const FIELDS = ['first_name' => 'Contact first name', 'name' => 'Contact full name', 'company' => 'Company', 'number' => 'Lead no. / Client Code',
        'service_line' => 'Service line(s)', 'owner' => 'Owner', 'my_name' => 'Your name', 'my_phone' => 'Your mobile', 'my_email' => 'Your email',
        'my_company' => 'Our company'];

    /** Active templates of a channel, for a service line (or any line). */
    public static function templates(string $channel, ?string $line = null): \Illuminate\Support\Collection
    {
        return DB::table('crm_templates')->where('company_id', company()->id)->where('channel', $channel)->where('is_active', 1)
            ->where(fn ($q) => $q->whereNull('service_line')->when($line, fn ($w) => $w->orWhere('service_line', $line)))
            ->orderBy('name')->get();
    }
}
