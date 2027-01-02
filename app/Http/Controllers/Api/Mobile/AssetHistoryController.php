<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Models\AssetAssignment;
use Carbon\Carbon;

/**
 * The assets the signed-in employee held before and has returned (2027-01-02), latest first, with
 * the condition at issue and at return and any recovery. One asset opens with GET assets/{id}.
 * The list of what they hold now stays GET assets.
 */
class AssetHistoryController extends MobileController
{
    public function returned()
    {
        $rows = AssetAssignment::withoutGlobalScopes()->with('asset.type')
            ->where('user_id', $this->me()->id)->whereNotNull('returned_on')
            ->orderByDesc('returned_on')->orderByDesc('id')->get();

        return $this->ok($rows->filter(fn ($a) => $a->asset)->map(fn ($a) => [
            'id' => (int) $a->asset->id,
            'name' => $a->asset->name,
            'asset_code' => $a->asset->asset_code,
            'type' => $a->asset->type?->name,
            'brand' => $a->asset->brand,
            'model' => $a->asset->model,
            'serial_number' => $a->asset->serial_number,
            'image_url' => $a->asset->image_url,
            'assigned_on' => $this->day($a->assigned_on),
            'returned_on' => $this->day($a->returned_on),
            'condition_at_issue' => $a->condition_out,
            'condition_at_return' => $a->condition_in,
            'return_notes' => $a->return_notes,
            'recovery_amount' => $a->recovery_amount !== null ? (float) $a->recovery_amount : null,
        ])->values());
    }

    private function day($value): ?string
    {
        return $value ? Carbon::parse($value)->toDateString() : null;
    }
}
