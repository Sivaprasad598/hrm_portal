<?php

namespace AppModules\WhatsappLeads\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Sends one WhatsApp message to a client through the saved connection and gives back the provider's message id, which
 * the delivery reports on the webhook carry. Meta (WhatsApp Cloud API) or Twilio.
 *   text()      only while the client's last message is younger than 24 hours (WhatsApp's rule)
 *   template()  a message WhatsApp approved, at any time
 * A refusal that concerns the connection, not the message, is a WaRefused. Nothing is tried twice.
 */
class WaSender
{
    public const MAX = 1500;   // Twilio's limit is the lower one

    public function __construct(private WaConfig $config)
    {
    }

    public function text(string $to, string $text): string
    {
        return $this->config->isTwilio()
            ? $this->twilio($to, ['Body' => $text])
            : $this->meta($to, ['type' => 'text', 'text' => ['preview_url' => false, 'body' => $text]]);
    }

    /** @param string[] $values what goes in {{1}}, {{2}} ... */
    public function template(string $to, object $template, array $values): string
    {
        // WhatsApp refuses empty values, line breaks and runs of spaces in them
        $values = array_map(fn ($v) => trim(preg_replace('/\s+/u', ' ', (string) $v)) ?: '-', array_values($values));

        if ($this->config->isTwilio()) {
            return $this->twilio($to, ['ContentSid' => (string) $template->twilio_sid]
                + ($values ? ['ContentVariables' => json_encode((object) array_combine(range(1, count($values)), $values), JSON_UNESCAPED_UNICODE)] : []));
        }

        return $this->meta($to, ['type' => 'template', 'template' => ['name' => (string) $template->meta_name, 'language' => ['code' => $template->meta_language ?: 'en']]
            + ($values ? ['components' => [['type' => 'body', 'parameters' => array_map(fn ($v) => ['type' => 'text', 'text' => $v], $values)]]] : [])]);
    }

    private function meta(string $to, array $message): string
    {
        $row = $this->config->row;
        $r = $this->post(Http::withToken((string) $this->config->token())->asJson(), 'https://graph.facebook.com/' . ($row->api_version ?: 'v21.0') . '/' . $row->phone_number_id . '/messages',
            ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $to] + $message);

        return $this->id($r, $r->json('messages.0.id'), $r->json('error.message'));
    }

    private function twilio(string $to, array $message): string
    {
        $row = $this->config->row;
        [$user, $pass] = $this->config->twilioUsesApiKey() ? [$row->twilio_api_key, $this->config->twilioApiSecret()] : [$row->twilio_account_sid, $this->config->twilioToken()];
        $message += ['To' => TwilioApi::address($to)] + ($row->twilio_messaging_service
            ? ['MessagingServiceSid' => $row->twilio_messaging_service] : ['From' => TwilioApi::address((string) $row->twilio_number)]);

        // where the delivery reports go; Twilio takes only an address it can reach
        $hook = $this->config->webhookUrl();
        $host = (string) parse_url($hook, PHP_URL_HOST);

        if (str_starts_with($hook, 'https://') && str_contains($host, '.') && !filter_var($host, FILTER_VALIDATE_IP)) {
            $message['StatusCallback'] = $hook;
        }

        $r = $this->post(Http::withBasicAuth((string) $user, (string) $pass)->asForm(),
            'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode((string) $row->twilio_account_sid) . '/Messages.json', $message);

        return $this->id($r, $r->json('sid'), $r->json('message'));
    }

    private function post(PendingRequest $http, string $url, array $data): Response
    {
        try {
            return $http->acceptJson()->connectTimeout(10)->timeout(25)->post($url, $data);
        } catch (ConnectionException) {
            throw new RuntimeException(__('WhatsApp did not answer, so the message may or may not have gone. Check with the client before sending it again.'));
        }
    }

    private function id(Response $r, $id, $error): string
    {
        if ($r->successful() && $id) {
            return mb_substr((string) $id, 0, 191);
        }

        $text = __('WhatsApp did not take the message') . ' (' . $r->status() . ($error ? ': ' . mb_substr((string) $error, 0, 250) : '') . ').';

        throw in_array($r->status(), [401, 403, 429], true) || $r->status() >= 500 ? new WaRefused($text) : new RuntimeException($text);
    }
}
