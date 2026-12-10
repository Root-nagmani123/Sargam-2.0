<?php

namespace App\Services\ClubSociety;

use App\Services\NotificationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * House meeting schedule (Figma "Publish Randomisation Schedule"): the venue, date and
 * time of each House's meeting, at which its Stage 1 draw is run.
 *
 *  - The Super Admin saves the schedule as a draft, House by House.
 *  - Publishing sends it through Sargam (bell) to every OT of the House and to its
 *    DN/ADN. A published schedule is locked: to change it, cancel it (everyone told)
 *    and publish again.
 *  - A House whose Stage 1 has been run is done; its schedule is no longer changed.
 *  - The meeting is after nominations close (Election Rules).
 *
 * The Run Stage 1 form starts from the published venue, date and time.
 */
class MeetingScheduleService
{
    public const MODULE       = 'ElectionSchedule';      // OT bell -> Nominations
    public const MODULE_STAFF = 'ElectionScheduleStaff'; // DN/ADN bell -> House Nominations

    public const DRAFT     = 'DRAFT';
    public const PUBLISHED = 'PUBLISHED';

    // ------------------------------------------------------------------ reads

    /**
     * One row per House of the course, in House order.
     *
     * @return Collection<int, object>
     */
    public static function rows(int $coursePk): Collection
    {
        $saved  = self::table()->where('course_master_pk', $coursePk)->get()->keyBy(fn ($r) => (int) $r->house_group_pk);
        $venues = DB::table('election_body')->where('course_master_pk', $coursePk)->whereNotNull('house_group_pk')
            ->pluck('meeting_venue', 'house_group_pk');
        $run    = DB::table('election_draw_run')->where('course_master_pk', $coursePk)->where('stage', DrawService::STAGE1)
            ->pluck('pk', 'house_group_pk');

        return ElectionSetupService::houseGroups($coursePk)->map(function ($h) use ($saved, $venues, $run) {
            $pk = (int) $h->pk;
            $s  = $saved[$pk] ?? null;

            return (object) [
                'housePk'     => $pk,
                'house'       => (string) $h->group_name,
                'venue'       => $s->venue ?? ($venues[$pk] ?? null),
                'date'        => $s ? substr((string) $s->meeting_date, 0, 10) : null,
                'start'       => $s ? substr((string) $s->start_time, 0, 5) : null,
                'end'         => $s ? substr((string) $s->end_time, 0, 5) : null,
                'status'      => $s->status ?? null,
                'publishedAt' => ($s && $s->published_at) ? NominationService::at($s->published_at) : null,
                'stage1Run'   => isset($run[$pk]),
                // Draft (or not yet set) and no draw yet: the Super Admin may edit it.
                'editable'    => ! isset($run[$pk]) && ($s->status ?? null) !== self::PUBLISHED,
            ];
        })->values();
    }

    /** The published meeting of one House, or null. */
    public static function published(int $coursePk, int $housePk): ?object
    {
        return self::rows($coursePk)->first(fn ($r) => $r->housePk === $housePk && $r->status === self::PUBLISHED);
    }

    /** "Draft", "Published", "Partly published" or "Not set", for the course as a whole. */
    public static function summary(int $coursePk): string
    {
        $rows = self::rows($coursePk);
        $published = $rows->where('status', self::PUBLISHED)->count();

        return match (true) {
            $rows->isEmpty() || $rows->whereNotNull('status')->isEmpty() => 'Not set',
            $published === $rows->count()                                 => 'Published',
            $published > 0                                                => 'Partly published',
            default                                                       => 'Draft',
        };
    }

    // ------------------------------------------------------------------ writes

    /**
     * Save the draft of the Houses still open to change. A House left wholly blank has no
     * draft; one filled in part is refused.
     *
     * @param  array<int|string, array{venue?:?string, date?:?string, start?:?string, end?:?string}>  $input  by House pk
     */
    public static function save(int $coursePk, array $input, ?int $userPk): int
    {
        $rule   = ElectionSetupService::rule($coursePk) ?? self::fail('course', 'Set up Election Rules for this course first.');
        $close  = $rule->nomination_close_at ? NominationService::at($rule->nomination_close_at) : null;
        $errors = [];
        $saved  = 0;

        DB::transaction(function () use ($coursePk, $input, $userPk, $close, &$errors, &$saved) {
            $rows = self::rows($coursePk)->keyBy('housePk');
            self::table()->where('course_master_pk', $coursePk)->lockForUpdate()->get();

            foreach ($input as $housePk => $v) {
                $housePk = (int) $housePk;
                $row = $rows[$housePk] ?? null;
                if (! $row) {
                    $errors["schedule.{$housePk}.venue"] = 'Choose a House of this course.';
                    continue;
                }
                if (! $row->editable) {
                    continue; // published or already drawn: left as it is
                }

                $venue = trim((string) ($v['venue'] ?? ''));
                $date  = trim((string) ($v['date'] ?? ''));
                $start = trim((string) ($v['start'] ?? ''));
                $end   = trim((string) ($v['end'] ?? ''));

                if ($venue === '' && $date === '' && $start === '' && $end === '') {
                    self::table()->where('course_master_pk', $coursePk)->where('house_group_pk', $housePk)->delete();
                    continue;
                }

                $key = "schedule.{$housePk}";
                if ($venue === '') {
                    $errors["{$key}.venue"] = "{$row->house}: enter the meeting venue.";
                } elseif (mb_strlen($venue) > 255) {
                    $errors["{$key}.venue"] = "{$row->house}: the venue can be at most 255 characters.";
                }
                $day = self::date($date);
                if (! $day) {
                    $errors["{$key}.date"] = "{$row->house}: enter the meeting date.";
                }
                if (! self::time($start)) {
                    $errors["{$key}.start"] = "{$row->house}: enter the start time.";
                }
                if (! self::time($end)) {
                    $errors["{$key}.end"] = "{$row->house}: enter the end time.";
                } elseif (self::time($start) && $end <= $start) {
                    $errors["{$key}.end"] = "{$row->house}: the end time must be after the start time.";
                }
                if ($day && self::time($start) && $close && ! Carbon::parse("{$date} {$start}", 'Asia/Kolkata')->gt($close)) {
                    $errors["{$key}.date"] = "{$row->house}: the meeting must be after nominations close ({$close->format('d/m/Y, h:i A')}).";
                }
                if (array_filter(array_keys($errors), fn ($k) => str_starts_with($k, $key . '.'))) {
                    continue;
                }

                self::table()->updateOrInsert(
                    ['course_master_pk' => $coursePk, 'house_group_pk' => $housePk],
                    ['venue' => $venue, 'meeting_date' => $date, 'start_time' => $start . ':00', 'end_time' => $end . ':00',
                        'status' => self::DRAFT, 'updated_by' => $userPk]
                );
                $saved++;
            }

            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
        });

        return $saved;
    }

    /**
     * Publish every House's draft, and tell its OTs and DN/ADN.
     *
     * @return Collection<int, object> the Houses published
     */
    public static function publish(int $coursePk, ?int $userPk): Collection
    {
        $now = NominationService::now();

        $published = DB::transaction(function () use ($coursePk, $userPk, $now) {
            self::table()->where('course_master_pk', $coursePk)->lockForUpdate()->get();
            $drafts = self::rows($coursePk)->filter(fn ($r) => $r->status === self::DRAFT && ! $r->stage1Run)->values();
            if ($drafts->isEmpty()) {
                self::fail('schedule', 'There is no draft schedule to publish. Enter the venue, date and time of a House meeting first.');
            }
            foreach ($drafts as $r) {
                if (! Carbon::parse("{$r->date} {$r->start}", 'Asia/Kolkata')->gt($now)) {
                    self::fail('schedule', "{$r->house}: the meeting time has passed. Change it before publishing.");
                }
            }

            self::table()->where('course_master_pk', $coursePk)->whereIn('house_group_pk', $drafts->pluck('housePk')->all())
                ->update(['status' => self::PUBLISHED, 'published_at' => $now->format('Y-m-d H:i:s'), 'published_by' => $userPk]);

            return $drafts;
        });

        $course = NominationBoard::courseLabel($coursePk);
        foreach ($published as $r) {
            self::notify($coursePk, $r->housePk,
                'House meeting scheduled',
                "{$r->house} House meeting to select office bearers, {$course}: " . self::when($r) . " at {$r->venue}. The randomisation is run at the meeting.");
        }

        return $published;
    }

    /** Cancel a House's published meeting (back to draft), and tell its OTs and DN/ADN. */
    public static function cancel(int $coursePk, int $housePk, ?int $userPk): object
    {
        $row = DB::transaction(function () use ($coursePk, $housePk, $userPk) {
            self::table()->where('course_master_pk', $coursePk)->where('house_group_pk', $housePk)->lockForUpdate()->first();
            $row = self::rows($coursePk)->firstWhere('housePk', $housePk);
            if (! $row || $row->status !== self::PUBLISHED) {
                self::fail('schedule', 'Only a published schedule can be cancelled.');
            }
            if ($row->stage1Run) {
                self::fail('schedule', "{$row->house}: Stage 1 has been run; its meeting cannot be cancelled.");
            }

            self::table()->where('course_master_pk', $coursePk)->where('house_group_pk', $housePk)->update([
                'status' => self::DRAFT, 'published_at' => null, 'published_by' => null,
                'cancelled_at' => NominationService::now()->format('Y-m-d H:i:s'), 'updated_by' => $userPk,
            ]);

            return $row;
        });

        self::notify($coursePk, $housePk,
            'House meeting cancelled',
            "The {$row->house} House meeting on " . self::when($row) . " at {$row->venue} is cancelled. A new schedule will be sent.");

        return $row;
    }

    // ------------------------------------------------------------------ helpers

    /** "17/12/2026, 06:30 PM – 07:00 PM" */
    public static function when(object $r): string
    {
        $start = Carbon::parse("{$r->date} {$r->start}", 'Asia/Kolkata');
        $end   = Carbon::parse("{$r->date} {$r->end}", 'Asia/Kolkata');

        return $start->format('d/m/Y, h:i A') . ' – ' . $end->format('h:i A');
    }

    /** Bell to the House's OTs (student pk) and its DN/ADN (employee pk). Never undoes the change. */
    private static function notify(int $coursePk, int $housePk, string $title, string $message): void
    {
        try {
            $bells = app(NotificationService::class);
            foreach (NominationService::houseMembers($housePk)->keys() as $studentPk) {
                $bells->create((int) $studentPk, NominationNotifier::TYPE, self::MODULE, $coursePk, $title, $message);
            }
            foreach (DrawService::houseNominees($coursePk, $housePk) as $e) {
                $bells->create((int) $e->pk, NominationNotifier::TYPE, self::MODULE_STAFF, $coursePk, $title, $message);
            }
        } catch (\Throwable $e) {
            Log::warning('club_society.schedule_bell_failed', ['course' => $coursePk, 'house' => $housePk, 'error' => class_basename($e)]);
        }
    }

    private static function date(string $v): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4)) ? $v : null;
    }

    private static function time(string $v): ?string
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : null;
    }

    private static function table()
    {
        return DB::table('election_meeting_schedule');
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
