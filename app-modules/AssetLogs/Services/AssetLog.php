<?php

namespace AppModules\AssetLogs\Services;

use App\Models\Asset;
use App\Models\AssetHistory;
use App\Models\AssetType;
use Illuminate\Support\Facades\DB;

/**
 * Writes asset_logs. Every row holds the asset's name, code, serial number and type as they were, and the names of the
 * people, so it still reads right after the asset, its type or the person is gone. Rows are only added, never changed.
 */
class AssetLog
{
    /** action => [label, colour]; the groups are the chips of the page */
    public const ACTIONS = [
        'created' => ['Added', '#039855'], 'updated' => ['Edited', '#175cd3'], 'deleted' => ['Deleted', '#d92d20'],
        'assigned' => ['Assigned', '#6172f3'], 'returned' => ['Returned', '#0ba5ec'], 'available' => ['Available', '#12b76a'],
        'repair' => ['Sent for repair', '#f79009'], 'repaired' => ['Repaired', '#12b76a'], 'serviced' => ['Serviced', '#0e9384'],
        'lost' => ['Lost', '#b42318'], 'disposed' => ['Disposed', '#667085'], 'renewal' => ['Renewal added', '#7a5af8'], 'renewed' => ['Renewed', '#7a5af8'],
    ];

    public const GROUPS = [
        'added' => ['Added', ['created']], 'edited' => ['Edited', ['updated']], 'deleted' => ['Deleted', ['deleted']],
        'handover' => ['Assigned and returned', ['assigned', 'returned']],
        'other' => ['Repair, service and status', ['available', 'repair', 'repaired', 'serviced', 'lost', 'disposed', 'renewal', 'renewed']],
    ];

    /** The fields of the asset form, with their names. */
    public const FIELDS = [
        'name' => 'Name', 'asset_type_id' => 'Type', 'asset_code' => 'Asset code', 'serial_number' => 'Serial number', 'brand' => 'Brand', 'model' => 'Model',
        'purchase_date' => 'Purchase date', 'purchase_cost' => 'Purchase cost', 'vendor' => 'Vendor', 'warranty_until' => 'Warranty until',
        'service_interval_months' => 'Service every (months)', 'next_service_on' => 'Next service', 'branch_id' => 'Branch', 'condition' => 'Condition', 'notes' => 'Notes', 'image' => 'Photo',
    ];

    /** @var array<int, array> asset id => what its last save changed */
    private static array $changes = [];

    public static function remember(Asset $asset): void
    {
        $was = [];

        foreach (array_intersect_key($asset->getChanges(), self::FIELDS) as $field => $new) {
            $old = $asset->getRawOriginal($field);
            $was[] = ['field' => self::FIELDS[$field], 'from' => self::shown($field, $old), 'to' => self::shown($field, $new)];
        }

        self::$changes[$asset->id] = $was;
    }

    public static function fromHistory(AssetHistory $h): void
    {
        $asset = Asset::withoutGlobalScopes()->find($h->asset_id);

        if (!$asset) {
            return;
        }

        $edit = $h->action === 'updated' && $h->notes === 'Details edited';
        $changes = $edit ? (self::$changes[$asset->id] ?? []) : [];
        unset(self::$changes[$asset->id]);

        if ($edit && !$changes) {
            return;   // saved with nothing changed
        }

        self::write(self::assetPart($asset) + [
            'action' => $h->action, 'notes' => $edit ? null : $h->notes, 'changes' => $changes ? json_encode($changes, JSON_UNESCAPED_UNICODE) : null,
            'employee_id' => $h->user_id, 'employee_name' => self::person($h->user_id), 'history_id' => $h->id,
        ], $h->done_by);
    }

    public static function deleted(Asset $asset): void
    {
        $kept = array_filter(array_map(fn ($f) => self::shown($f, $asset->getRawOriginal($f)), array_combine(array_keys(self::FIELDS), array_keys(self::FIELDS))), fn ($v) => $v !== null);
        unset($kept['name'], $kept['asset_code'], $kept['serial_number'], $kept['asset_type_id'], $kept['image']);
        $details = array_map(fn ($f, $v) => ['field' => self::FIELDS[$f], 'from' => $v, 'to' => null], array_keys($kept), $kept);

        self::write(self::assetPart($asset) + ['action' => 'deleted', 'changes' => $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null], user()?->id);
    }

    public static function type(AssetType $type, string $event): void
    {
        $renamed = $event === 'updated' && array_key_exists('name', $type->getChanges());

        if ($event === 'updated' && !$renamed) {
            return;
        }

        self::write(['company_id' => $type->company_id, 'subject' => 'type', 'asset_name' => $type->name, 'action' => $event,
            'changes' => $renamed ? json_encode([['field' => 'Name', 'from' => $type->getRawOriginal('name'), 'to' => $type->name]], JSON_UNESCAPED_UNICODE) : null], user()?->id);
    }

    // ------------------------------------------------------------------

    private static function assetPart(Asset $asset): array
    {
        return ['company_id' => $asset->company_id, 'subject' => 'asset', 'asset_id' => $asset->id, 'asset_name' => $asset->name, 'asset_code' => $asset->asset_code,
            'serial_number' => $asset->serial_number, 'type_name' => self::shown('asset_type_id', $asset->asset_type_id)];
    }

    private static function write(array $row, ?int $by): void
    {
        DB::table('asset_logs')->insert($row + ['done_by' => $by, 'done_by_name' => self::person($by), 'created_at' => now()]);
    }

    private static function person(?int $id): ?string
    {
        return $id ? DB::table('users')->where('id', $id)->value('name') : null;
    }

    /** A stored value as people read it. */
    private static function shown(string $field, $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($field) {
            'asset_type_id' => DB::table('asset_types')->where('id', $value)->value('name'),
            'branch_id' => DB::table('branches')->where('id', $value)->value('branch_name'),
            'purchase_date', 'warranty_until', 'next_service_on' => \Carbon\Carbon::parse($value)->format('d-m-Y'),
            'condition' => Asset::CONDITIONS[$value] ?? $value,
            'image' => 'photo',
            default => mb_substr((string) $value, 0, 300),
        };
    }
}
