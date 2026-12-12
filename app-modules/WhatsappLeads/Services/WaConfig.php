<?php

namespace AppModules\WhatsappLeads\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The company's WhatsApp connection (whatsapp_settings): read, save, and the secrets decrypted only when used.
 * Meta (WhatsApp Cloud API) or Twilio. The tokens and secrets never go back to the browser; the page only says whether they are set.
 */
class WaConfig
{
    public function __construct(public object $row)
    {
    }

    /** The company's settings; a row (with its secret webhook key) is made the first time. */
    public static function forCompany(int $companyId): self
    {
        $row = DB::table('whatsapp_settings')->where('company_id', $companyId)->first();

        if (!$row) {
            DB::table('whatsapp_settings')->insertOrIgnore([
                'company_id' => $companyId, 'webhook_key' => Str::random(32), 'verify_token' => Str::random(24),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $row = DB::table('whatsapp_settings')->where('company_id', $companyId)->first();
        }

        return new self($row);
    }

    public static function byKey(string $key): ?self
    {
        $row = DB::table('whatsapp_settings')->where('webhook_key', $key)->first();

        return $row ? new self($row) : null;
    }

    public function companyId(): int
    {
        return (int) $this->row->company_id;
    }

    public function enabled(): bool
    {
        return (bool) $this->row->enabled;
    }

    public function token(): ?string
    {
        return $this->secret('access_token');
    }

    public function appSecret(): ?string
    {
        return $this->secret('app_secret');
    }

    public function hasToken(): bool
    {
        return (bool) $this->token();
    }

    public function hasAppSecret(): bool
    {
        return (bool) $this->appSecret();
    }

    /** meta (WhatsApp Cloud API) or twilio (Twilio's WhatsApp; the sandbox number while testing). */
    public function provider(): string
    {
        return ($this->row->provider ?? 'meta') === 'twilio' ? 'twilio' : 'meta';
    }

    public function isTwilio(): bool
    {
        return $this->provider() === 'twilio';
    }

    public function twilioToken(): ?string
    {
        return $this->secret('twilio_auth_token');
    }

    public function hasTwilioToken(): bool
    {
        return (bool) $this->twilioToken();
    }

    public function twilioApiSecret(): ?string
    {
        return $this->secret('twilio_api_secret');
    }

    /** API calls sign in with the API key (SK...) when both key and secret are saved, else with the auth token. */
    public function twilioUsesApiKey(): bool
    {
        return $this->row->twilio_api_key && $this->twilioApiSecret();
    }

    /** Ready to take messages: switched on, with what the chosen provider's calls are checked with. */
    public function ready(): bool
    {
        // Twilio signs each webhook call with the auth token, so it is needed even when an API key sends
        return $this->enabled() && $this->canSend() && ($this->isTwilio() ? $this->hasTwilioToken() : $this->hasAppSecret());
    }

    /** Can call the provider's API (download a card, send a reply). */
    public function canSend(): bool
    {
        return $this->isTwilio()
            ? $this->row->twilio_account_sid && ($this->row->twilio_number || $this->row->twilio_messaging_service) && ($this->hasTwilioToken() || $this->twilioUsesApiKey())
            : $this->row->phone_number_id && $this->hasToken();
    }

    /** The number people send to, for the page. */
    public function number(): ?string
    {
        return $this->isTwilio() ? ($this->row->twilio_number ?: null) : ($this->row->display_number ?: null);
    }

    private function secret(string $column): ?string
    {
        $stored = $this->row->{$column} ?? null;

        if (!$stored) {
            return null;
        }

        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null;   // written under another APP_KEY: treat as not set
        }
    }

    /** Save; a blank token / secret keeps the one already saved. */
    public function save(array $values): void
    {
        foreach (['access_token', 'app_secret', 'twilio_auth_token', 'twilio_api_secret'] as $k) {
            if (array_key_exists($k, $values)) {
                if ($values[$k] === null || $values[$k] === '') {
                    unset($values[$k]);
                } else {
                    $values[$k] = Crypt::encryptString($values[$k]);
                }
            }
        }

        // the API key taken away: its secret goes with it
        if (array_key_exists('twilio_api_key', $values) && !$values['twilio_api_key']) {
            $values['twilio_api_secret'] = null;
        }

        DB::table('whatsapp_settings')->where('id', $this->row->id)->update($values + ['updated_at' => now()]);
        $this->row = DB::table('whatsapp_settings')->where('id', $this->row->id)->first();
    }

    public function webhookUrl(): string
    {
        // on the public address when one is saved (this computer's own address cannot be reached by Twilio / Meta)
        $base = rtrim((string) ($this->row->public_url ?? ''), '/');

        return $base !== '' ? $base . route('whatsapp-leads.webhook', $this->row->webhook_key, false) : route('whatsapp-leads.webhook', $this->row->webhook_key);
    }
}
