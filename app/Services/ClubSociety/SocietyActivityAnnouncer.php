<?php

namespace App\Services\ClubSociety;

use App\Services\NotificationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * BRD v1.2 §15 "Activity published": every OT of the course gets a bell, "New activity by
 * <body>: <title>.", in-app only. The creator and the co-organisers are not told.
 *
 * With club_society.activity_digest on, nothing goes at publish: once a day
 * (club-society:activity-digest) each OT gets one bell for everything published since,
 * so a busy day is one bell, not one per activity.
 *
 * society_activity.announced_at marks an activity as told, so each is announced once, and
 * an activity hidden by the Super Admin before the digest is never announced.
 */
class SocietyActivityAnnouncer
{
    /** One new activity: opens it. */
    public const MODULE_NEW = 'SocietyActivityNew';

    /** Several in a digest: opens Explore Activities. */
    public const MODULE_LIST = 'SocietyActivities';

    public static function digestOn(): bool
    {
        return (bool) config('club_society.activity_digest', false);
    }

    /** Right after an activity is published. Never throws. */
    public static function published(int $activityPk): void
    {
        if (self::digestOn()) {
            return;
        }

        try {
            $a = self::claim([$activityPk])->first();
            if (! $a) {
                return;
            }
            $message = self::line($a);
            $who = self::audience((int) $a->course_master_pk)->diff(self::team([(int) $a->pk])[(int) $a->pk] ?? [])->values()->all();
            foreach (array_chunk($who, 500) as $chunk) {
                app(NotificationService::class)->createMultiple($chunk, NominationNotifier::TYPE, self::MODULE_NEW, (int) $a->pk, 'New activity', $message);
            }
        } catch (\Throwable $e) {
            Log::warning('club_society.activity_announce_failed', ['activity' => $activityPk, 'error' => class_basename($e)]);
        }
    }

    /**
     * The daily digest: per course, one bell per OT for the activities published and not
     * yet announced, leaving out those the OT organises. Returns the bells sent.
     */
    public static function digest(): int
    {
        $sent = 0;
        $pending = DB::table('society_activity')->where('status', 'PUBLISHED')->whereNull('announced_at')->whereNull('hidden_at')
            ->orderBy('published_at')->orderBy('pk')->pluck('pk')->map(fn ($p) => (int) $p)->all();
        if (! $pending) {
            return 0;
        }

        foreach (self::claim($pending)->groupBy('course_master_pk') as $coursePk => $activities) {
            try {
                $team = self::team($activities->pluck('pk')->map(fn ($p) => (int) $p)->all());
                $bells = [];
                foreach (self::audience((int) $coursePk) as $ot) {
                    $mine = $activities->reject(fn ($a) => in_array($ot, $team[(int) $a->pk] ?? [], true))->values();
                    if ($mine->isEmpty()) {
                        continue;
                    }
                    // OTs told of the same activities share one insert.
                    $key = $mine->pluck('pk')->implode(',');
                    $bells[$key] ??= ['activities' => $mine, 'ots' => []];
                    $bells[$key]['ots'][] = $ot;
                }
                foreach ($bells as ['activities' => $mine, 'ots' => $ots]) {
                    [$module, $ref, $title, $message] = $mine->count() === 1
                        ? [self::MODULE_NEW, (int) $mine[0]->pk, 'New activity', self::line($mine[0])]
                        : [self::MODULE_LIST, (int) $coursePk, $mine->count() . ' new activities', $mine->count() . ' new activities: ' . $mine->map(fn ($a) => self::line($a, false))->implode('; ') . '.'];
                    foreach (array_chunk($ots, 500) as $chunk) {
                        $sent += app(NotificationService::class)->createMultiple($chunk, NominationNotifier::TYPE, $module, $ref, $title, $message);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('club_society.activity_digest_failed', ['course' => $coursePk, 'error' => class_basename($e)]);
            }
        }

        return $sent;
    }

    /**
     * Mark the activities announced and return those this call marked: a published, not
     * hidden activity not yet announced. A second caller gets nothing for the same ones.
     */
    private static function claim(array $pks): Collection
    {
        $now = NominationService::now()->format('Y-m-d H:i:s');
        $mine = collect();
        foreach ($pks as $pk) {
            $done = DB::table('society_activity')->where('pk', $pk)->where('status', 'PUBLISHED')
                ->whereNull('announced_at')->whereNull('hidden_at')->update(['announced_at' => $now]);
            if ($done) {
                $mine->push($pk);
            }
        }
        if ($mine->isEmpty()) {
            return collect();
        }

        return DB::table('society_activity as a')
            ->leftJoin('election_body as b', 'b.pk', '=', 'a.election_body_pk')
            ->whereIn('a.pk', $mine->all())
            ->orderBy('a.published_at')->orderBy('a.pk')
            ->get(['a.pk', 'a.course_master_pk', 'a.title', 'a.created_by_student_pk', 'b.name as body_name', 'b.kind as body_kind']);
    }

    /** "New activity by Society for Social Service: Blood Donation Camp." */
    private static function line(object $a, bool $full = true): string
    {
        $body = SocietyActivityService::bodyLabel($a->body_name ?? null, $a->body_kind ?? null) ?: 'a society';

        return $full ? "New activity by {$body}: {$a->title}." : "\"{$a->title}\" by {$body}";
    }

    /** @return Collection<int, int> every OT of the course (a House member) */
    private static function audience(int $coursePk): Collection
    {
        return SocietyActivityService::courseStudents($coursePk, '', 0)->pluck('pk')->map(fn ($p) => (int) $p)->unique()->values();
    }

    /** @return array<int, list<int>> activity pk => its creator and co-organisers */
    private static function team(array $activityPks): array
    {
        $out = [];
        foreach (DB::table('society_activity')->whereIn('pk', $activityPks)->get(['pk', 'created_by_student_pk']) as $a) {
            $out[(int) $a->pk][] = (int) $a->created_by_student_pk;
        }
        foreach (DB::table('society_activity_organiser')->whereIn('society_activity_pk', $activityPks)->get(['society_activity_pk', 'student_pk']) as $o) {
            $out[(int) $o->society_activity_pk][] = (int) $o->student_pk;
        }

        return $out;
    }
}
