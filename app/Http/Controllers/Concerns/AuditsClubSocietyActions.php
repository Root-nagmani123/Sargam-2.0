<?php

namespace App\Http\Controllers\Concerns;

use App\Support\LogSafe;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;

/**
 * One audit line per privileged Club / Society action (publish, toggle, withdraw,
 * save, delete), so an election outcome or a deletion can be attributed to the
 * account that made it (PR #340 F-002). NF-01: user, role, time (the log line's
 * own timestamp) and IP.
 *
 * Written to the application log rather than a table: the new tables carry no
 * created_by / updated_by, and schema changes are the DBA's call.
 */
trait AuditsClubSocietyActions
{
    /**
     * @param  string  $action   e.g. "election_drive.publish"
     * @param  array<string, mixed>  $context  target pk, old/new values; names and other
     *                                         request text are neutralised by LogSafe
     */
    protected function auditClubSociety(string $action, array $context = []): void
    {
        Log::info('club_society.' . $action, LogSafe::context(array_merge([
            'actor' => Auth::id(),
            'role'  => self::clubSocietyActorRole(),
            'ip'    => request()->ip(),
        ], $context)));
    }

    /**
     * The roles the actor works under, as hasRole() reads them: the session's roles
     * first (an OT's 'Student-OT' exists only there), then the user's assigned roles.
     */
    private static function clubSocietyActorRole(): ?string
    {
        $roles = Session::get('user_roles', []);
        if (is_array($roles) && $roles !== []) {
            return implode(', ', $roles);
        }

        $user = Auth::user();
        if ($user === null || ! method_exists($user, 'getRoleNames')) {
            return null;
        }

        try {
            $names = $user->getRoleNames()->implode(', ');
        } catch (\Throwable $e) {
            return null; // the audit line is still written without a role
        }

        return $names !== '' ? $names : null;
    }
}
