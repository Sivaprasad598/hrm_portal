<?php

namespace App\Http\Controllers\Api\Mobile;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Push tokens of the app (2026-12-31): the app saves its push token after sign-in and removes it on
 * sign-out, so push notifications can reach the phone later (nothing is sent yet). A token belongs
 * to one person; the same phone signing in as somebody else moves it to them.
 */
class DeviceController extends MobileController
{
    public function index()
    {
        return $this->ok(DB::table('mobile_device_tokens')->where('user_id', $this->me()->id)->orderByDesc('last_seen_at')->get()
            ->map(fn ($d) => $this->out($d, (int) ($this->me()->currentAccessToken()?->id ?? 0)))->values());
    }

    public function store(Request $request)
    {
        $request->validate([
            'token' => 'required|string|min:20|max:4096',
            'platform' => 'required|in:android,ios,web',
            'device_name' => 'nullable|string|max:120',
            'app_version' => 'nullable|string|max:30',
        ]);

        $me = $this->me();
        $hash = hash('sha256', $request->token);
        $existing = DB::table('mobile_device_tokens')->where('token_hash', $hash)->first();
        $values = [
            'company_id' => $me->company_id,
            'user_id' => $me->id,
            'token' => $request->token,
            'platform' => $request->platform,
            'device_name' => $request->device_name,
            'app_version' => $request->app_version,
            'personal_access_token_id' => $me->currentAccessToken()?->id,
            'last_seen_at' => now(),
            'updated_at' => now(),
        ];

        if ($existing) {
            // a call without the name or version keeps the ones saved before
            $values['device_name'] ??= $existing->user_id == $me->id ? $existing->device_name : null;
            $values['app_version'] ??= $existing->app_version;
            DB::table('mobile_device_tokens')->where('id', $existing->id)->update($values);
            $id = (int) $existing->id;
        } else {
            $id = (int) DB::table('mobile_device_tokens')->insertGetId($values + ['token_hash' => $hash, 'created_at' => now()]);
        }

        return $this->ok($this->out(DB::table('mobile_device_tokens')->find($id), (int) ($me->currentAccessToken()?->id ?? 0)),
            $existing ? 'Device updated.' : 'Device saved.', $existing ? 200 : 201);
    }

    public function destroy(int $id)
    {
        $deleted = DB::table('mobile_device_tokens')->where('id', $id)->where('user_id', $this->me()->id)->delete();

        return $deleted ? $this->ok(null, 'Device removed.') : $this->fail('Not found.', 404);
    }

    private function out(object $d, int $currentTokenId): array
    {
        return [
            'id' => (int) $d->id,
            'platform' => $d->platform,
            'device_name' => $d->device_name,
            'app_version' => $d->app_version,
            'this_device' => $currentTokenId > 0 && (int) $d->personal_access_token_id === $currentTokenId,
            'last_seen_at' => $this->time($d->last_seen_at),
            'added_at' => $this->time($d->created_at),
        ];
    }
}
