<?php

namespace AppModules\Crm\Support;

use Illuminate\Support\Facades\DB;

/** The company's CRM settings (crm_settings, key / value), read once per request. */
class CrmSettings
{
    protected static array $cache = [];

    public static function all(?int $companyId = null): array
    {
        $companyId ??= (int) company()->id;

        return self::$cache[$companyId] ??= DB::table('crm_settings')->where('company_id', $companyId)->pluck('value', 'key')->all();
    }

    public static function get(string $key, $default = null, ?int $companyId = null)
    {
        $value = self::all($companyId)[$key] ?? null;

        return $value === null || $value === '' ? $default : $value;
    }

    public static function int(string $key, int $default = 0): int
    {
        return (int) self::get($key, $default);
    }

    /** @param array<string, mixed> $values */
    public static function put(array $values, ?int $companyId = null): void
    {
        $companyId ??= (int) company()->id;

        foreach ($values as $key => $value) {
            DB::table('crm_settings')->updateOrInsert(
                ['company_id' => $companyId, 'key' => $key],
                ['value' => is_array($value) ? implode(',', $value) : ($value === null ? null : (string) $value), 'updated_by' => user()?->id, 'updated_at' => now()]
            );
        }

        unset(self::$cache[$companyId]);
    }

    /** "ceo, cfo" -> ['ceo', 'cfo'] */
    public static function list(string $key): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) self::get($key, '')))));
    }

    public static function forget(): void
    {
        self::$cache = [];
    }
}
