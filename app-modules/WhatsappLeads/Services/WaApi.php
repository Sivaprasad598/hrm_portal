<?php

namespace AppModules\WhatsappLeads\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The few WhatsApp Cloud API (Meta Graph API) calls this needs:
 *   media(id)        -> the card's bytes (two steps: the media's short-lived URL, then the file, both with the token)
 *   sendText(to, s)  -> a reply to the employee (only inside the 24-hour window that their own message opens)
 *   check()          -> reads the number's details, to prove the token and number id work
 * Tests use Http::fake(); nothing here is called without a saved token.
 */
class WaApi
{
    private const BASE = 'https://graph.facebook.com/';

    public function __construct(private WaConfig $config)
    {
    }

    /** The company's way in: Meta's Cloud API (this class) or Twilio (same methods). */
    public static function for(WaConfig $config): self|TwilioApi
    {
        return $config->isTwilio() ? new TwilioApi($config) : new self($config);
    }

    private function url(string $path): string
    {
        return self::BASE . ($this->config->row->api_version ?: 'v21.0') . '/' . ltrim($path, '/');
    }

    private function token(): string
    {
        $token = $this->config->token();

        if (!$token) {
            throw new RuntimeException('No WhatsApp access token is saved.');
        }

        return $token;
    }

    /** @return array{0: string, 1: string} [bytes, mime] */
    public function media(string $mediaId): array
    {
        $meta = Http::withToken($this->token())->timeout(20)->acceptJson()->get($this->url($mediaId));

        if (!$meta->successful() || !$meta->json('url')) {
            throw new RuntimeException('WhatsApp did not give the file (' . $meta->status() . ': ' . mb_substr((string) $meta->json('error.message', $meta->body()), 0, 200) . ').');
        }

        if ((int) $meta->json('file_size', 0) > 15 * 1024 * 1024) {
            throw new RuntimeException('The file is larger than 15 MB.');
        }

        $file = Http::withToken($this->token())->timeout(60)->get((string) $meta->json('url'));

        if (!$file->successful()) {
            throw new RuntimeException('The file could not be downloaded from WhatsApp (' . $file->status() . ').');
        }

        return [$file->body(), (string) ($meta->json('mime_type') ?: $file->header('Content-Type') ?: 'application/octet-stream')];
    }

    public function sendText(string $to, string $text): void
    {
        $r = Http::withToken($this->token())->timeout(20)->acceptJson()->post($this->url($this->config->row->phone_number_id . '/messages'), [
            'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => preg_replace('/\D/', '', $to),
            'type' => 'text', 'text' => ['preview_url' => false, 'body' => mb_substr($text, 0, 4000)],
        ]);

        if (!$r->successful()) {
            throw new RuntimeException('WhatsApp did not send the reply (' . $r->status() . ': ' . mb_substr((string) $r->json('error.message', $r->body()), 0, 200) . ').');
        }
    }

    /** @return string the number as WhatsApp shows it */
    public function check(): string
    {
        $r = Http::withToken($this->token())->timeout(20)->acceptJson()->get($this->url($this->config->row->phone_number_id), ['fields' => 'display_phone_number,verified_name']);

        if (!$r->successful()) {
            throw new RuntimeException('WhatsApp said: ' . mb_substr((string) $r->json('error.message', $r->body()), 0, 300));
        }

        return trim($r->json('display_phone_number', '') . ' ' . ($r->json('verified_name') ? '(' . $r->json('verified_name') . ')' : ''));
    }
}
