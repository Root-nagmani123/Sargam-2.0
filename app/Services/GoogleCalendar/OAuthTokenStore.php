<?php

namespace App\Services\GoogleCalendar;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\StringEncrypter;

/**
 * The Academy account's OAuth token (access + refresh), encrypted with APP_KEY
 * in one file under storage/app, which the repository ignores. The refresh
 * token is a standing credential for the calendar: it never goes to the
 * database, a log, or command output.
 */
class OAuthTokenStore
{
    public function __construct(
        private readonly string $path,
        private readonly StringEncrypter $encrypter,
    ) {
    }

    /** @return array<string, mixed>|null */
    public function get(): ?array
    {
        if (! is_file($this->path)) {
            return null;
        }

        $raw = file_get_contents($this->path);
        if ($raw === false || $raw === '') {
            return null;
        }

        try {
            $token = json_decode($this->encrypter->decryptString($raw), true);
        } catch (DecryptException $e) {
            // APP_KEY changed since the token was stored.
            throw GoogleCalendarException::notConfigured(
                'The stored Google token cannot be decrypted (was APP_KEY changed?). Run: php artisan gcal:authorize'
            );
        }

        return is_array($token) ? $token : null;
    }

    /** @param  array<string, mixed>  $token */
    public function put(array $token): void
    {
        $dir = dirname($this->path);
        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new \RuntimeException("Cannot create {$dir} for the Google token.");
        }

        $tmp = $this->path.'.'.bin2hex(random_bytes(4)).'.tmp';
        if (file_put_contents($tmp, $this->encrypter->encryptString(json_encode($token)), LOCK_EX) === false) {
            throw new \RuntimeException("Cannot write the Google token to {$dir}.");
        }
        @chmod($tmp, 0600);

        // Replace in one step so a reader never sees a half-written token.
        if (! rename($tmp, $this->path)) {
            @unlink($tmp);
            throw new \RuntimeException("Cannot write the Google token to {$this->path}.");
        }
    }

    public function forget(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    public function exists(): bool
    {
        return is_file($this->path);
    }
}
