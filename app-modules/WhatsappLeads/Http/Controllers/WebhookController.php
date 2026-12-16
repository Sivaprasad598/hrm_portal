<?php

namespace AppModules\WhatsappLeads\Http\Controllers;

use AppModules\WhatsappLeads\Services\CardLeads;
use AppModules\WhatsappLeads\Services\Chat;
use AppModules\WhatsappLeads\Services\TwilioApi;
use AppModules\WhatsappLeads\Services\WaConfig;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The address Meta (WhatsApp Cloud API) calls: /whatsapp/webhook/<secret key>. No login, no CSRF.
 *   GET   the one-time check when the webhook is set up in the Meta app (verify token)
 *   POST  messages: each call must be signed with the app secret (X-Hub-Signature-256); the messages are stored,
 *         Meta is answered at once, and the cards are read after the answer has gone (reading can take seconds).
 *         With Twilio chosen in the settings, the same address takes Twilio's calls instead (form fields, signed with
 *         the auth token in X-Twilio-Signature) - the sandbox number while testing.
 */
class WebhookController extends Controller
{
    public function verify(Request $request, string $key)
    {
        $config = WaConfig::byKey($key);
        abort_if(!$config, 404);

        $mode = (string) ($request->query('hub_mode') ?? $request->query('hub.mode'));
        $token = (string) ($request->query('hub_verify_token') ?? $request->query('hub.verify_token'));
        $challenge = (string) ($request->query('hub_challenge') ?? $request->query('hub.challenge'));

        if ($mode === 'subscribe' && $config->row->verify_token && hash_equals((string) $config->row->verify_token, $token)) {
            return response($challenge, 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    public function receive(Request $request, string $key)
    {
        $config = WaConfig::byKey($key);
        abort_if(!$config, 404);

        if ($config->isTwilio()) {
            return $this->receiveTwilio($request, $config);
        }

        $secret = $config->appSecret();
        $signature = (string) $request->header('X-Hub-Signature-256');

        if (!$secret || !hash_equals('sha256=' . hash_hmac('sha256', $request->getContent(), $secret), $signature)) {
            return response('Bad signature', 403);
        }

        // clients' messages and delivery reports (when client messages are on); the rest may be a business card
        $payload = json_decode($request->getContent(), true);
        $payload = is_array($payload) ? Chat::meta($config, $payload) : null;

        // switched off: say OK so Meta does not keep sending it again, keep nothing
        if (!$config->enabled()) {
            return response('OK', 200);
        }

        $ids = is_array($payload) ? CardLeads::receive($config, $payload) : [];

        if ($ids) {
            app()->terminating(function () use ($ids) {
                foreach ($ids as $id) {
                    CardLeads::process($id);
                }
            });
        }

        return response('OK', 200);
    }

    private function receiveTwilio(Request $request, WaConfig $config)
    {
        $params = $request->request->all();   // the POST fields only (the signature covers exactly these)
        $signature = (string) $request->header('X-Twilio-Signature');
        $token = (string) $config->twilioToken();

        // the URL Twilio signed: the address set in the Twilio console; behind a proxy the request may look different
        $signed = collect([$config->webhookUrl(), $request->fullUrl(), preg_replace('#^http://#', 'https://', $request->fullUrl())])->unique()
            ->contains(fn ($url) => TwilioApi::validSignature($url, $params, $signature, $token));

        if (!$signed) {
            return response('Bad signature', 403);
        }

        $empty = response('<?xml version="1.0" encoding="UTF-8"?><Response></Response>', 200)->header('Content-Type', 'text/xml');

        if (Chat::twilio($config, $params) || !$config->enabled()) {
            return $empty;
        }

        $ids = CardLeads::receiveTwilio($config, $params);

        if ($ids) {
            app()->terminating(function () use ($ids) {
                foreach ($ids as $id) {
                    CardLeads::process($id);
                }
            });
        }

        return $empty;   // the answer goes as its own message once the card is read
    }
}
