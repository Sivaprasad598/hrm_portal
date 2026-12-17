<?php

namespace AppModules\Crm\Notifications;

use App\Notifications\BaseNotification;

/**
 * The same CRM reminder by e-mail, beside the bell (CRM Settings -> General, off until switched on). Only the kinds in
 * KINDS go by e-mail: they come once a day or less, from the reminder commands, never from a page. English.
 */
class CrmMailNotice extends BaseNotification
{
    public const KINDS = ['crm_daily_digest', 'lead_followups', 'lead_stale_manager', 'lead_decision_passed', 'tender_deadline', 'tender_doc_expiry', 'quote_validity',
        'empanelment_renewal', 'empanelment_certificate', 'po_expiry', 'delivery_due', 'delivery_late', 'invoice_overdue'];

    public function __construct(private string $title, private string $text, private string $url)
    {
    }

    /** Is this kind e-mailed to this person? */
    public static function wanted(string $kind, object $user): bool
    {
        return in_array($kind, self::KINDS, true) && !empty($user->email) && (int) ($user->email_notifications ?? 1) === 1
            && \AppModules\Crm\Support\CrmSettings::get('reminders.email', '0', (int) $user->company_id) === '1';
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        return parent::build($notifiable)->subject($this->title)->greeting('Hello ' . $notifiable->name . ',')->line($this->title)->line($this->text)->action('Open', $this->url);
    }
}
