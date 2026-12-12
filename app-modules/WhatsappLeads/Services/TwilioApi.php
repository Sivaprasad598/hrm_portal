<?php

namespace AppModules\WhatsappLeads\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The same few calls as WaApi, through Twilio's WhatsApp (the sandbox number while testing, a Twilio sender live):
 *   media(url)       -> the card's bytes (Twilio's media address, with the account SID and auth token)
 *   sendText(to, s)  -> a reply to the employee (Messages API, from whatsapp:<the Twilio number>)
 *   check()          -> reads the account, to prove the SID and token work
 * and validSignature(): every webhook call carries X-Twilio-Signature, made with the auth token.
 * API calls sign in with the API key + secret when saved (Twilio's advice), else with the account SID + auth token.
 * Replies go from the Messaging Service when one is saved, else from the WhatsApp number.
 * Tests use Http::fake(); nothing here is called without a saved token.
 */
class TwilioApi
{
    private const BASE = 'https://api.twilio.com/2010-04-01/Accounts/';

    public function __construct(private WaConfig $config)
    {
    }

    private function http()
    {
        $sid = (string) $this->config->row->twilio_account_sid;
        [$user, $pass] = $this->config->twilioUsesApiKey()
            ? [(string) $this->config->row->twilio_api_key, (string) $this->config->twilioApiSecret()]
            : [$sid, (string) $this->config->twilioToken()];

        if (!$sid || !$user || !$pass) {
            throw new RuntimeException('No Twilio account SID and auth token (or API key) is saved.');
        }

        return Http::withBasicAuth($user, $pass)->acceptJson();
    }

    private function url(string $path): string
    {
        return self::BASE . rawurlencode((string) $this->config->row->twilio_account_sid) . $path;
    }

    /** "+91 99554 43322" / "919955443322" -> "whatsapp:+919955443322" */
    public static function address(string $number): string
    {
        return 'whatsapp:+' . preg_replace('/\D/', '', $number);
    }

    /** @return array{0: string, 1: string} [bytes, mime] */
    public function media(string $url): array
    {
        // only Twilio's own media addresses get the account's credentials
        if (!preg_match('#^https://api\.twilio\.com/#', $url)) {
            throw new RuntimeException('Not a Twilio media address.');
        }

        $file = $this->http()->timeout(60)->get($url);   // Twilio answers with a redirect to the file; it is followed

        if (!$file->successful()) {
            throw new RuntimeException('The file could not be downloaded from Twilio (' . $file->status() . ').');
        }

        if (strlen($file->body()) > 15 * 1024 * 1024) {
            throw new RuntimeException('The file is larger than 15 MB.');
        }

        return [$file->body(), (string) (explode(';', (string) $file->header('Content-Type'))[0] ?: 'application/octet-stream')];
    }

    public function sendText(string $to, string $text): void
    {
        $from = $this->config->row->twilio_messaging_service
            ? ['MessagingServiceSid' => (string) $this->config->row->twilio_messaging_service]
            : ['From' => self::address((string) $this->config->row->twilio_number)];
        $r = $this->http()->timeout(20)->asForm()->post($this->url('/Messages.json'), $from + [
            'To' => self::address($to),
            'Body' => mb_substr($text, 0, 1500),
        ]);

        if (!$r->successful()) {
            throw new RuntimeException('Twilio did not send the reply (' . $r->status() . ': ' . mb_substr((string) $r->json('message', $r->body()), 0, 200) . ').');
        }
    }

    /** @return string the account as Twilio shows it */
    public function check(): string
    {
        $r = $this->http()->timeout(20)->get($this->url('.json'));

        if (!$r->successful()) {
            throw new RuntimeException('Twilio said: ' . mb_substr((string) $r->json('message', $r->body()), 0, 300));
        }

        return trim($r->json('friendly_name', '') . ' (' . $r->json('status', '') . '), ' . __t('sending from') . ' '
            . ($this->config->row->twilio_messaging_service ?: $this->config->row->twilio_number));
    }

    /**
     * Twilio's request signature: base64 HMAC-SHA1 of the full URL followed by every POST field (sorted by name,
     * name then value), keyed with the auth token.
     */
    public static function validSignature(string $url, array $params, string $signature, string $token): bool
    {
        if ($signature === '' || $token === '') {
            return false;
        }

        ksort($params, SORT_STRING);
        $data = $url;

        foreach ($params as $k => $v) {
            $data .= $k . (is_array($v) ? implode('', $v) : $v);
        }

        return hash_equals(base64_encode(hash_hmac('sha1', $data, $token, true)), $signature);
    }
}
