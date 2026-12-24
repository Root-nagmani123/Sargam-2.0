<?php

namespace App\Services\ClubSociety;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reports -> Activity Participation (BRD v1.2 Feature M, Figma RP3 and RP4): how often each
 * OT takes part in Officers' Mess and Society activities, and how much in activities
 * organised by another House.
 *
 *  BR-M1  completed activities only: published, not hidden, ended. Upcoming, live and
 *         hidden ones do not count.
 *  BR-M2  an OT counts once per activity, whatever the source; an organiser (the creator or
 *         a co-organiser) counts too, as "Organiser".
 *  BR-M3  organising house = the creator's House when the activity was published
 *         (society_activity.organising_house_group_pk; the creator's House now if unset).
 *  BR-M4  another House's activity: the organising House differs from the OT's House. When
 *         either House is unknown the activity is not counted as another House's.
 *
 * The period filter reads the activity's start date, both ends included.
 */
class ActivityParticipationReport
{
    public const PER_PAGE = 50;

    public const HOW = [
        'ORGANISER'        => 'Organiser',
        'JOIN_REQUEST'     => 'Request approved',
        'AUTO_JOINED'      => 'Auto-join',
        'ON_THE_SPOT'      => 'Added on the spot',
        'ADDED_BY_CREATOR' => 'Added by the organiser',
    ];

    /**
     * RP3: the cards and one row per OT who took part.
     *
     * @param  array{house?:?int, body?:?int, from?:?Carbon, to?:?Carbon, other?:bool}  $f
     */
    public static function summary(int $coursePk, array $f = []): object
    {
        $acts   = self::activities($coursePk, $f['body'] ?? null, $f['from'] ?? null, $f['to'] ?? null);
        $parts  = self::participations($acts);
        $houses = self::otHouses($coursePk);
        $house  = $f['house'] ?? null;

        if ($house) {
            $parts = $parts->filter(fn ($p) => ($houses[$p->student]->pk ?? null) === $house)->values();
        }

        $people = NominationService::students($parts->pluck('student')->unique()->values()->all());
        $rows = $parts->groupBy('student')->map(function ($mine, $studentPk) use ($acts, $houses, $people) {
            $studentPk = (int) $studentPk;
            $h       = $houses[$studentPk] ?? null;
            $other   = $mine->filter(fn ($p) => self::isOther($acts[$p->activity], $h));
            $p       = $people[$studentPk] ?? null;

            return (object) [
                'pk'        => $studentPk,
                'name'      => $p->name ?? '',
                'code'      => $p->code ?? '',
                'photo'     => $p->photo ?? null,
                'gender'    => ['F' => 'Female', 'M' => 'Male'][$p->gender ?? ''] ?? '—',
                'house'     => $h->name ?? '—',
                'houseOrder' => $h->order ?? PHP_INT_MAX,
                'joined'    => $mine->count(),
                'own'       => $mine->count() - $other->count(),
                'other'     => $other->count(),
                // "Nanda Devi 2 · Namcha Barwa 1"
                'otherBy'   => self::tally($other->map(fn ($p) => $acts[$p->activity]->house ?? '—')),
                // "Social Service 4 · Officers' Mess 1"
                'bodies'    => self::tally($mine->map(fn ($p) => $acts[$p->activity]->body)),
            ];
        });

        if (! empty($f['other'])) {
            $rows = $rows->filter(fn ($r) => $r->other > 0);
        }
        $rows = $rows->sort(fn ($a, $b) => [$a->houseOrder, $a->name] <=> [$b->houseOrder, $b->name])->values();

        $total     = self::courseOts($coursePk, $house);
        $otherAll  = $parts->filter(fn ($p) => self::isOther($acts[$p->activity], $houses[$p->student] ?? null))->count();
        $first     = $acts->min(fn ($a) => $a->start?->timestamp);

        return (object) [
            'cards' => (object) [
                'activities'     => $acts->count(),
                'since'          => $first ? Carbon::createFromTimestamp($first, 'Asia/Kolkata') : null,
                'ots'            => $parts->pluck('student')->unique()->count(),
                'totalOts'       => $total,
                'participations' => $parts->count(),
                'other'          => $otherAll,
                'otherPct'       => $parts->count() ? (int) round(100 * $otherAll / $parts->count()) : 0,
            ],
            'rows' => $rows,
        ];
    }

    /**
     * RP4: the completed activities one OT took part in.
     *
     * @param  array{orgHouse?:?int, body?:?int, from?:?Carbon, to?:?Carbon, other?:bool}  $f
     */
    public static function forOt(int $coursePk, int $studentPk, array $f = []): ?object
    {
        $person = NominationService::students([$studentPk])->first();
        if (! $person) {
            return null;
        }
        $houses = self::otHouses($coursePk);
        $h      = $houses[$studentPk] ?? null;

        // The stat tiles count every completed activity of the OT; the filters narrow the list.
        $all   = self::activities($coursePk, null, null, null);
        $mine  = self::participations($all)->where('student', $studentPk)->values();
        $count = fn ($c) => $c->filter(fn ($p) => self::isOther($all[$p->activity], $h))->count();

        $list = $mine->filter(function ($p) use ($all, $f, $h) {
            $a = $all[$p->activity];

            return (empty($f['orgHouse']) || $a->housePk === $f['orgHouse'])
                && (empty($f['body']) || $a->bodyPk === $f['body'])
                && (empty($f['from']) || ($a->start && $a->start->gte($f['from']->copy()->startOfDay())))
                && (empty($f['to']) || ($a->start && $a->start->lte($f['to']->copy()->endOfDay())))
                && (empty($f['other']) || self::isOther($a, $h));
        });

        $organisers = self::creators($all->only($list->pluck('activity')->all()));
        $rows = $list->map(function ($p) use ($all, $h, $organisers) {
            $a = $all[$p->activity];

            return (object) [
                'activityPk' => $a->pk,
                'title'      => $a->title,
                'joinedAt'   => $p->at,
                'start'      => $a->start,
                'venue'      => $a->venue,
                'body'       => $a->body,
                'organiser'  => $organisers[$a->pk] ?? null,
                'orgHouse'   => $a->house ?? '—',
                'otHouse'    => $h->name ?? '—',
                'how'        => self::HOW[$p->how] ?? $p->how,
                'other'      => self::isOther($a, $h),
            ];
        })->sortBy(fn ($r) => $r->start?->timestamp ?? 0)->values();

        return (object) [
            'person' => $person,
            'gender' => ['F' => 'Female', 'M' => 'Male'][$person->gender ?? ''] ?? '—',
            'house'  => $h->name ?? null,
            'posts'  => self::posts($coursePk, $studentPk),
            'stats'  => (object) [
                'joined' => $mine->count(),
                'own'    => $mine->count() - $count($mine),
                'other'  => $count($mine),
                'bodies' => $mine->map(fn ($p) => $all[$p->activity]->bodyPk)->unique()->count(),
            ],
            'rows'   => $rows,
        ];
    }

    // ------------------------------------------------------------------ building blocks

    /**
     * BR-M1: completed activities of the course, keyed by pk.
     *
     * @return Collection<int, object>
     */
    public static function activities(int $coursePk, ?int $bodyPk, ?Carbon $from, ?Carbon $to): Collection
    {
        $now  = NominationService::now()->format('Y-m-d H:i:s');
        $rows = DB::table('society_activity as a')
            ->join('election_body as b', 'b.pk', '=', 'a.election_body_pk')
            ->leftJoin('group_type_master_course_master_map as g', 'g.pk', '=', 'a.organising_house_group_pk')
            ->where('a.course_master_pk', $coursePk)
            ->where('a.status', 'PUBLISHED')
            ->whereNull('a.hidden_at')
            ->whereNotNull('a.end_at')
            ->where('a.end_at', '<=', $now)
            ->when($bodyPk, fn ($q) => $q->where('a.election_body_pk', $bodyPk))
            ->when($from, fn ($q) => $q->where('a.start_at', '>=', $from->copy()->startOfDay()->format('Y-m-d H:i:s')))
            ->when($to, fn ($q) => $q->where('a.start_at', '<=', $to->copy()->endOfDay()->format('Y-m-d H:i:s')))
            ->get(['a.pk', 'a.title', 'a.start_at', 'a.venue', 'a.election_body_pk', 'b.name as body', 'a.created_by_student_pk',
                'a.organising_house_group_pk', 'g.group_name as house', 'a.published_at']);

        // BR-M3 fallback for an activity published before the House was recorded.
        $houses = self::otHouses($coursePk);

        return $rows->mapWithKeys(function ($r) use ($houses) {
            $housePk = $r->organising_house_group_pk ? (int) $r->organising_house_group_pk : ($houses[(int) $r->created_by_student_pk]->pk ?? null);
            $house   = $r->organising_house_group_pk ? $r->house : ($houses[(int) $r->created_by_student_pk]->name ?? null);

            return [(int) $r->pk => (object) [
                'pk'        => (int) $r->pk,
                'title'     => (string) $r->title,
                'start'     => $r->start_at ? NominationService::at($r->start_at) : null,
                'venue'     => (string) $r->venue,
                'bodyPk'    => (int) $r->election_body_pk,
                'body'      => (string) $r->body,
                'creator'   => (int) $r->created_by_student_pk,
                'housePk'   => $housePk,
                'house'     => $house,
                'published' => $r->published_at ? NominationService::at($r->published_at) : null,
            ]];
        });
    }

    /**
     * BR-M2: one row per OT and activity — organiser first, else the participant source.
     *
     * @return Collection<int, object{activity:int, student:int, how:string, at:?Carbon}>
     */
    public static function participations(Collection $acts): Collection
    {
        $pks = $acts->keys()->all();
        if (! $pks) {
            return collect();
        }

        $out = [];
        foreach ($acts as $a) {
            $out["{$a->pk}:{$a->creator}"] = (object) ['activity' => $a->pk, 'student' => $a->creator, 'how' => 'ORGANISER', 'at' => $a->published];
        }
        foreach (DB::table('society_activity_organiser')->whereIn('society_activity_pk', $pks)->get(['society_activity_pk', 'student_pk']) as $o) {
            $out["{$o->society_activity_pk}:{$o->student_pk}"] ??= (object) [
                'activity' => (int) $o->society_activity_pk, 'student' => (int) $o->student_pk, 'how' => 'ORGANISER', 'at' => $acts[(int) $o->society_activity_pk]->published,
            ];
        }
        $participants = DB::table('society_activity_participant')->whereIn('society_activity_pk', $pks)->whereNull('removed_at')
            ->orderBy('added_at')->get(['society_activity_pk', 'student_pk', 'source', 'added_at']);
        foreach ($participants as $p) {
            $out["{$p->society_activity_pk}:{$p->student_pk}"] ??= (object) [
                'activity' => (int) $p->society_activity_pk, 'student' => (int) $p->student_pk, 'how' => (string) $p->source,
                'at' => $p->added_at ? NominationService::at($p->added_at) : null,
            ];
        }

        return collect(array_values($out))->filter(fn ($p) => $p->student > 0)->values();
    }

    /** @return array<int, object{pk:int, name:string, order:int}> student pk => House in the course */
    public static function otHouses(int $coursePk): array
    {
        $order = ElectionSetupService::houseGroups($coursePk)->values()->mapWithKeys(fn ($h, $i) => [(int) $h->pk => $i])->all();

        return DB::table('student_course_group_map as m')
            ->join('group_type_master_course_master_map as g', 'g.pk', '=', 'm.group_type_master_course_master_map_pk')
            ->join('course_group_type_master as t', 't.pk', '=', 'g.type_name')
            ->where('g.course_name', $coursePk)->where('m.active_inactive', 1)
            ->whereRaw('LOWER(t.type_name) LIKE ?', ['%house%'])
            ->get(['m.student_master_pk', 'g.pk', 'g.group_name'])
            ->mapWithKeys(fn ($r) => [(int) $r->student_master_pk => (object) [
                'pk' => (int) $r->pk, 'name' => (string) $r->group_name, 'order' => $order[(int) $r->pk] ?? PHP_INT_MAX,
            ]])->all();
    }

    /** OTs of the course (or of one House), for "of N OTs in the course". */
    private static function courseOts(int $coursePk, ?int $housePk): int
    {
        return $housePk
            ? NominationService::houseMembers($housePk)->count()
            : OfficeBearerChangeService::courseOts($coursePk)->count();
    }

    private static function isOther(object $activity, ?object $otHouse): bool
    {
        return $activity->housePk && $otHouse && $activity->housePk !== $otHouse->pk;
    }

    /** "Nanda Devi 2 · Namcha Barwa 1", most first. */
    private static function tally(Collection $names): string
    {
        return $names->countBy()->sortDesc()->map(fn ($n, $name) => "{$name} {$n}")->join(' · ');
    }

    /** @return array<int, object> activity pk => the creator: name, photo and post in the body */
    private static function creators(Collection $acts): array
    {
        $people = NominationService::students($acts->pluck('creator')->unique()->values()->all());
        $posts  = DB::table('office_bearer_assignment as a')
            ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->join('election_body as b', 'b.pk', '=', 'r.election_body_pk')
            ->where('a.person_type', 'OT')->whereIn('a.student_pk', $acts->pluck('creator')->unique()->values()->all())
            ->whereIn('r.election_body_pk', $acts->pluck('bodyPk')->unique()->values()->all())
            ->orderByRaw("CASE a.status WHEN 'ACTIVE' THEN 0 ELSE 1 END")
            ->get(['a.student_pk', 'r.election_body_pk', 'r.title']);

        return $acts->mapWithKeys(function ($a) use ($people, $posts) {
            $p    = $people[$a->creator] ?? null;
            $post = $posts->first(fn ($r) => (int) $r->student_pk === $a->creator && (int) $r->election_body_pk === $a->bodyPk);

            return [$a->pk => $p ? (object) [
                'name' => $p->name, 'photo' => $p->photo,
                'position' => ($post->title ?? 'Office bearer') . ', ' . $a->body,
            ] : null];
        })->all();
    }

    /** M-10: the posts the OT holds now ("Steward, Kangchenjunga House"). */
    private static function posts(int $coursePk, int $studentPk): array
    {
        return DB::table('office_bearer_assignment as a')
            ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->join('election_body as b', 'b.pk', '=', 'r.election_body_pk')
            ->where('a.course_master_pk', $coursePk)->where('a.student_pk', $studentPk)->where('a.person_type', 'OT')->where('a.status', 'ACTIVE')
            ->orderBy('b.display_order')
            ->get(['r.title', 'b.name', 'b.kind'])
            ->map(fn ($r) => $r->title . ', ' . $r->name . ($r->kind === 'HOUSE' ? ' House' : ''))
            ->all();
    }
}
