<?php

namespace App\Support;

/**
 * Screen inactivity time: minutes per screen from config('idle_timeout.screens').
 * A screen opts in with @include('partials.idle_timeout', ['screen' => '<key>']), which hands
 * options() to IdleTimeout.start() (public/js/idle-timeout.js).
 */
class IdleTimeout
{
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
