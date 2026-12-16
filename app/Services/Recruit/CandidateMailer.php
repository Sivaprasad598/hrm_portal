<?php

namespace App\Services\Recruit;

use App\Models\RecruitSetting;
use AppModules\RecruitPlus\Services\FormLinks;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifier;

/**
 * Emails to candidates (interviews, offers): from the HR mailbox on Microsoft 365 when that is on in Recruitment
 * Settings, so that their answers come to HR; else by the portal's own mail, as before.
 */
class CandidateMailer
{
    /** @throws \Throwable */
    public static function send(?int $companyId, string $email, ?string $name, Notification $mail): void
    {
        $to = Notifier::route('mail', [$email => $name]);
        $setting = RecruitSetting::forCompany($companyId);

        if (!$setting->ms_send_enabled) {
            $to->notify($mail);

            return;
        }

        $box = FormLinks::microsoft($setting);
        $message = $mail->toMail($to);
        $html = (string) $message->render();
        $logo = public_path('img/arowana_full_logo_white_bg.png');

        // The portal's own logo goes inside the email (BaseNotification::setLogo)
        $inside = str_contains($html, 'cid:app-logo') && is_readable($logo)
            ? [['id' => 'app-logo', 'name' => 'logo.png', 'type' => 'image/png', 'content' => (string) file_get_contents($logo)]] : [];

        $box->send($email, $name, (string) $message->subject, $html, $inside);
    }
}
