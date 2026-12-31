<?php

namespace AppModules\EmailLog;

use AppModules\EmailLog\Services\EmailLogger;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Admin -> Email Log (2026-12-29): a line for every email the portal sends (by itself or written on the page), with
 * Sent / Failed / Blocked, and a "Send email" side panel. The mail listeners are added in register(), before the app's
 * own "sending switched off" listener, so blocked emails are written down too. No other screen is changed.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Event::listen(MessageSending::class, fn (MessageSending $e) => EmailLogger::sending($e));
        Event::listen(MessageSent::class, fn (MessageSent $e) => EmailLogger::sent($e));
        Event::listen('mail.failed', fn ($message, string $error) => EmailLogger::failed($message, $error));
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/routes.php');
        $this->loadViewsFrom(__DIR__ . '/views', 'emaillog');
    }
}
