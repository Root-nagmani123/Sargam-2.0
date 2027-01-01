<?php

namespace App\Support;

use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The web guard, with one remember token per signed-in device instead of Laravel's
 * single user_credentials.remember_token. Laravel replaced that one token on every
 * sign-out, so signing out on the web or on another phone ended the Android app's
 * remembered sign-in (only the app signs in remembered, see LoginController).
 *
 * Tokens live in remember_tokens, hashed. Signing out deletes this device's token
 * only, and a token unused for SargamApp::REMEMBER_MINUTES signs nobody in.
 */
class DeviceSessionGuard extends SessionGuard
{
    public const TABLE = 'remember_tokens';

    /** The token issued on this request, if any: not yet in the request's cookies. */
    private ?string $issuedToken = null;

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * End the remembered sign-ins of $userIds (user_credentials.pk: an array or a pk subquery),
     * except the one holding $exceptToken. Called wherever a password changes.
     */
    public static function revokeTokens($userIds, ?string $exceptToken = null): void
    {
        DB::table(self::TABLE)->whereIn('user_id', $userIds)
            ->when($exceptToken !== null, fn ($query) => $query->where('token', '!=', self::hashToken($exceptToken)))
            ->delete();
    }

    /** The remember token this request signs in with (or was just issued), if any. */
    public function currentRememberToken(): ?string
    {
        return $this->recaller()?->token() ?? $this->issuedToken;
    }

    /** Every remembered sign-in gets a new token of its own. */
    protected function ensureRememberTokenIsSet(Authenticatable $user)
    {
        $this->issuedToken = Str::random(60);

        DB::table(self::TABLE)->where('user_id', $user->getAuthIdentifier())
            ->where('last_used_at', '<', now()->subMinutes(SargamApp::REMEMBER_MINUTES))
            ->delete();
        DB::table(self::TABLE)->insert([
            'token' => self::hashToken($this->issuedToken),
            'user_id' => $user->getAuthIdentifier(),
            'created_at' => now(),
            'last_used_at' => now(),
        ]);

        // Read by queueRecallerCookie(); the column itself is no longer checked.
        $user->setRememberToken($this->issuedToken);
    }

    protected function userFromRecaller($recaller)
    {
        if (! $recaller->valid() || $this->recallAttempted) {
            return;
        }

        $this->recallAttempted = true;

        $row = DB::table(self::TABLE)
            ->where('token', self::hashToken($recaller->token()))
            ->where('user_id', $recaller->id())
            ->where('last_used_at', '>=', now()->subMinutes(SargamApp::REMEMBER_MINUTES));

        $user = $row->exists() ? $this->provider->retrieveById($recaller->id()) : null;
        if ($user !== null) {
            $row->update(['last_used_at' => now()]);
        }

        $this->viaRemember = $user !== null;

        return $user;
    }

    /** Signing out ends this device's remembered sign-in, and no other. */
    public function logout()
    {
        $this->user(); // a remembered sign-in is resolved before its cookie is forgotten

        $tokens = array_filter([$this->recaller()?->token(), $this->issuedToken]);
        if ($tokens !== []) {
            DB::table(self::TABLE)->whereIn('token', array_map([self::class, 'hashToken'], $tokens))->delete();
        }
        $this->issuedToken = null;

        parent::logout();
    }

    /** Called by parent::logout(): tokens are per device, so there is no shared one to replace. */
    protected function cycleRememberToken(Authenticatable $user)
    {
    }
}
