<?php

namespace App\Services\GoogleCalendar;

/**
 * Test mode: GCAL_ONLY_EMAILS. When it lists anything, nothing from the
 * Google Calendar sync reaches anyone else: other guests are dropped before an
 * event is sent to Google, and a shared-link email to any other address is not
 * sent. Empty (the default): no restriction.
 *
 * Each entry is a full address (name@gmail.com) or a whole domain written
 * @yopmail.com (or *@yopmail.com), which lets every address at that domain through.
 *
 * For trying the sync on a copy of the real database, whose faculty and
 * trainee addresses are real people's.
 */
final class RecipientAllowlist
{
    /** @return list<string> lower-case addresses and "@domain" entries; empty means no restriction */
    public static function addresses(): array
    {
        return self::normalise((array) config('gcal.only_emails', []));
    }

    /**
     * On as soon as GCAL_ONLY_EMAILS holds anything, even an entry that is not a
     * valid address or domain: a typo must block everyone, never switch test mode off.
     */
    public static function active(): bool
    {
        return array_filter(array_map(fn ($e) => trim((string) $e), (array) config('gcal.only_emails', []))) !== [];
    }

    public static function allows(?string $email): bool
    {
        return ! self::active() || self::matches((string) $email, self::addresses());
    }

    /**
     * @param  list<string>  $emails
     * @return list<string>
     */
    public static function filter(array $emails, ?array $list = null): array
    {
        if ($list === null) {
            if (! self::active()) {
                return $emails;
            }
            $list = self::addresses();
        } elseif (array_filter(array_map(fn ($e) => trim((string) $e), $list)) === []) {
            return $emails;
        } else {
            $list = self::normalise($list);
        }

        return array_values(array_filter($emails, fn ($e) => self::matches((string) $e, $list)));
    }

    /** @param  list<string>  $list  normalised entries */
    private static function matches(string $email, array $list): bool
    {
        $email = strtolower(trim($email));
        $at = strrpos($email, '@');
        if ($at === false || $at === 0) {
            return false;
        }

        return in_array($email, $list, true) || in_array(substr($email, $at), $list, true);
    }

    /** @return list<string> */
    private static function normalise(array $entries): array
    {
        $out = [];
        foreach ($entries as $entry) {
            $entry = strtolower(trim((string) $entry));
            if (str_starts_with($entry, '*@')) {
                $entry = substr($entry, 1);
            }
            // "@" alone or "@." would let everything through: ignored.
            if ($entry === '' || ($entry[0] === '@' && ! preg_match('/^@[a-z0-9-]+(\.[a-z0-9-]+)+$/', $entry))) {
                continue;
            }
            $out[$entry] = true;
        }

        return array_keys($out);
    }
}
