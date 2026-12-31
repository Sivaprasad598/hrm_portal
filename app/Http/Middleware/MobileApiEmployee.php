<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * After the token is accepted: the person behind it must still be someone who
 * may use the app - an active employee whose login is enabled, not the Super
 * Admin system account. A token issued before they were deactivated stops
 * working, and is removed.
 */
class MobileApiEmployee
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (!$user || !self::mayUseApp($user)) {
            $user?->currentAccessToken()?->delete();

            return response()->json(['success' => false, 'message' => 'This account cannot use the app.', 'errors' => (object) []], 403);
        }

        // App logins last config('mobile.token_hours') (2026-12-31). A token from before that
        // has no end date: it gets one now, so its owner logs in again within a day.
        $token = $user->currentAccessToken();

        if ($token instanceof \Laravel\Sanctum\PersonalAccessToken && !$token->expires_at) {
            $token->forceFill(['expires_at' => now()->addHours(\App\Http\Controllers\Api\Mobile\AuthController::tokenHours())])->save();
        }

        return $next($request);
    }

    /** Whether this account may sign in to the app. */
    public static function mayUseApp($user): bool
    {
        return $user->status === 'active'
            && $user->login === 'enable'
            && !\App\Services\Access\SystemAccounts::is((int) $user->id)
            && \App\Models\EmployeeDetails::where('user_id', $user->id)->exists();
    }
}
