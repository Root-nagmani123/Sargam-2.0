<?php

namespace App\Services\FC;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * FC web login (/fc/login): credentials are read only from fc_registration_master.
 * Main /login continues to use user_credentials. Staged FC users use Auth id -roster_pk for forms.
 */
class FcRosterAuthService
{
    public const SESSION_ROSTER_PK = 'fc_roster_auth_pk';

    /** A fingerprint of the roster password the staged session signed in with: a change ends the session. */
    public const SESSION_PASSWORD_STAMP = 'fc_roster_auth_pw';

    public static function stagedUserId(int $rosterPk): int
    {
        return -abs($rosterPk);
    }

    public static function isStagedUserId(?int $userId): bool
    {
        return $userId !== null && $userId < 0;
    }

    public static function rosterPkFromStagedUserId(int $userId): int
    {
        return abs($userId);
    }

    public function normalizeLoginUsername(mixed $login): string
    {
        return trim((string) $login);
    }

    /**
     * FC login must not proceed once the username exists in user_credentials (post-migration / main login).
     * Existence check only — password auth for /fc/login stays on fc_registration_master.
     */
    public function usernameExistsInUserCredentials(string $login): bool
    {
        $login = $this->normalizeLoginUsername($login);
        if ($login === '') {
            return false;
        }

        return DB::table('user_credentials')->where('user_name', $login)->exists();
    }

    /**
     * May an already-migrated trainee still use /fc/login? Off unless config('fc.allow_migrated_login');
     * when config('fc.allow_migrated_login_users') lists usernames, only those (case-insensitive).
     * The password is still checked against fc_registration_master as for any FC login.
     */
    public function migratedLoginAllowed(string $login): bool
    {
        if (! config('fc.allow_migrated_login', false)) {
            return false;
        }

        $only = (array) config('fc.allow_migrated_login_users', []);
        if ($only === []) {
            return true;
        }

        $login = strtolower($this->normalizeLoginUsername($login));

        return in_array($login, array_map(fn ($u) => strtolower(trim((string) $u)), $only), true);
    }

    /**
     * Find roster row with staged credentials (user_id + bcrypt password).
     */
    public function findStagedRosterByLogin(string $login): ?object
    {
        $login = $this->normalizeLoginUsername($login);
        if ($login === '') {
            return null;
        }

        $query = DB::table('fc_registration_master')
            ->where('user_id', $login)
            ->whereNotNull('password')
            ->where('password', '!=', '');

        if (\Illuminate\Support\Facades\Schema::hasColumn('fc_registration_master', 'active_inactive')) {
            $query->where(function ($q) {
                $q->where('active_inactive', 1)->orWhereNull('active_inactive');
            });
        }

        return $query->orderByDesc('pk')->first();
    }

    public function verifyStagedPassword(object $roster, string $plainPassword): bool
    {
        $hash = $roster->password ?? '';

        return is_string($hash) && $hash !== '' && Hash::check($plainPassword, $hash);
    }

    public function establishStagedSession(object $roster): User
    {
        // Prevent session fixation (CWE-384): rotate the session ID on successful
        // login so a pre-set / attacker-known identifier cannot survive
        // authentication. Existing session data is carried over to the new ID and
        // the old session is discarded, so the user stays logged in seamlessly.
        session()->regenerate(true);

        session([
            self::SESSION_ROSTER_PK => (int) $roster->pk,
            self::SESSION_PASSWORD_STAMP => self::passwordStamp($roster->password ?? null),
        ]);
        $user = $this->buildStagedUser($roster);
        Auth::setUser($user);

        return $user;
    }

    /**
     * Re-hydrate Auth user from session on each request (staged users are not in user_credentials).
     */
    public function hydrateStagedUserFromSession(): bool
    {
        $rosterPk = session(self::SESSION_ROSTER_PK);
        if (! is_numeric($rosterPk) || (int) $rosterPk < 1) {
            return false;
        }

        $roster = DB::table('fc_registration_master')
            ->where('pk', (int) $rosterPk)
            ->whereNotNull('user_id')
            ->where('user_id', '!=', '')
            ->whereNotNull('password')
            ->where('password', '!=', '')
            ->first();

        if (! $roster) {
            $this->clearStagedSession();

            return false;
        }

        // The roster password changed since this session signed in (reset, or a change made elsewhere).
        $stamp = session(self::SESSION_PASSWORD_STAMP);
        if ($stamp === null) {
            session([self::SESSION_PASSWORD_STAMP => self::passwordStamp($roster->password)]); // signed in before this check existed
        } elseif (! hash_equals((string) $stamp, self::passwordStamp($roster->password))) {
            $this->clearStagedSession();

            return false;
        }

        Auth::setUser($this->buildStagedUser($roster));

        return true;
    }

    public function clearStagedSession(): void
    {
        session()->forget([self::SESSION_ROSTER_PK, self::SESSION_PASSWORD_STAMP]);
    }

    /** This session just set its own roster password to $passwordHash: keep it signed in. */
    public function keepStagedSessionAfterPasswordChange(string $passwordHash): void
    {
        $rosterPk = session(self::SESSION_ROSTER_PK);
        if (is_numeric($rosterPk) && DB::table('fc_registration_master')
            ->where('pk', (int) $rosterPk)->where('password', $passwordHash)->exists()) {
            session([self::SESSION_PASSWORD_STAMP => self::passwordStamp($passwordHash)]);
        }
    }

    /** The stored hash itself never goes into a session file. */
    public static function passwordStamp(?string $passwordHash): string
    {
        return hash('sha256', (string) $passwordHash);
    }

    public function buildStagedUser(object $roster): User
    {
        $user = new User;
        $user->pk = self::stagedUserId((int) $roster->pk);
        $user->user_name = $this->normalizeLoginUsername($roster->user_id);
        $user->user_category = 'S';
        $user->Active_inactive = 1;
        $user->exists = false;

        return $user;
    }
}
