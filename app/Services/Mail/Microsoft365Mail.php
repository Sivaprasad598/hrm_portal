<?php

namespace App\Services\Mail;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Email through Microsoft 365 with OAuth 2.0 (client credentials, SMTP XOAUTH2): mail driver "microsoft".
 * Every value comes from the smtp_settings row (Settings -> Notification Settings -> Email): host, port, username
 * (the mailbox), sender, tenant ID, client ID, client secret (encrypted) and OAuth scope. Nothing is fixed in code.
 * Microsoft's side needs the app permission SMTP.SendAsApp with admin consent, the app's service principal in
 * Exchange with FullAccess on the mailbox, and SMTP AUTH on for the mailbox. Errors never hold the secret or token.
 */
class Microsoft365Mail
{
    public const DRIVER = 'microsoft';

    private static bool $extended = false;

    /** Sets mail.mailers.microsoft from the settings row (a DB row or the SmtpSetting model). */
    public static function configure(object $setting): void
    {
        Config::set('mail.mailers.' . self::DRIVER, ['transport' => self::DRIVER] + self::details($setting));

        if (!self::$extended) {
            self::$extended = true;
            $extend = fn ($manager) => $manager->extend(self::DRIVER, fn (array $config) => new Microsoft365Transport($config));
            app()->resolved('mail.manager') ? $extend(app('mail.manager')) : app()->afterResolving('mail.manager', $extend);
        }

        if (app()->resolved('mail.manager')) {
            app('mail.manager')->purge(self::DRIVER);   // new details take effect at once
        }
    }

    /** The connection details from the settings row; the secret decrypted. */
    public static function details(object $setting): array
    {
        $secret = (string) ($setting->ms_client_secret ?? '');

        if ($setting instanceof \Illuminate\Database\Eloquent\Model) {
            $secret = (string) $setting->ms_client_secret;   // the model's cast already decrypted it
        } elseif ($secret !== '') {
            try {
                $secret = Crypt::decryptString($secret);
            } catch (\Throwable) {
                $secret = '';
            }
        }

        return [
            'host' => trim((string) $setting->mail_host),
            'port' => (int) $setting->mail_port,
            'username' => trim((string) $setting->mail_username),
            'tenant' => trim((string) ($setting->ms_tenant_id ?? '')),
            'client' => trim((string) ($setting->ms_client_id ?? '')),
            'secret' => $secret,
            'scope' => trim((string) ($setting->mail_oauth_scope ?? '')),
        ];
    }

    /** A Microsoft access token for SMTP, kept until 5 minutes before it runs out. */
    public static function token(string $tenant, string $client, string $secret, string $scope): string
    {
        if ($tenant === '' || $client === '' || $secret === '' || $scope === '') {
            throw new \RuntimeException(__('Enter the tenant ID, the client ID, the client secret and the OAuth scope.'));
        }

        $key = 'ms365_smtp_token_' . sha1($tenant . '|' . $client . '|' . $scope . '|' . sha1($secret));

        if ($token = Cache::get($key)) {
            return $token;
        }

        try {
            $response = Http::asForm()->connectTimeout(15)->timeout(30)
                ->post('https://login.microsoftonline.com/' . rawurlencode($tenant) . '/oauth2/v2.0/token', [
                    'grant_type' => 'client_credentials', 'client_id' => $client, 'client_secret' => $secret, 'scope' => $scope,
                ]);
        } catch (ConnectionException) {
            throw new \RuntimeException(__('Microsoft 365 could not be reached. Try again in a few minutes.'));
        }

        if ($response->successful() && $response->json('access_token')) {
            $token = (string) $response->json('access_token');
            Cache::put($key, $token, max(60, (int) $response->json('expires_in', 3600) - 300));

            return $token;
        }

        preg_match('/AADSTS(\d+)/', (string) $response->json('error_description'), $m);

        throw new \RuntimeException(match ($m[1] ?? '') {
            '7000222' => __('The client secret has expired. Make a new one in Microsoft Entra and enter it here.'),
            '7000215' => __('Microsoft did not accept the client secret. Copy the secret\'s Value, not its Secret ID.'),
            '700016' => __('Microsoft does not know this client ID in your company. Check the client ID and the tenant ID.'),
            '90002', '900023' => __('Microsoft does not know this tenant ID.'),
            '1002012', '70011' => __('Microsoft did not accept the OAuth scope. Use https://outlook.office365.com/.default'),
            default => __('Microsoft 365 refused the sign-in (code :code).', ['code' => $m[1] ?? $response->status()]),
        });
    }

    /** Signs in and opens the SMTP connection without sending anything. @return array{success: bool, message: string} */
    public static function verify(object $setting): array
    {
        try {
            $transport = new Microsoft365Transport(self::details($setting));
            $transport->start();
            $transport->stop();

            return ['success' => true, 'message' => __('messages.smtpSuccess')];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => self::explain($e->getMessage())];
        }
    }

    /** Microsoft's SMTP answers in plain words. */
    public static function explain(string $error): string
    {
        return match (true) {
            str_contains($error, '5.7.139') || str_contains($error, 'SmtpClientAuthentication is disabled')
                => __('SMTP AUTH is switched off for this mailbox or company. Ask the Microsoft 365 admin to switch it on for the mailbox.'),
            str_contains($error, '5.7.3') || str_contains($error, '535')
                => __('Microsoft refused the mailbox sign-in. Check that the app has SMTP.SendAsApp with admin consent, that its service principal is added in Exchange, and that it has FullAccess on the mailbox.'),
            str_contains($error, '5.7.60') || str_contains($error, 'SendAsDenied')
                => __('This mailbox may not send as the sender address. Use the mailbox address as the sender email.'),
            str_contains($error, 'Connection could not be established') || str_contains($error, 'timed out')
                => __('The mail server could not be reached. Check the host and the port.'),
            default => $error,
        };
    }
}
