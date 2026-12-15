<?php

namespace App\Services\Gyan;

use Illuminate\Encryption\Encrypter;
use RuntimeException;

/**
 * Reversible AES-256-GCM encryption for the activation password stored in
 * ldap_user_sync.password_enc.
 *
 * Uses its own key (GYAN_PASSWORD_KEY), deliberately NOT APP_KEY: a database
 * dump or backup alone must not be enough to read users' passwords, and
 * APP_KEY is far more widely distributed than this key needs to be.
 */
class GyanPasswordVault
{
    private const CIPHER = 'aes-256-gcm';

    private ?Encrypter $encrypter = null;

    public function __construct(private ?string $key = null)
    {
        $this->key = $key ?? config('gyan.password_key');
    }

    public function isConfigured(): bool
    {
        return $this->rawKey() !== null;
    }

    public function encrypt(#[\SensitiveParameter] string $password): string
    {
        return $this->encrypter()->encryptString($password);
    }

    /** For the eventual consumer of the stored password (e.g. a re-sync). Never log the result. */
    public function decrypt(string $payload): string
    {
        return $this->encrypter()->decryptString($payload);
    }

    /** A new random key in the same "base64:..." form as APP_KEY. */
    public static function generateKey(): string
    {
        return 'base64:'.base64_encode(Encrypter::generateKey(self::CIPHER));
    }

    private function encrypter(): Encrypter
    {
        if ($this->encrypter) {
            return $this->encrypter;
        }

        $raw = $this->rawKey();
        if ($raw === null) {
            throw new RuntimeException('GYAN_PASSWORD_KEY is missing or invalid (expected 32 bytes, e.g. from `php artisan gyan:key`).');
        }

        return $this->encrypter = new Encrypter($raw, self::CIPHER);
    }

    private function rawKey(): ?string
    {
        $key = trim((string) $this->key);
        if ($key === '') {
            return null;
        }
        if (str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7), true);
        }

        return is_string($key) && Encrypter::supported($key, self::CIPHER) ? $key : null;
    }
}
