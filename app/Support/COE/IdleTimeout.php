<?php

namespace App\Support\COE;

/**
 * Inactivity screen-out for a screen: its minutes come from config('coe.idle_timeout.screens').
 * A screen opts in with @include('admin.coe.partials.idle_timeout', ['screen' => '<key>']),
 * which hands options() to CoeIdleTimeout.start() (public/js/coe-idle-timeout.js).
 */
class IdleTimeout
{
    /** Minutes of inactivity before the screen-out; null when the screen has none. */
    public static function minutes(string $screen): ?float
    {
        $minutes = config('coe.idle_timeout.screens.'.$screen);

        return is_numeric($minutes) && (float) $minutes > 0 ? (float) $minutes : null;
    }

    public static function enabled(string $screen): bool
    {
        return self::minutes($screen) !== null;
    }

    /** "2 minutes", "1 minute", "30 seconds": for the warning and the sign-in page message. */
    public static function label(float $minutes): string
    {
        if ($minutes < 1) {
            $seconds = (int) round($minutes * 60);

            return $seconds.' '.($seconds === 1 ? 'second' : 'seconds');
        }
        $shown = rtrim(rtrim(number_format($minutes, 1, '.', ''), '0'), '.');

        return $shown.' '.($shown === '1' ? 'minute' : 'minutes');
    }

    /** What CoeIdleTimeout.start() takes; null when the screen has no screen-out. */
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
            'warnSeconds' => max(5, (int) config('coe.idle_timeout.warn_seconds', 30)),
            'signOutUrl' => route('admin.coe.idle-timeout.sign-out'),
            'loginUrl' => route('login'),
            'csrf' => csrf_token(),
        ];
    }
}
