<?php

namespace App\Services\ClubSociety;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Club/ Society Election, BRD Addendum v1.1 Feature H (CR-04): Reports → Nomination
 * Summary. Read-only; no table of its own (data requirements, §8).
 *
 * Counting (H-07): a SUBMITTED election_nomination row is one nomination. Self, DN/ADN
 * and accepted OT nominations all count; a request that was declined, withdrawn or
 * expired never became a row, and a withdrawn nomination is not SUBMITTED. An OT
 * nominated for two posts counts once per post.
 *
 * Result of a nomination (H-06), from the House's Stage 1 run and what happened after:
 *   Selected        holds the seat in the Stage 1 order (HELD), or took a released seat (FILLED)
 *   Released        was selected, then kept another post (two-post choice)
 *   Not selected    in the order below the seats, or skipped for the gender rule
 *   Selected later  not selected in the draw, but appointed later as a replacement
 *   Draw not run    Stage 1 has not been run for the House yet
 * with notes for the Chief Steward and Stage 2 positions, and for a holder who was
 * replaced or removed after the order was published.
 */
class NominationReport
{
    public const PER_PAGE = 50;

    /** Courses that have Election Rules, newest first. */
    public static function courses(): Collection
    {
        return DB::table('election_rule as r')
            ->join('course_master as c', 'c.pk', '=', 'r.course_master_pk')
            ->orderByDesc('c.start_year')
            ->orderBy('c.course_name')
            ->get(['c.pk', 'c.course_name', 'c.couse_short_name'])
            ->map(fn ($c) => (object) ['pk' => (int) $c->pk, 'label' => (string) ($c->couse_short_name ?: $c->course_name)]);
    }

    /** H-02 to H-05: the cards and the House × post matrix. */
    public static function summary(int $coursePk): object
    {
        $rule   = ElectionSetupService::rule($coursePk);
        $posts  = self::posts($coursePk);
        $houses = ElectionSetupService::houseGroups($coursePk)->map(fn ($h) => (object) ['pk' => (int) $h->pk, 'name' => (string) $h->group_name])->values();
        $rows   = self::nominations($coursePk);

        $cells = [];
        foreach ($houses as $h) {
            $inHouse = $rows->where('house', $h->pk);
            $cells[$h->pk] = (object) [
                'posts' => $posts->mapWithKeys(fn ($p) => [$p->pk => $inHouse->where('post', $p->pk)->count()])->all(),
                'total' => $inHouse->count(),
                'ots'   => $inHouse->pluck('student')->unique()->count(),
            ];
        }
        $all = (object) [
            'posts' => $posts->mapWithKeys(fn ($p) => [$p->pk => $rows->where('post', $p->pk)->count()])->all(),
            'total' => $rows->count(),
            'ots'   => $rows->pluck('student')->unique()->count(),
        ];

        $perOt  = $rows->countBy('student');
        $dnAdn  = $rows->where('source', 'DN_ADN');
        $postBy = $posts->keyBy('pk');
        $houseBy = $houses->keyBy('pk');

        return (object) [
            'course'   => self::courseLabel($coursePk),
            'rule'     => $rule,
            'closeAt'  => $rule && $rule->nomination_close_at ? NominationService::at($rule->nomination_close_at) : null,
            'state'    => NominationService::windowState($rule),
            'posts'    => $posts,
            'houses'   => $houses,
            'cells'    => $cells,
            'all'      => $all,
            'cards'    => (object) [
                'total'    => $rows->count(),
                'ots'      => $perOt->count(),
                'twoPosts' => $perOt->filter(fn ($n) => $n >= 2)->count(),
                'dnAdn'    => $dnAdn->count(),
                'dnAdnWhere' => $dnAdn->count() > 0 && $dnAdn->count() <= 2
                    ? $dnAdn->map(fn ($r) => ($postBy[$r->post]->title ?? '') . ', ' . ($houseBy[$r->house]->name ?? ''))->implode('; ')
                    : null,
                'peer'     => $rows->where('source', 'PEER')->count(),
                'houses'   => $houses->count(),
                'postCount' => $posts->count(),
            ],
        ];
    }

    /**
     * H-06: the nominations behind one number. House and post are optional: both for a
     * cell, the House alone for its total, neither for "All houses".
     */
    public static function list(int $coursePk, ?int $housePk, ?int $postPk): object
    {
        $posts  = self::posts($coursePk)->keyBy('pk');
        $houses = ElectionSetupService::houseGroups($coursePk)->mapWithKeys(fn ($h) => [(int) $h->pk => (string) $h->group_name]);
        $all    = self::nominations($coursePk);

        $rows = $all
            ->when($housePk, fn ($c) => $c->where('house', $housePk))
            ->when($postPk, fn ($c) => $c->where('post', $postPk))
            ->sortBy([['submitted', 'asc'], ['pk', 'asc']])
            ->values();

        $people    = NominationService::students($rows->pluck('student')->merge($rows->pluck('byStudent'))->filter()->unique()->all());
        $employees = self::employees($rows->pluck('byEmployee')->filter()->unique()->all());
        $results   = self::results($coursePk, $rows, $posts);

        $items = $rows->map(function ($r) use ($people, $employees, $posts, $houses, $all, $results) {
            $p   = $people[$r->student] ?? null;
            $by  = $r->byStudent ? ($people[$r->byStudent] ?? null) : null;
            $res = $results[$r->pk];

            return (object) [
                'pk'       => $r->pk,
                'studentPk' => $r->student,
                'name'     => $p->name ?? '—',
                'code'     => $p->code ?? '',
                'photo'    => $p->photo ?? null,
                'gender'   => match ($p->gender ?? '') { 'F' => 'Female', 'M' => 'Male', default => '—' },
                'genderCode' => $p->gender ?? '',
                'house'    => $houses[$r->house] ?? '',
                'post'     => $posts[$r->post]->title ?? '',
                'source'   => $r->source,
                'sourceLabel' => match ($r->source) {
                    'PEER'   => 'Nominated by OT – ' . ($by ? $by->name . ($by->code ? " ({$by->code})" : '') : '—') . ', accepted',
                    'DN_ADN' => 'DN/ADN' . ($r->byEmployee && isset($employees[$r->byEmployee]) ? ' – ' . $employees[$r->byEmployee] : ''),
                    default  => 'Self',
                },
                'also'     => $all->where('student', $r->student)->where('pk', '!=', $r->pk)
                    ->map(fn ($o) => $posts[$o->post]->title ?? '')->filter()->implode(', '),
                'on'       => $r->submitted,
                'result'   => $res->label,
                'tone'     => $res->tone,
                'note'     => $res->note,
            ];
        });

        $post  = $postPk ? ($posts[$postPk] ?? null) : null;
        $house = $housePk ? ($houses[$housePk] ?? null) : null;
        $seats = $post
            ? (int) $post->seats * ($housePk ? 1 : max(1, $houses->count()))
            : (int) $posts->sum('seats') * ($housePk ? 1 : max(1, $houses->count()));

        $women = $items->where('genderCode', 'F')->count();
        $men   = $items->where('genderCode', 'M')->count();
        $rule  = ElectionSetupService::rule($coursePk);
        $min   = $post && $rule ? DrawService::stage1Minimum($rule, (object) ['gender_rule' => $post->gender_rule, 'seats_per_house' => $post->seats]) : null;

        return (object) [
            'course'   => self::courseLabel($coursePk),
            'title'    => trim(($house ? "{$house} House" : 'All houses') . ($post ? " · {$post->title}" : '')),
            'house'    => $house,
            'post'     => $post,
            'closeAt'  => $rule && $rule->nomination_close_at ? NominationService::at($rule->nomination_close_at) : null,
            'runCodes' => self::runCodes($coursePk, $housePk),
            'items'    => $items,
            'cards'    => (object) [
                'seats'       => $seats,
                'seatsWhere'  => trim(($post->title ?? 'All posts') . ', ' . ($house ? "{$house} House" : 'all houses')),
                'nominations' => $items->count(),
                'ots'         => $items->pluck('studentPk')->unique()->count(),
                'women'       => $women,
                'men'         => $men,
                'ruleNote'    => $min && $housePk ? ($women >= $min && $men >= $min ? DrawService::ruleLabel($rule) . ' can be met' : DrawService::ruleLabel($rule) . ' cannot be met yet') : null,
                'self'        => $items->where('source', 'SELF')->count(),
                'peer'        => $items->where('source', 'PEER')->count(),
                'dnAdn'       => $items->where('source', 'DN_ADN')->count(),
            ],
        ];
    }

    /** "<course short> – Nominations", for file names and titles. */
    public static function courseLabel(int $coursePk): string
    {
        $c = DB::table('course_master')->where('pk', $coursePk)->first(['course_name', 'couse_short_name']);

        return $c ? (string) ($c->couse_short_name ?: $c->course_name) : '';
    }

    public static function fileName(int $coursePk, string $suffix = ''): string
    {
        return trim('nomination-summary-' . preg_replace('/[^A-Za-z0-9-]+/', '-', self::courseLabel($coursePk)) . ($suffix !== '' ? '-' . preg_replace('/[^A-Za-z0-9-]+/', '-', $suffix) : ''), '-');
    }

    // ------------------------------------------------------------------ internals

    private static function posts(int $coursePk): Collection
    {
        return ElectionSetupService::posts($coursePk)->map(fn ($p) => (object) [
            'pk'          => (int) $p->pk,
            'title'       => (string) $p->title,
            'seats'       => (int) $p->seats_per_house,
            'feeds'       => $p->feeds_body_pk ? (int) $p->feeds_body_pk : null,
            'gender_rule' => (string) $p->gender_rule,
        ])->values();
    }

    /** SUBMITTED nominations of the course. */
    private static function nominations(int $coursePk): Collection
    {
        return DB::table('election_nomination')
            ->where('course_master_pk', $coursePk)
            ->where('status', 'SUBMITTED')
            ->get(['pk', 'election_post_pk', 'house_group_pk', 'nominee_student_pk', 'source', 'nominated_by_student_pk', 'nominated_by_employee_pk', 'submitted_at'])
            ->map(fn ($n) => (object) [
                'pk'         => (int) $n->pk,
                'post'       => (int) $n->election_post_pk,
                'house'      => (int) $n->house_group_pk,
                'student'    => (int) $n->nominee_student_pk,
                'source'     => (string) $n->source,
                'byStudent'  => $n->nominated_by_student_pk ? (int) $n->nominated_by_student_pk : null,
                'byEmployee' => $n->nominated_by_employee_pk ? (int) $n->nominated_by_employee_pk : null,
                'submitted'  => $n->submitted_at ? Carbon::parse($n->submitted_at) : null,
            ]);
    }

    /** @return array<int, string> employee pk => name */
    private static function employees(array $pks): array
    {
        if (! $pks) {
            return [];
        }

        return DB::table('employee_master')->whereIn('pk', $pks)->get(['pk', 'first_name', 'middle_name', 'last_name'])
            ->mapWithKeys(fn ($e) => [(int) $e->pk => NominationService::fullName($e)])->all();
    }

    /** Stage 1 Run IDs behind the list, for the info banner. */
    private static function runCodes(int $coursePk, ?int $housePk): array
    {
        return DB::table('election_draw_run')
            ->where('course_master_pk', $coursePk)
            ->where('stage', DrawService::STAGE1)
            ->when($housePk, fn ($q) => $q->where('house_group_pk', $housePk))
            ->orderBy('pk')
            ->pluck('run_code')->all();
    }

    /** @return array<int, object{label:string, tone:string, note:?string}> nomination pk => result */
    private static function results(int $coursePk, Collection $rows, Collection $posts): array
    {
        $runs = DB::table('election_draw_run')->where('course_master_pk', $coursePk)->get();
        $stage1 = $runs->where('stage', DrawService::STAGE1)->keyBy(fn ($r) => (int) $r->house_group_pk);
        $chief  = $runs->where('stage', DrawService::CHIEF)->keyBy(fn ($r) => (int) $r->house_group_pk);
        $stage2 = $runs->where('stage', DrawService::STAGE2)->keyBy(fn ($r) => (int) $r->election_body_pk);

        $students = $rows->pluck('student')->unique()->all();
        $ranks = $runs->isEmpty() || ! $students ? collect() : DB::table('election_draw_rank as k')
            ->leftJoin('election_responsibility as r', 'r.pk', '=', 'k.election_responsibility_pk')
            ->whereIn('k.election_draw_run_pk', $runs->pluck('pk'))
            ->whereIn('k.student_pk', $students)
            ->get(['k.election_draw_run_pk', 'k.election_post_pk', 'k.student_pk', 'k.outcome', 'k.remark', 'k.seat', 'k.seat_remark', 'r.title as position']);

        // Bodies: a post feeds its body; a House post with no body feeds the House's own.
        $houseBody = DB::table('election_body')->where('course_master_pk', $coursePk)->where('kind', 'HOUSE')
            ->pluck('pk', 'house_group_pk')->mapWithKeys(fn ($b, $h) => [(int) $h => (int) $b]);

        $assignments = ! $students ? collect() : DB::table('office_bearer_assignment as a')
            ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->where('a.course_master_pk', $coursePk)
            ->where('a.person_type', 'OT')
            ->whereIn('a.student_pk', $students)
            ->whereIn('a.status', ['ACTIVE', 'ENDED'])
            ->get(['a.pk', 'a.student_pk', 'a.appointed_via', 'a.status', 'a.start_date', 'a.end_date', 'r.election_body_pk']);

        $changes = $assignments->isEmpty() ? collect() : DB::table('office_bearer_change')
            ->where('course_master_pk', $coursePk)
            ->whereIn('change_type', ['REPLACE', 'REMOVE'])
            ->where(fn ($q) => $q->whereIn('old_assignment_pk', $assignments->pluck('pk'))->orWhereIn('new_assignment_pk', $assignments->pluck('pk')))
            ->get(['old_assignment_pk', 'new_assignment_pk', 'reason_code', 'effective_date']);
        $replacedPeople = $changes->pluck('old_assignment_pk')->filter()->isEmpty() ? collect() : DB::table('office_bearer_assignment')
            ->whereIn('pk', $changes->pluck('old_assignment_pk')->filter())->pluck('student_pk', 'pk');
        $replacedNames = NominationService::students($replacedPeople->filter()->map(fn ($p) => (int) $p)->values()->all());

        $out = [];
        foreach ($rows as $r) {
            $run = $stage1[$r->house] ?? null;
            if (! $run) {
                $out[$r->pk] = (object) ['label' => 'Draw not run', 'tone' => 'muted', 'note' => null];
                continue;
            }

            $rank  = $ranks->first(fn ($k) => (int) $k->election_draw_run_pk === (int) $run->pk && (int) $k->election_post_pk === $r->post && (int) $k->student_pk === $r->student);
            $notes = [];
            $label = 'Not selected';
            $tone  = 'muted';

            if ($rank && in_array($rank->seat, DrawService::HOLDING, true)) {
                $label = 'Selected';
                $tone  = 'ok';
                if ($rank->outcome === 'MOVED_UP' && $rank->remark) {
                    $notes[] = $rank->remark;
                }
                if ($rank->seat === 'FILLED' && $rank->seat_remark) {
                    $notes[] = $rank->seat_remark;
                }
            } elseif ($rank && $rank->seat === 'RELEASED') {
                $label = 'Released';
                $tone  = 'warn';
                $notes[] = 'Selected, then ' . lcfirst((string) $rank->seat_remark);
            } elseif ($rank && $rank->outcome === 'SKIPPED_GENDER' && $rank->remark) {
                $notes[] = $rank->remark;
            }

            $post = $posts[$r->post] ?? null;
            $body = $post && $post->feeds ? $post->feeds : ($houseBody[$r->house] ?? null);

            if ($label === 'Selected') {
                $c = isset($chief[$r->house]) ? $ranks->first(fn ($k) => (int) $k->election_draw_run_pk === (int) $chief[$r->house]->pk && (int) $k->student_pk === $r->student && $k->outcome === 'CHIEF') : null;
                if ($c && ($post && ! $post->feeds)) {
                    $notes[] = ($c->position ?: 'Chief Steward');
                }
                $s2 = $body && isset($stage2[$body]) ? $ranks->first(fn ($k) => (int) $k->election_draw_run_pk === (int) $stage2[$body]->pk && (int) $k->student_pk === $r->student && $k->outcome === 'POSITION') : null;
                if ($s2 && $s2->position) {
                    $notes[] = "{$s2->position} (Stage 2)";
                }
            }

            // After the order: a later appointment, or the end of one.
            $mine = $body ? $assignments->where('student_pk', $r->student)->where('election_body_pk', $body) : collect();
            if ($label !== 'Selected' && $label !== 'Released') {
                $later = $mine->firstWhere('appointed_via', 'REPLACEMENT');
                if ($later) {
                    $label = 'Selected later';
                    $tone  = 'ok';
                    $notes = [];
                    $ch    = $changes->firstWhere('new_assignment_pk', $later->pk);
                    $who   = $ch && isset($replacedPeople[$ch->old_assignment_pk]) ? ($replacedNames[(int) $replacedPeople[$ch->old_assignment_pk]]->name ?? null) : null;
                    $when  = $later->start_date ? Carbon::parse($later->start_date)->format('d/m/Y') : null;
                    $notes[] = trim(($who ? "Took {$who}'s seat" : 'Appointed as a replacement') . ($when ? " on {$when}" : ''));
                }
            } else {
                $ended = $mine->firstWhere('status', 'ENDED');
                if ($ended) {
                    $ch = $changes->firstWhere('old_assignment_pk', $ended->pk);
                    $why = $ch && $ch->reason_code ? (OfficeBearerChangeService::REASONS[$ch->reason_code] ?? 'Replaced') : 'Replaced';
                    $when = $ch && $ch->effective_date ? Carbon::parse($ch->effective_date)->format('d/m/Y') : ($ended->end_date ? Carbon::parse($ended->end_date)->format('d/m/Y') : null);
                    $notes[] = trim($why . ($when ? " {$when}" : ''));
                }
            }

            $out[$r->pk] = (object) ['label' => $label, 'tone' => $tone, 'note' => $notes ? implode(' · ', $notes) : null];
        }

        return $out;
    }
}
