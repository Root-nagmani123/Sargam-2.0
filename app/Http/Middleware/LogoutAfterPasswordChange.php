<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends every other session of an account once its password changes. Sessions are file-based,
 * so they cannot be found and deleted per user; instead each session remembers a fingerprint
 * of user_credentials.jbp_password, and the next request from a session whose fingerprint no
 * longer matches is logged out. The session that changed the password calls remember() with
 * the new hash and stays signed in. Remembered sign-ins (the app) are ended separately, by
 * DeviceSessionGuard::revokeTokens().
 */
class LogoutAfterPasswordChange
{
    public const KEY = 'password_stamp';

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();
        $saved = $request->session()->get(self::KEY);

        if ($user !== null && is_array($saved) && $saved[0] == $user->getAuthIdentifier()
            && ! hash_equals((string) $saved[1], self::stamp($user->jbp_password))) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $message = 'Your password was changed. Please sign in again.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 401)
                : redirect('/')->with('error', $message);
        }

        $response = $next($request);

        // A session signed in before this check existed, or on this request, is stamped now.
        $user = Auth::user();
        $saved = $request->session()->get(self::KEY);
        if ($user !== null && ! (is_array($saved) && $saved[0] == $user->getAuthIdentifier())) {
            self::remember($request->session(), $user->getAuthIdentifier(), $user->jbp_password);
        }

        return $response;
    }

    /** Keep $session signed in as $userPk with the password hash it now has. */
    public static function remember(Session $session, $userPk, ?string $passwordHash): void
    {
        $session->put(self::KEY, [$userPk, self::stamp($passwordHash)]);
    }

    /** A fingerprint of the stored hash: the hash itself is never copied into a session file. */
    private static function stamp(?string $passwordHash): string
    {
        return hash('sha256', (string) $passwordHash);
    }
}
