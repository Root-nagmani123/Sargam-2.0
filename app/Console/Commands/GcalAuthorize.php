<?php

namespace App\Console\Commands;

use App\Services\GoogleCalendar\GoogleCalendarException;
use App\Services\GoogleCalendar\GoogleClientFactory;
use App\Services\GoogleCalendar\OAuthTokenStore;
use Illuminate\Console\Command;

/**
 * Connect the Academy's Google account once (GCAL_AUTH_MODE=oauth).
 *
 * Prints a Google sign-in link. The operator opens it, signs in as the Academy
 * account and allows calendar access; Google then sends the browser to the
 * loopback redirect address, which does not load. The operator copies that
 * address from the browser bar and pastes it here. The refresh token is
 * stored encrypted and is never printed.
 */
class GcalAuthorize extends Command
{
    protected $signature = 'gcal:authorize {--force : Replace a token that is already stored}';

    protected $description = 'Connect the Academy Google account that owns the timetable calendar';

    public function handle(GoogleClientFactory $clients, OAuthTokenStore $tokens): int
    {
        if ($clients->authMode() !== 'oauth') {
            $this->error('GCAL_AUTH_MODE is "'.$clients->authMode().'". gcal:authorize is only for "oauth".');

            return self::FAILURE;
        }

        if ($tokens->exists() && ! $this->option('force')) {
            $this->warn('A Google token is already stored. Run with --force to replace it.');

            return self::FAILURE;
        }

        try {
            $client = $clients->makeOAuthClient();
        } catch (GoogleCalendarException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $state = bin2hex(random_bytes(16));
        $client->setState($state);
        // PKCE: the code in the pasted address is useless without this verifier.
        $codeVerifier = $client->getOAuth2Service()->generateCodeVerifier();

        $this->line('1. Open this link in a browser and sign in as the Academy timetable account:');
        $this->newLine();
        $this->line($client->createAuthUrl());
        $this->newLine();
        $this->line('2. Allow access. The browser will then fail to load a page at '.config('gcal.oauth.redirect_uri').'.');
        $this->line('3. Copy that page\'s full address from the address bar and paste it below.');

        $pasted = trim((string) $this->secret('Address'));
        $query = [];
        parse_str((string) parse_url($pasted, PHP_URL_QUERY), $query);

        if (isset($query['error'])) {
            $this->error('Google did not grant access: '.$query['error']);

            return self::FAILURE;
        }

        if (($query['state'] ?? null) !== $state) {
            $this->error('That address does not belong to this sign-in (state mismatch). Run the command again.');

            return self::FAILURE;
        }

        $code = (string) ($query['code'] ?? '');
        if ($code === '') {
            $this->error('No authorisation code in that address.');

            return self::FAILURE;
        }

        $token = $client->fetchAccessTokenWithAuthCode($code, $codeVerifier);

        if (isset($token['error'])) {
            $this->error('Google refused the code: '.$token['error'].(isset($token['error_description']) ? ' - '.$token['error_description'] : ''));

            return self::FAILURE;
        }

        if (empty($token['refresh_token'])) {
            $this->error('Google returned no refresh token. Remove this app at https://myaccount.google.com/permissions and run again.');

            return self::FAILURE;
        }

        $granted = explode(' ', (string) ($token['scope'] ?? ''));
        $missing = array_diff(GoogleClientFactory::SCOPES, $granted);
        if ($missing) {
            $this->error('Calendar access was not granted (missing: '.implode(', ', $missing).'). Run again and tick the calendar permission.');

            return self::FAILURE;
        }

        $tokens->put($token);
        $this->info('Connected. Token stored encrypted at '.config('gcal.oauth.token_path').'.');
        $this->line('Next: php artisan gcal:check');

        return self::SUCCESS;
    }
}
