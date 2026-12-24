<?php

namespace App\Services\GoogleCalendar;

use App\Models\GcalEventLink;
use App\Models\GcalShareLog;
use Carbon\CarbonImmutable;

/**
 * Makes each session's Google event match its SessionPlan, and records every
 * outcome in gcal_share_logs (one row per guest address, so "was X sent this
 * session?" has a direct answer).
 *
 *   sync    create the event, or update it when what guests see has changed;
 *           an unchanged session costs no Google call and sends nobody an email.
 *           No guest with an address: the event is cancelled (or never made).
 *   cancel  delete the event, which Google turns into a cancellation for guests.
 *   skip    leave Google as it is; logged once per new reason.
 *
 * Failures: a retryable one (rate limit, Google outage, network) is rethrown
 * after being noted on the link, so the queue job retries it. Any other is
 * recorded as failed and the remaining sessions carry on.
 */
class TimetableSyncService
{
    public const TRIGGER_EDIT = 'edit';
    public const TRIGGER_WEEKLY = 'weekly';
    public const TRIGGER_RECONCILE = 'reconcile';
    public const TRIGGER_MANUAL = 'manual';
    public const TRIGGER_RETRY = 'retry';

    public function __construct(
        private readonly SessionPayloadBuilder $builder,
        private readonly GoogleCalendarGateway $gateway,
        private readonly string $calendarId,
        private readonly bool $enabled,
    ) {
    }

    /**
     * @param  iterable<int>  $timetablePks
     * @return array<string, int>  outcome => count
     *
     * @throws GoogleCalendarException when a retryable failure stops the batch
     */
    public function syncSessions(iterable $timetablePks, string $trigger, ?int $userId = null): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'cancelled' => 0, 'skipped' => 0, 'failed' => 0];

        if (! $this->enabled) {
            return $counts;
        }

        foreach ($this->builder->plansFor($timetablePks) as $plan) {
            $link = GcalEventLink::firstOrNew(['timetable_pk' => $plan->timetablePk]);

            try {
                $outcome = match ($plan->action) {
                    SessionPlan::SYNC => $this->sync($plan, $link, $trigger, $userId),
                    SessionPlan::CANCEL => $this->cancel($link, (string) $plan->reason, $trigger, $userId),
                    default => $this->skip($plan, $link, $trigger, $userId),
                };
            } catch (GoogleCalendarException $e) {
                $link->attempts = (int) $link->attempts + 1;
                $link->last_error = $e->getMessage();

                if ($e->retryable) {
                    $link->google_calendar_id ??= $this->calendarId;
                    $link->save();
                    throw $e;
                }

                $this->fail($link, $plan, $e, $trigger, $userId);
                $outcome = 'failed';
            }

            $counts[$outcome]++;
        }

        return $counts;
    }

    private function sync(SessionPlan $plan, GcalEventLink $link, string $trigger, ?int $userId): string
    {
        $payload = $plan->payload;

        if ($payload->attendees === []) {
            return $this->hasLiveEvent($link)
                ? $this->cancel($link, 'No guest with an email address.', $trigger, $userId)
                : $this->skip(SessionPlan::skip($plan->timetablePk, 'No guest with an email address.'), $link, $trigger, $userId);
        }

        $previousGuests = (array) ($link->attendee_emails ?? []);

        if ($this->hasLiveEvent($link)
            && $link->status === GcalEventLink::STATUS_SYNCED
            && $link->payload_hash === $payload->contentHash()
            && $link->attendees_hash === $payload->attendeesHash()) {
            return 'unchanged';
        }

        $action = 'update';
        if ($this->hasLiveEvent($link)) {
            try {
                $this->gateway->updateEvent($link->google_event_id, $payload);
            } catch (GoogleCalendarException $e) {
                if (! $e->isGone()) {
                    throw $e;
                }
                // Deleted on Google by hand: make it again.
                $link->google_event_id = $this->gateway->insertEvent($payload);
                $action = 'create';
                $previousGuests = [];
            }
        } else {
            $link->google_event_id = $this->gateway->insertEvent($payload);
            $action = 'create';
            $previousGuests = [];
        }

        $link->fill([
            'google_calendar_id' => $this->calendarId,
            'payload_hash' => $payload->contentHash(),
            'attendees_hash' => $payload->attendeesHash(),
            'attendee_emails' => $payload->attendees,
            'status' => GcalEventLink::STATUS_SYNCED,
            'attempts' => 0,
            'last_error' => null,
            'last_synced_at' => now(),
        ])->save();

        $week = $this->weekStart($payload);
        foreach ($payload->attendees as $email) {
            $this->log($link, $action, GcalShareLog::STATUS_SUCCESS, $trigger, $userId, $email, null, $week);
        }
        foreach (array_diff($previousGuests, $payload->attendees) as $removed) {
            $this->log($link, 'cancel', GcalShareLog::STATUS_SUCCESS, $trigger, $userId, $removed, 'No longer a guest of this session.', $week);
        }

        return $action === 'create' ? 'created' : 'updated';
    }

    private function cancel(GcalEventLink $link, string $reason, string $trigger, ?int $userId): string
    {
        if (! $this->hasLiveEvent($link)) {
            if ($link->exists && $link->status !== GcalEventLink::STATUS_CANCELLED) {
                $link->fill(['status' => GcalEventLink::STATUS_CANCELLED, 'last_error' => $reason])->save();
            }

            return 'skipped';
        }

        $this->gateway->deleteEvent($link->google_event_id);

        $guests = (array) ($link->attendee_emails ?? []);
        $link->fill([
            'status' => GcalEventLink::STATUS_CANCELLED,
            'payload_hash' => null,
            'attendees_hash' => null,
            'attempts' => 0,
            'last_error' => $reason,
            'last_synced_at' => now(),
        ])->save();

        foreach ($guests ?: [null] as $email) {
            $this->log($link, 'cancel', GcalShareLog::STATUS_SUCCESS, $trigger, $userId, $email, $reason);
        }

        return 'cancelled';
    }

    private function skip(SessionPlan $plan, GcalEventLink $link, string $trigger, ?int $userId): string
    {
        if ($plan->quiet) {
            return 'skipped';
        }

        // Log a skip once, not on every nightly pass.
        if (! ($link->exists && $link->status === GcalEventLink::STATUS_SKIPPED && $link->last_error === $plan->reason)) {
            $link->google_calendar_id ??= $this->calendarId;
            $link->fill(['status' => GcalEventLink::STATUS_SKIPPED, 'last_error' => $plan->reason])->save();
            $this->log($link, 'share', GcalShareLog::STATUS_SKIPPED, $trigger, $userId, null, $plan->reason);
        }

        return 'skipped';
    }

    private function fail(GcalEventLink $link, SessionPlan $plan, GoogleCalendarException $e, string $trigger, ?int $userId): void
    {
        $link->google_calendar_id ??= $this->calendarId;
        $link->status = GcalEventLink::STATUS_FAILED;
        $link->save();

        $action = match (true) {
            $plan->action === SessionPlan::CANCEL => 'cancel',
            $this->hasLiveEvent($link) => 'update',
            default => 'create',
        };
        $guests = $plan->payload?->attendees ?? (array) ($link->attendee_emails ?? []);
        foreach ($guests ?: [null] as $email) {
            $this->log($link, $action, GcalShareLog::STATUS_FAILED, $trigger, $userId, $email, $e->getMessage(), $plan->payload ? $this->weekStart($plan->payload) : null, $e->httpStatus);
        }
    }

    /**
     * Mark a session failed after the queue gave up retrying it.
     */
    public function recordGaveUp(int $timetablePk, string $message, string $trigger): void
    {
        $link = GcalEventLink::firstOrNew(['timetable_pk' => $timetablePk]);
        $link->google_calendar_id ??= $this->calendarId;
        $link->fill(['status' => GcalEventLink::STATUS_FAILED, 'last_error' => $message])->save();

        $this->log($link, 'share', GcalShareLog::STATUS_FAILED, $trigger, null, null, $message);
    }

    /** The link points at an event that exists on the configured calendar. */
    private function hasLiveEvent(GcalEventLink $link): bool
    {
        return $link->exists
            && $link->google_event_id
            && $link->google_calendar_id === $this->calendarId
            && $link->status !== GcalEventLink::STATUS_CANCELLED;
    }

    private function weekStart(CalendarEventPayload $payload): string
    {
        return CarbonImmutable::instance($payload->start)->startOfWeek(CarbonImmutable::MONDAY)->toDateString();
    }

    private function log(
        GcalEventLink $link,
        string $action,
        string $status,
        string $trigger,
        ?int $userId,
        ?string $email,
        ?string $message = null,
        ?string $weekStart = null,
        ?int $httpStatus = null,
    ): void {
        GcalShareLog::create([
            'timetable_pk' => $link->timetable_pk,
            'email' => $email,
            'action' => $action,
            'status' => $status,
            'trigger' => $trigger,
            'google_event_id' => $link->google_event_id,
            'http_status' => $httpStatus,
            'error_message' => $message !== null ? mb_substr($message, 0, 2000) : null,
            'week_start' => $weekStart,
            'created_by' => $userId,
        ]);
    }
}
