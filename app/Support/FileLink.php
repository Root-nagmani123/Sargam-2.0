<?php

namespace App\Support;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Short-lived links that let the Android app hand a protected file (notice
 * attachment, PDF export, print view) to the phone's browser.
 *
 * The app opens every new window (target="_blank", window.open) in the phone's
 * browser, which has no Sargam session, so those files landed on the login page.
 * In the app, the page asks POST /file-link for a link first: the server stores a
 * copy of the caller's session under a random token for TTL_MINUTES, bound to the
 * exact URL, and the browser opens that URL with ?_fl=<token>. ApplyFileLink then
 * serves that one request as the user, and nothing is saved in the browser.
 */
final class FileLink
{
    public const PARAM = '_fl';

    public const TTL_MINUTES = 5;

    /**
     * URLs that may be handed off: files, exports and print views. Matched against
     * the path and query, so /export/pdf, /print?x=1 and ?format=pdf all qualify.
     * The in-app script uses the same pattern to decide which links to intercept.
     */
    public const PATTERN = '(pdf|print|export|download|attachment|excel|xlsx|csv|receipt|slip)';

    /** Session keys that belong to the session itself, not to the signed-in user. */
    private const SKIP_SESSION_KEYS = ['_token', '_flash', '_previous', '_ua_fp', 'url', 'errors'];

    public static function matches(string $pathAndQuery): bool
    {
        return (bool) preg_match('/' . self::PATTERN . '/i', $pathAndQuery);
    }

    /**
     * True when the page is shown inside an Android WebView (the Sargam app):
     * WebView marks its User-Agent with "; wv)" and sends the app's package name in
     * X-Requested-With (browsers send nothing there, jQuery sends XMLHttpRequest).
     */
    public static function isAppWebView(Request $request): bool
    {
        $requestedWith = (string) $request->header('X-Requested-With', '');

        return str_contains((string) $request->userAgent(), '; wv)')
            || ($requestedWith !== '' && strcasecmp($requestedWith, 'XMLHttpRequest') !== 0);
    }

    /**
     * Store the link and return the token. $path is the full URL path (base path
     * included), $query the decoded query parameters, $session the issuing session:
     * the link works only while that session is still signed in (ApplyFileLink).
     */
    public static function issue(string $path, array $query, Session $session): string
    {
        $token = Str::random(48);

        Cache::put(self::cacheKey($token), [
            'path' => $path,
            'query' => $query,
            'session' => array_diff_key($session->all(), array_flip(self::SKIP_SESSION_KEYS)),
            'session_id' => $session->getId(),
        ], now()->addMinutes(self::TTL_MINUTES));

        return $token;
    }

    /** @return array{path: string, query: array, session: array}|null */
    public static function find(string $token): ?array
    {
        if ($token === '' || strlen($token) > 128) {
            return null;
        }

        $link = Cache::get(self::cacheKey($token));

        return is_array($link) ? $link : null;
    }

    /** Only a hash of the token is stored, so the cache never holds a usable link. */
    private static function cacheKey(string $token): string
    {
        return 'file_link:' . hash('sha256', $token);
    }
}
