<?php

namespace AppModules\EmailLog\Notifications;

use App\Notifications\BaseNotification;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * An email written on Admin -> Email Log ("Send email"): the portal's email look (logo, "Hello <name>!", regards),
 * the text as typed (no HTML), the files attached; answers go to the person who wrote it.
 */
class ComposedEmail extends BaseNotification
{
    /** @param array<int, array{path: string, name: string}> $files */
    public function __construct(
        private string $subjectLine,
        private string $text,
        private ?string $name,
        private ?string $replyEmail,
        private ?string $replyName,
        private array $files = [],
    ) {
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $build = parent::build($notifiable)
            ->subject($this->subjectLine)
            ->markdown('mail.email', ['content' => nl2br(e($this->text)), 'notifiableName' => $this->name]);

        if ($this->replyEmail) {
            $build->replyTo($this->replyEmail, $this->replyName);
        }

        foreach ($this->files as $file) {
            $build->attach($file['path'], ['as' => $file['name']]);
        }

        parent::resetLocale();

        return $build;
    }
}
