<?php

namespace App\Services\Mail;

use Symfony\Component\Mailer\Transport\Smtp\Auth\XOAuth2Authenticator;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;

/**
 * SMTP to Microsoft 365 with OAuth 2.0: before each connection it takes a fresh Microsoft token
 * (Microsoft365Mail::token, kept until shortly before it runs out) and signs in with XOAUTH2.
 * Port 587 upgrades to TLS by STARTTLS; port 465 is TLS from the start.
 */
class Microsoft365Transport extends EsmtpTransport
{
    /** @param array{host: string, port: int, username: string, tenant: string, client: string, secret: string, scope: string} $config */
    public function __construct(private array $config)
    {
        parent::__construct($config['host'], (int) $config['port'], (int) $config['port'] === 465);
        $this->setUsername($config['username']);
        $this->setAuthenticators([new XOAuth2Authenticator()]);
    }

    /** A refusal is passed on as the event "mail.failed" (message, plain-words reason) for the Email Log, then thrown as before. */
    public function send(\Symfony\Component\Mime\RawMessage $message, ?\Symfony\Component\Mailer\Envelope $envelope = null): ?\Symfony\Component\Mailer\SentMessage
    {
        try {
            return parent::send($message, $envelope);
        } catch (\Throwable $e) {
            rescue(fn () => event('mail.failed', [$message, Microsoft365Mail::explain($e->getMessage())]), null, false);

            throw $e;
        }
    }

    public function start(): void
    {
        $this->setPassword(Microsoft365Mail::token($this->config['tenant'], $this->config['client'], $this->config['secret'], $this->config['scope']));
        parent::start();
    }

    public function __toString(): string
    {
        return 'microsoft365://' . $this->config['host'] . ':' . $this->config['port'];
    }
}
