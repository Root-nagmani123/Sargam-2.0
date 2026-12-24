<?php

namespace App\Services\GoogleCalendar;

use Google\Client;
use Google\Service\Calendar;

/**
 * Builds an authenticated Google\Client from config/gcal.php.
 *
 * Only the calendar.events scope is asked for: create, change and cancel
 * events. Not calendar settings, sharing, or other calendars' metadata.
 */
class GoogleClientFactory
{
    public const SCOPES = [Calendar::CALENDAR_EVENTS];

    /** @param  array<string, mixed>  $config  config('gcal') */
    public function __construct(
        private readonly array $config,
        private readonly OAuthTokenStore $tokens,
    ) {
    }

    public function authMode(): string
    {
        return (string) ($this->config['auth_mode'] ?? 'oauth');
    }

    public function make(): Client
    {
        return match ($this->authMode()) {
            'oauth' => $this->makeAuthorisedOAuthClient(),
            'service_account' => $this->makeServiceAccountClient(),
            default => throw GoogleCalendarException::notConfigured(
                'GCAL_AUTH_MODE must be "oauth" or "service_account", not "'.$this->authMode().'".'
            ),
        };
    }

    /**
     * An OAuth client with no token yet, for gcal:authorize.
     */
    public function makeOAuthClient(): Client
    {
        $clientId = (string) ($this->config['oauth']['client_id'] ?? '');
        $clientSecret = (string) ($this->config['oauth']['client_secret'] ?? '');
        if ($clientId === '' || $clientSecret === '') {
            throw GoogleCalendarException::notConfigured('Set GCAL_OAUTH_CLIENT_ID and GCAL_OAUTH_CLIENT_SECRET.');
        }

        $client = $this->baseClient();
        $client->setClientId($clientId);
        $client->setClientSecret($clientSecret);
        $client->setRedirectUri((string) ($this->config['oauth']['redirect_uri'] ?? ''));
        $client->setAccessType('offline');
        // Always show consent, so Google always returns a refresh token.
        $client->setPrompt('consent');

        return $client;
    }

    private function makeAuthorisedOAuthClient(): Client
    {
        $token = $this->tokens->get();
        if (! $token || empty($token['refresh_token'])) {
            throw GoogleCalendarException::notConfigured('Google is not connected yet. Run: php artisan gcal:authorize');
        }

        $client = $this->makeOAuthClient();
        $client->setAccessToken($token);

        if ($client->isAccessTokenExpired()) {
            $fresh = $client->fetchAccessTokenWithRefreshToken($token['refresh_token']);

            if (isset($fresh['error'])) {
                // invalid_grant: the account revoked access, its password changed,
                // or the consent screen is still in "Testing" (7-day tokens).
                throw new GoogleCalendarException(
                    'Google refused the stored refresh token ('.$fresh['error'].'). Run: php artisan gcal:authorize',
                    401,
                    (string) $fresh['error'],
                    false
                );
            }

            // Google does not send the refresh token again; keep the one we have.
            $fresh['refresh_token'] = $fresh['refresh_token'] ?? $token['refresh_token'];
            $this->tokens->put($fresh);
            $client->setAccessToken($fresh);
        }

        return $client;
    }

    private function makeServiceAccountClient(): Client
    {
        $path = (string) ($this->config['service_account']['credentials_path'] ?? '');
        if ($path === '' || ! is_readable($path)) {
            throw GoogleCalendarException::notConfigured('GCAL_SERVICE_ACCOUNT_JSON must point to a readable service-account key file.');
        }

        $client = $this->baseClient();
        $client->setAuthConfig($path);

        $subject = (string) ($this->config['service_account']['impersonate'] ?? '');
        if ($subject !== '') {
            $client->setSubject($subject);
        }

        return $client;
    }

    private function baseClient(): Client
    {
        $client = new Client();
        $client->setApplicationName((string) ($this->config['application_name'] ?? 'Sargam Timetable'));
        $client->setScopes(self::SCOPES);
        // A short in-call retry for a blip; the queue job owns real retries.
        $client->setConfig('retry', ['retries' => 2]);

        return $client;
    }
}
