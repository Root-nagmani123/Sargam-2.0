<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Screen inactivity time: minutes per screen from config('idle_timeout.screens').
 * A screen opts in with @include('partials.idle_timeout', ['screen' => '<key>']), which hands
 * options() to IdleTimeout.start() (public/js/idle-timeout.js). The limits themselves are
 * applied per request by App\Http\Middleware\EnforceIdleLimit.
 */
class IdleTimeout
{
    /** Last request of any page that counts for the SESSION_LIFETIME limit (unix time). */
    public const SEEN_KEY = 'idle_timeout.seen_at';

    /** Last real user activity: a page request, or a ping that reports activity (unix time). */
    public const ACTIVE_KEY = 'idle_timeout.active_at';

    public const KEEP_ALIVE_ROUTE = 'idle-timeout.keep-alive';

    public const SIGN_OUT_ROUTE = 'idle-timeout.sign-out';

    /** Cache key prefix of a session id ended by an idle sign-out (hashed, never stored raw). */
    private const REVOKED_PREFIX = 'idle_timeout.revoked.';

    /**
     * Remembers that this session id was signed out. invalidate() deletes the stored session,
     * but a request of the same browser that loaded it a moment earlier (the header poll, a
     * second tab) writes it back when it finishes, with the old id and still signed in.
     * EnforceIdleLimit refuses an id on this list, whatever the session driver. Kept for the
     * session lifetime: a stored session that sees no request for that long has expired anyway,
     * and every request it does see meets the check first.
     */
    public static function revoke(string $sessionId): void
    {
        if ($sessionId === '') {
            return;
        }
        try {
            Cache::put(self::REVOKED_PREFIX.hash('sha256', $sessionId), true, self::sessionLimitSeconds() + 60);
        } catch (Throwable $e) {
            report($e); // the sign-out itself still happens
        }
    }

    /** Whether this session id was ended by an idle sign-out (false if the cache is down). */
    public static function isRevoked(string $sessionId): bool
    {
        if ($sessionId === '') {
            return false;
        }
        try {
            return Cache::has(self::REVOKED_PREFIX.hash('sha256', $sessionId));
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** The screen a route name belongs to (config idle_timeout.screen_routes), or null. */
    public static function screenForRoute(?string $routeName): ?string
    {
        if ($routeName === null || $routeName === '') {
            return null;
        }
        foreach ((array) config('idle_timeout.screen_routes', []) as $screen => $patterns) {
            if (self::minutes((string) $screen) !== null && Str::is((array) $patterns, $routeName)) {
                return (string) $screen;
            }
        }

        return null;
    }

    /** A request a page makes on its own timer (config idle_timeout.background_routes). */
    public static function isBackground(?string $routeName): bool
    {
        return $routeName !== null && Str::is((array) config('idle_timeout.background_routes', []), $routeName);
    }

    /**
     * The screen whose limit applies to this request, or null for SESSION_LIFETIME:
     * the keep-alive's posted screen, a background request's sending page (Referer),
     * otherwise the route's own screen.
     */
    public static function screenForRequest(Request $request): ?string
    {
        $name = optional($request->route())->getName();

        if ($name === self::KEEP_ALIVE_ROUTE) {
            $screen = (string) $request->input('screen', '');

            return self::minutes($screen) !== null ? $screen : null;
        }

        if (self::isBackground($name)) {
            return self::screenForRoute(self::refererRouteName($request));
        }

        return self::screenForRoute($name);
    }

    /** Route name of the same-host page in the Referer header, or null. */
    private static function refererRouteName(Request $request): ?string
    {
        $referer = (string) $request->headers->get('referer', '');
        if ($referer === '' || parse_url($referer, PHP_URL_HOST) !== $request->getHost()) {
            return null;
        }
        try {
            return app('router')->getRoutes()->match(Request::create($referer, 'GET'))->getName();
        } catch (Throwable $e) {
            return null; // not a route of this app
        }
    }

    /** SESSION_LIFETIME in seconds: the limit of every page that is not a listed screen. */
    public static function sessionLimitSeconds(): int
    {
        return max(60, (int) config('session.lifetime', 30) * 60);
    }

    /** Minutes of inactivity before the sign-out; null when the screen has none. */
    public static function minutes(string $screen): ?float
    {
        $minutes = config('idle_timeout.screens.'.$screen);

        return is_numeric($minutes) && (float) $minutes > 0 ? (float) $minutes : null;
    }

    /** "8 hours", "1 hour 30 minutes", "2 minutes", "30 seconds". */
    public static function label(float $minutes): string
    {
        $seconds = (int) round($minutes * 60);
        if ($seconds < 60) {
            return $seconds.' '.($seconds === 1 ? 'second' : 'seconds');
        }
        $whole = intdiv($seconds, 60);
        $hours = intdiv($whole, 60);
        $mins = $whole % 60;
        $parts = [];
        if ($hours > 0) {
            $parts[] = $hours.' '.($hours === 1 ? 'hour' : 'hours');
        }
        if ($mins > 0) {
            $parts[] = $mins.' '.($mins === 1 ? 'minute' : 'minutes');
        }

        return implode(' ', $parts);
    }

    /**
     * Seconds between keep-alive pings: well inside the session's own idle limit
     * (a third of it, at most 5 minutes, at least 1 minute).
     */
    public static function keepAliveSeconds(): int
    {
        $lifetime = (int) config('session.lifetime', 30) * 60;

        return max(60, min(300, intdiv(max($lifetime, 60), 3)));
    }

    /** What IdleTimeout.start() takes; null when the screen has none. */
    public static function options(string $screen): ?array
    {
        $minutes = self::minutes($screen);
        if ($minutes === null) {
            return null;
        }

        return [
            'screen' => $screen,
            'minutes' => $minutes,
            'label' => self::label($minutes),
            'warnSeconds' => max(5, (int) config('idle_timeout.warn_seconds', 60)),
            'keepAliveSeconds' => self::keepAliveSeconds(),
            'keepAliveUrl' => route('idle-timeout.keep-alive'),
            'signOutUrl' => route('idle-timeout.sign-out'),
            'loginUrl' => route('login'),
            'csrf' => csrf_token(),
        ];
    }
}
