<?php

namespace App\Services\GoogleCalendar;

/**
 * Test mode: GCAL_ONLY_EMAILS. When it lists any address, nothing from the
 * Google Calendar sync reaches anyone else: other guests are dropped before an
 * event is sent to Google, and a shared-link email to any other address is not
 * sent. Empty (the default): no restriction.
 *
 * For trying the sync on a copy of the real database, whose faculty and
 * trainee addresses are real people's.
 */
final class RecipientAllowlist
{
    /** @return list<string> lower-case addresses; empty means no restriction */
    public static function addresses(): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($e) => strtolower(trim((string) $e)),
            (array) config('gcal.only_emails', [])
        ))));
    }

    public static function active(): bool
    {
        return self::addresses() !== [];
    }

    public static function allows(?string $email): bool
    {
        $list = self::addresses();

        return $list === [] || in_array(strtolower(trim((string) $email)), $list, true);
    }

    /**
     * @param  list<string>  $emails
     * @return list<string>
     */
    public static function filter(array $emails, ?array $list = null): array
    {
        $list = $list === null ? self::addresses() : array_map(fn ($e) => strtolower(trim((string) $e)), $list);

        return $list === []
            ? $emails
            : array_values(array_filter($emails, fn ($e) => in_array(strtolower(trim((string) $e)), $list, true)));
    }
}
