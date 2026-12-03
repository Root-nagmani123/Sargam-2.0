<?php

namespace App\Services\ClubSociety;

use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Club/ Society Election, Phase 2: the House draws (BRD Feature E; Figma 05 to 09).
 *
 *  Stage 1        every post of one House is shuffled once, in the house meeting, and
 *                 locked under a Run ID. Seats go down the shuffled order; for posts
 *                 whose gender rule is STAGE1 an OT is skipped when taking them would
 *                 leave too few seats for the gender still short ("⅓ rule").
 *  Two-post       an OT selected for two posts keeps one. OT_CHOOSES: the DN/ADN
 *                 confirms the OT's choice; HIGHER_RANK: the post where the OT ranked
 *                 higher is kept automatically. The released seat goes to the next
 *                 eligible nominee of that post's order, still meeting the rule.
 *  Open seat      (decision D-1) nobody eligible is left: the DN/ADN adds a nomination
 *                 and that OT takes the seat directly; the Run ID does not change.
 *  Chief Steward  drawn from the House's final Stewards under a second Run ID.
 *
 * Gender pre-check (decision D-2): Stage 1 is refused until each STAGE1 post has at
 * least the minimum nominees of each gender; STAGE2 posts are only warned about,
 * across Houses, once every House has run Stage 1.
 *
 * Shuffles use random_int (CSPRNG). Tests replace the shuffle through $shuffler.
 */
class DrawService
{
    public const STAGE1 = 'STAGE1';
    public const CHIEF  = 'CHIEF';

    public const HOLDING = ['HELD', 'FILLED'];

    /**
     * Test seam: fn (array $studentPks, object $post, string $stage): array returning
     * the same pks in draw order. Null in production: Fisher-Yates over random_int.
     */
    public static ?Closure $shuffler = null;

    private const HOUSE_CODES = ['stok kangri' => 'SK', 'nanda devi' => 'ND', 'namcha barwa' => 'NB', 'kangchenjunga' => 'KJ'];

    private const FRACTIONS = [2 => '½', 3 => '⅓', 4 => '¼'];

    // ------------------------------------------------------------------ rule helpers

    public static function genderCode(?string $gender): string
    {
        $g = strtolower(trim((string) $gender));

        return in_array($g, ['f', 'female'], true) ? 'F' : (in_array($g, ['m', 'male'], true) ? 'M' : '');
    }

    public static function genderWord(string $code, bool $plural = false): string
    {
        return match ($code) {
            'F'     => $plural ? 'women' : 'woman',
            'M'     => $plural ? 'men' : 'man',
            default => $plural ? 'OTs' : 'OT',
        };
    }

    /** "⅓ rule" for the course's divisor. */
    public static function ruleLabel(object $rule): string
    {
        $d = (int) $rule->gender_min_divisor;

        return (self::FRACTIONS[$d] ?? "1/{$d}") . ' rule';
    }

    /**
     * Least nominees of each gender a post's seats must go to in Stage 1, or null when
     * the rule is not applied in Stage 1 for this post. Never more than half the seats,
     * so the rule can always be met for both genders at once.
     */
    public static function stage1Minimum(object $rule, object $post): ?int
    {
        if (! $rule->gender_rule_enabled || $post->gender_rule !== 'STAGE1') {
            return null;
        }

        $seats = (int) $post->seats_per_house;
        $min   = min((int) ceil($seats / max(1, (int) $rule->gender_min_divisor)), intdiv($seats, 2));

        return $min > 0 ? $min : null;
    }

    /**
     * True when giving one of $remaining open seats to a nominee of $gender would leave
     * too few seats for the genders still short of $min.
     */
    public static function breaksRule(int $remaining, int $women, int $men, int $min, string $gender): bool
    {
        $women += $gender === 'F' ? 1 : 0;
        $men   += $gender === 'M' ? 1 : 0;

        return max(0, $min - $women) + max(0, $min - $men) > $remaining - 1;
    }

    /**
     * Stage 1 selection for one post: walk the shuffled order and fill the seats.
     *
     * @param  array<int, array{0:int, 1:string}>  $order  [student pk, gender code] in draw order
     * @return array<int, array{0:string, 1:?string}>  [outcome, remark] per position
     */
    public static function selectStage1(array $order, int $seats, ?int $min, string $label): array
    {
        $taken = $women = $men = 0;
        $out = [];

        foreach (array_values($order) as $i => [, $gender]) {
            if ($taken >= $seats) {
                $out[] = ['BELOW_LIMIT', 'Below the seat limit'];
                continue;
            }

            if ($min && self::breaksRule($seats - $taken, $women, $men, $min, $gender)) {
                $needed = $gender === 'F' ? 'M' : ($gender === 'M' ? 'F' : ($women < $min ? 'F' : 'M'));
                $out[]  = ['SKIPPED_GENDER', 'Skipped: a ' . self::genderWord($needed) . " is needed to meet the {$label}"];
                continue;
            }

            $taken++;
            $women += $gender === 'F' ? 1 : 0;
            $men   += $gender === 'M' ? 1 : 0;

            $out[] = $i + 1 > $seats
                ? ['MOVED_UP', "Moved up to meet the {$label} (" . self::ordinal($gender === 'F' ? $women : $men) . ' ' . self::genderWord($gender) . ')']
                : ['SELECTED', null];
        }

        return $out;
    }

    /** @param  array<int, int>  $pks */
    public static function shuffle(array $pks, object $post, string $stage): array
    {
        $pks = array_values(array_map('intval', $pks));
        sort($pks);

        if (self::$shuffler) {
            $order = array_values(array_map('intval', (self::$shuffler)($pks, $post, $stage)));
            $check = $order;
            sort($check);
            if ($check !== $pks) {
                throw new \LogicException('The shuffler must return the same nominees.');
            }

            return $order;
        }

        for ($i = count($pks) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$pks[$i], $pks[$j]] = [$pks[$j], $pks[$i]];
        }

        return $pks;
    }

    // ------------------------------------------------------------------ reads

    public static function run(int $coursePk, int $housePk, string $stage): ?object
    {
        return DB::table('election_draw_run')
            ->where('course_master_pk', $coursePk)
            ->where('house_group_pk', $housePk)
            ->where('stage', $stage)
            ->first();
    }

    public static function hasStage1(int $coursePk, int $housePk): bool
    {
        return self::run($coursePk, $housePk, self::STAGE1) !== null;
    }

    /** The House's DN and ADN from Election Rules (not the clerk), for the "in presence of" pickers. */
    public static function houseNominees(int $coursePk, int $housePk): Collection
    {
        return DB::table('office_bearer_assignment as a')
            ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->join('election_body as b', 'b.pk', '=', 'r.election_body_pk')
            ->join('employee_master as e', 'e.pk', '=', 'a.employee_pk')
            ->where('a.course_master_pk', $coursePk)
            ->where('b.house_group_pk', $housePk)
            ->where('a.person_type', 'STAFF')
            ->where('r.title', 'like', '%Nominee%')
            ->whereIn('a.status', ['DRAFT', 'ACTIVE'])
            ->orderBy('r.rank_order')
            ->get(['e.pk', 'e.first_name', 'e.middle_name', 'e.last_name', 'r.title'])
            ->map(fn ($e) => (object) [
                'pk'    => (int) $e->pk,
                'name'  => NominationService::fullName($e),
                'label' => NominationService::fullName($e) . " ({$e->title})",
            ]);
    }

    /**
     * Figma 05: what Stage 1 will draw for each post, and what stops it.
     *
     * @return object{posts: Collection, blocking: array<int, string>, warnings: array<int, string>}
     */
    public static function readiness(int $coursePk, int $housePk): object
    {
        $rule  = ElectionSetupService::rule($coursePk);
        $label = self::ruleLabel($rule);

        $nominees = DB::table('election_nomination as n')
            ->join('student_master as s', 's.pk', '=', 'n.nominee_student_pk')
            ->where('n.course_master_pk', $coursePk)
            ->where('n.house_group_pk', $housePk)
            ->where('n.status', 'SUBMITTED')
            ->get(['n.election_post_pk', 'n.nominee_student_pk', 's.first_name', 's.middle_name', 's.last_name', 's.gender']);

        $blocking = [];
        $warnings = [];

        if (NominationService::windowState($rule) !== NominationService::STATE_CLOSED) {
            $blocking[] = 'The draw runs after the nomination window closes.';
        }
        if ($rule->dn_must_attend && self::houseNominees($coursePk, $housePk)->isEmpty()) {
            $blocking[] = 'The DN/ADN must be present, and none is set for this House. Set them in Election Rules first.';
        }

        $posts = ElectionSetupService::posts($coursePk)->map(function ($post) use ($rule, $label, $nominees, &$blocking, &$warnings) {
            $rows   = $nominees->where('election_post_pk', $post->pk);
            $seats  = (int) $post->seats_per_house;
            $min    = self::stage1Minimum($rule, $post);
            $women  = $rows->filter(fn ($r) => self::genderCode($r->gender) === 'F')->count();
            $men    = $rows->filter(fn ($r) => self::genderCode($r->gender) === 'M')->count();
            $short  = max(0, $seats - $rows->count());

            if ($short > 0 && $rule->shortfall_mode === 'DN_ADN') {
                $blocking[] = "{$post->title}: short by {$short}. Add DN/ADN nominations on House Nominations.";
            } elseif ($short > 0) {
                $warnings[] = "{$post->title}: {$short} seat" . ($short > 1 ? 's' : '') . ' will stay vacant.';
            }

            if ($min) {
                $unknown = $rows->filter(fn ($r) => self::genderCode($r->gender) === '')->map(fn ($r) => NominationService::fullName($r));
                if ($unknown->isNotEmpty()) {
                    $blocking[] = "{$post->title}: gender is not recorded for " . $unknown->implode(', ') . '. Update the OT record first.';
                }
                foreach (['F' => $women, 'M' => $men] as $g => $has) {
                    if ($has < $min) {
                        $blocking[] = "{$post->title}: the {$label} needs at least {$min} " . self::genderWord($g, $min !== 1)
                            . " among the nominees; there " . ($has === 1 ? 'is' : 'are') . " {$has}. Add a DN/ADN nomination of a "
                            . self::genderWord($g) . ' on House Nominations.';
                    }
                }
            }

            $applied = match (true) {
                $min !== null                                         => "At least {$min} " . self::genderWord('F', $min !== 1) . " and {$min} " . self::genderWord('M', $min !== 1) . " ({$label})",
                $rule->gender_rule_enabled && $post->gender_rule === 'STAGE2' => "{$label} checked across Houses in Stage 2",
                default                                               => 'No gender rule',
            };

            return (object) [
                'pk'       => (int) $post->pk,
                'title'    => $post->title,
                'seats'    => $seats,
                'eligible' => $rows->count(),
                'women'    => $women,
                'men'      => $men,
                'min'      => $min,
                'applied'  => $applied,
                'dnAdn'    => $short > 0 && $rule->shortfall_mode === 'DN_ADN',
            ];
        });

        return (object) ['posts' => $posts, 'blocking' => $blocking, 'warnings' => $warnings];
    }

    /** OTs holding more than one seat in a run: student pk => their holding rank rows. */
    public static function conflicts(int $runPk): Collection
    {
        return DB::table('election_draw_rank')
            ->where('election_draw_run_pk', $runPk)
            ->whereIn('seat', self::HOLDING)
            ->orderBy('rank_no')
            ->get()
            ->groupBy(fn ($r) => (int) $r->student_pk)
            ->filter(fn ($rows) => $rows->count() > 1);
    }

    /** Released seats nobody holds yet (decision D-1). */
    public static function openSeats(int $runPk): Collection
    {
        return DB::table('election_two_post_choice')
            ->where('election_draw_run_pk', $runPk)
            ->whereNull('replacement_via')
            ->orderBy('pk')
            ->get();
    }

    /**
     * Who takes a released seat of $postPk: the first nominee of that post's order who
     * holds no seat in this run and keeps the post within the gender rule.
     * $releasingRowPk previews the release before it is written.
     *
     * @return array{0: ?object, 1: ?string, 2: bool}  [rank row, open reason, skipped anyone for gender]
     */
    public static function nextEligible(object $run, object $rule, object $post, ?int $releasingRowPk = null): array
    {
        $rows = DB::table('election_draw_rank')
            ->where('election_draw_run_pk', $run->pk)
            ->where('election_post_pk', $post->pk)
            ->orderBy('rank_no')
            ->get();

        $isHolding = fn ($r) => in_array($r->seat, self::HOLDING, true) && (int) $r->pk !== $releasingRowPk;

        $holders   = $rows->filter($isHolding);
        $remaining = (int) $post->seats_per_house - $holders->count();
        $women     = $holders->where('gender', 'F')->count();
        $men       = $holders->where('gender', 'M')->count();
        $min       = self::stage1Minimum($rule, $post);

        $holdingElsewhere = DB::table('election_draw_rank')
            ->where('election_draw_run_pk', $run->pk)
            ->whereIn('seat', self::HOLDING)
            ->when($releasingRowPk, fn ($q) => $q->where('pk', '!=', $releasingRowPk))
            ->pluck('student_pk')->map(fn ($p) => (int) $p)->flip();

        if ($remaining <= 0) {
            return [null, 'NONE_LEFT', false];
        }

        $skippedForGender = false;
        foreach ($rows as $row) {
            if ($row->seat !== null || $holdingElsewhere->has((int) $row->student_pk)) {
                continue;
            }
            if ($min && self::breaksRule($remaining, $women, $men, $min, (string) $row->gender)) {
                $skippedForGender = true;
                continue;
            }

            return [$row, null, $skippedForGender];
        }

        return [null, $skippedForGender ? 'GENDER' : 'NONE_LEFT', $skippedForGender];
    }

    /**
     * Everything the House screen shows: readiness, the Stage 1 result, two-post
     * choices with what each choice would do, open seats and the Chief Steward draw.
     */
    public static function houseBoard(int $coursePk, int $housePk): object
    {
        $rule   = ElectionSetupService::rule($coursePk);
        $posts  = ElectionSetupService::posts($coursePk)->keyBy(fn ($p) => (int) $p->pk);
        $stage1 = self::run($coursePk, $housePk, self::STAGE1);
        $chief  = self::run($coursePk, $housePk, self::CHIEF);
        $body   = DB::table('election_body')->where('course_master_pk', $coursePk)->where('house_group_pk', $housePk)->first();

        $board = (object) [
            'rule'       => $rule,
            'label'      => self::ruleLabel($rule),
            'venue'      => $body->meeting_venue ?? null,
            'readiness'  => $stage1 ? null : self::readiness($coursePk, $housePk),
            'stage1'     => $stage1,
            'chief'      => $chief,
            'results'    => collect(),
            'summary'    => null,
            'conflicts'  => collect(),
            'choices'    => collect(),
            'open'       => collect(),
            'chiefOrder' => collect(),
            'chiefTitle' => self::chiefTitle($coursePk, $housePk),
            'stewardPost' => self::stewardPost($coursePk),
            'staff'      => self::houseNominees($coursePk, $housePk),
            'employees'  => collect(),
        ];

        if (! $stage1) {
            return $board;
        }

        $ranks = DB::table('election_draw_rank')->where('election_draw_run_pk', $stage1->pk)->orderBy('rank_no')->get();
        $choices = DB::table('election_two_post_choice')->where('election_draw_run_pk', $stage1->pk)->orderBy('pk')->get();
        $chiefRanks = $chief
            ? DB::table('election_draw_rank')->where('election_draw_run_pk', $chief->pk)->orderBy('rank_no')->get()
            : collect();

        $people = NominationService::students(array_merge(
            $ranks->pluck('student_pk')->all(),
            $choices->pluck('replacement_student_pk')->filter()->all(),
        ));

        $holdingBy = $ranks->filter(fn ($r) => in_array($r->seat, self::HOLDING, true))
            ->groupBy(fn ($r) => (int) $r->student_pk)
            ->map(fn ($rows) => $rows->pluck('election_post_pk')->map(fn ($p) => (int) $p)->all());

        $board->results = $posts->map(function ($post) use ($ranks, $people, $holdingBy, $posts) {
            $rows    = $ranks->where('election_post_pk', $post->pk)->values();
            $holders = $rows->filter(fn ($r) => in_array($r->seat, self::HOLDING, true));

            return (object) [
                'pk'    => (int) $post->pk,
                'title' => $post->title,
                'seats' => (int) $post->seats_per_house,
                'women' => $holders->where('gender', 'F')->count(),
                'men'   => $holders->where('gender', 'M')->count(),
                'held'  => $holders->count(),
                'rows'  => $rows->map(fn ($r) => (object) [
                    'rank'        => (int) $r->rank_no,
                    'person'      => $people->get((int) $r->student_pk),
                    'gender'      => $r->gender,
                    'outcome'     => $r->outcome,
                    'remark'      => $r->remark,
                    'seat'        => $r->seat,
                    'seatRemark'  => $r->seat_remark,
                    'alsoHolding' => collect($holdingBy->get((int) $r->student_pk, []))
                        ->reject(fn ($p) => $p === (int) $r->election_post_pk)
                        ->map(fn ($p) => $posts[$p]->title ?? '')
                        ->values()->all(),
                ]),
            ];
        })->values();

        $selected = $ranks->whereIn('outcome', ['SELECTED', 'MOVED_UP']);
        $board->summary = (object) [
            'seats'   => (int) $posts->sum('seats_per_house'),
            'filled'  => $ranks->filter(fn ($r) => in_array($r->seat, self::HOLDING, true))->count(),
            'women'   => $selected->where('gender', 'F')->count(),
            'men'     => $selected->where('gender', 'M')->count(),
            'twoPost' => $selected->groupBy('student_pk')->filter(fn ($g) => $g->count() > 1)->count(),
        ];

        $board->conflicts = self::conflicts((int) $stage1->pk)->map(function ($rows, $studentPk) use ($stage1, $rule, $posts, $people) {
            $rows = $rows->sortBy(fn ($r) => sprintf('%05d-%05d', $posts[(int) $r->election_post_pk]->display_order ?? 0, $r->election_post_pk));

            return (object) [
                'student' => $people->get($studentPk),
                'holding' => $rows->map(fn ($r) => (object) [
                    'postPk' => (int) $r->election_post_pk,
                    'title'  => $posts[(int) $r->election_post_pk]->title ?? '',
                    'rank'   => (int) $r->rank_no,
                ])->values(),
                // For each post the OT could keep: what happens to the seats given up.
                'options' => $rows->map(function ($keep) use ($rows, $stage1, $rule, $posts, $people) {
                    $effects = $rows->reject(fn ($r) => $r->pk === $keep->pk)->map(function ($release) use ($stage1, $rule, $posts) {
                        $post = $posts[(int) $release->election_post_pk];
                        [$next, $reason, $skipped] = self::nextEligible($stage1, $rule, $post, (int) $release->pk);

                        return self::effectText($post, $next, $reason, $skipped, $rule);
                    });

                    return (object) [
                        'postPk'  => (int) $keep->election_post_pk,
                        'title'   => $posts[(int) $keep->election_post_pk]->title ?? '',
                        'effects' => $effects->values()->all(),
                    ];
                })->values(),
            ];
        })->values();

        $employeeNames = self::employeeNames(array_merge(
            [$stage1->run_by_employee_pk, $stage1->witness_employee_pk, $chief->run_by_employee_pk ?? null, $chief->witness_employee_pk ?? null],
            $choices->pluck('confirmed_by_employee_pk')->all(),
            $choices->pluck('filled_by_employee_pk')->all(),
        ));
        $board->employees = $employeeNames;

        $board->choices = $choices->map(fn ($c) => (object) [
            'pk'          => (int) $c->pk,
            'student'     => $people->get((int) $c->student_pk),
            'kept'        => $posts[(int) $c->kept_post_pk]->title ?? '',
            'released'    => $posts[(int) $c->released_post_pk]->title ?? '',
            'mode'        => $c->mode,
            'replacement' => $c->replacement_student_pk ? $people->get((int) $c->replacement_student_pk) : null,
            'via'         => $c->replacement_via,
            'openReason'  => $c->open_reason,
            'confirmedBy' => $employeeNames[(int) $c->confirmed_by_employee_pk] ?? null,
            'confirmedAt' => $c->confirmed_at,
            'filledBy'    => $employeeNames[(int) $c->filled_by_employee_pk] ?? null,
            'remarks'     => $c->remarks,
            'gender'      => self::openSeatGender($stage1, $rule, $posts[(int) $c->released_post_pk] ?? null, $c),
        ]);
        $board->open = $board->choices->whereNull('via')->values();

        $board->chiefOrder = $chiefRanks->map(fn ($r) => (object) [
            'rank'    => (int) $r->rank_no,
            'person'  => $people->get((int) $r->student_pk),
            'gender'  => $r->gender,
            'outcome' => $r->outcome,
        ]);

        return $board;
    }

    /**
     * Figma 02: one row per House of the course, plus the cross-House warnings of
     * STAGE2 posts (decision D-2: recorded, never blocking).
     */
    public static function overview(int $coursePk): object
    {
        $rule   = ElectionSetupService::rule($coursePk);
        $posts  = ElectionSetupService::posts($coursePk);
        $houses = ElectionSetupService::houseGroups($coursePk);
        $seats  = (int) $posts->sum('seats_per_house');

        $runs = DB::table('election_draw_run')->where('course_master_pk', $coursePk)->get()
            ->groupBy(fn ($r) => (int) $r->house_group_pk);
        $counts = DB::table('election_nomination')
            ->where('course_master_pk', $coursePk)
            ->where('status', 'SUBMITTED')
            ->select('house_group_pk', 'election_post_pk', DB::raw('COUNT(*) as c'))
            ->groupBy('house_group_pk', 'election_post_pk')
            ->get()
            ->groupBy(fn ($r) => (int) $r->house_group_pk);
        $venues = DB::table('election_body')->where('course_master_pk', $coursePk)->whereNotNull('house_group_pk')
            ->pluck('meeting_venue', 'house_group_pk');

        $rows = $houses->map(function ($house) use ($coursePk, $posts, $seats, $runs, $counts, $venues) {
            $housePk  = (int) $house->pk;
            $perPost  = collect($counts->get($housePk, []))->pluck('c', 'election_post_pk');
            $stage1   = collect($runs->get($housePk, []))->firstWhere('stage', self::STAGE1);
            $chief    = collect($runs->get($housePk, []))->firstWhere('stage', self::CHIEF);
            $shortfall = $posts->sum(fn ($p) => max(0, (int) $p->seats_per_house - (int) ($perPost[$p->pk] ?? 0)));

            $pending = $stage1 ? self::conflicts((int) $stage1->pk)->count() : 0;
            $open    = $stage1 ? self::openSeats((int) $stage1->pk)->count() : 0;

            if (! $stage1) {
                $status = self::readiness($coursePk, $housePk)->blocking ? 'Not ready' : 'Ready for Stage 1';
            } elseif ($pending) {
                $status = "Two-post choices pending ({$pending})";
            } elseif ($open) {
                $status = "Open seats ({$open})";
            } elseif (! $chief) {
                $status = 'Ready for Chief Steward draw';
            } else {
                $status = 'Done';
            }

            $chiefPk = $chief
                ? DB::table('election_draw_rank')->where('election_draw_run_pk', $chief->pk)->where('outcome', 'CHIEF')->value('student_pk')
                : null;

            return (object) [
                'pk'          => $housePk,
                'name'        => $house->group_name,
                'venue'       => $venues[$housePk] ?? null,
                'nominations' => (int) $perPost->sum(),
                'seats'       => $seats,
                'shortfall'   => (int) $shortfall,
                'stage1'      => $stage1,
                'status'      => $status,
                'chief'       => $chiefPk ? NominationService::students([(int) $chiefPk])->first() : null,
            ];
        });

        return (object) ['houses' => $rows, 'warnings' => self::stage2Warnings($coursePk, $rule, $posts, $houses, $runs)];
    }

    // ------------------------------------------------------------------ writes

    /**
     * Figma 05: run and lock Stage 1 for one House.
     *
     * @param  array{venue?: ?string, run_at?: ?string, run_by?: mixed, witness?: mixed, remarks?: ?string}  $meta
     */
    public static function runStage1(int $coursePk, int $housePk, array $meta, ?int $userPk): object
    {
        return DB::transaction(function () use ($coursePk, $housePk, $meta, $userPk) {
            $rule  = self::lockRule($coursePk);
            $house = self::requireHouse($coursePk, $housePk);

            if ($done = self::run($coursePk, $housePk, self::STAGE1)) {
                self::fail('draw', "Stage 1 has already been run for {$house->group_name} (Run ID {$done->run_code}). The order is locked.");
            }

            $ready = self::readiness($coursePk, $housePk);
            if ($ready->blocking) {
                self::fail('draw', implode(' ', $ready->blocking));
            }

            $meta  = self::checkMeta($rule, $coursePk, $housePk, $meta);
            $runPk = self::insertRun($coursePk, $house, self::STAGE1, $meta, $userPk);
            $label = self::ruleLabel($rule);

            $nominees = DB::table('election_nomination as n')
                ->join('student_master as s', 's.pk', '=', 'n.nominee_student_pk')
                ->where('n.course_master_pk', $coursePk)
                ->where('n.house_group_pk', $housePk)
                ->where('n.status', 'SUBMITTED')
                ->get(['n.election_post_pk', 'n.nominee_student_pk', 's.gender']);

            foreach (ElectionSetupService::posts($coursePk) as $post) {
                $genders = $nominees->where('election_post_pk', $post->pk)
                    ->mapWithKeys(fn ($n) => [(int) $n->nominee_student_pk => self::genderCode($n->gender)]);
                if ($genders->isEmpty()) {
                    continue;
                }

                $order    = array_map(fn ($pk) => [$pk, $genders[$pk]], self::shuffle($genders->keys()->all(), $post, self::STAGE1));
                $outcomes = self::selectStage1($order, (int) $post->seats_per_house, self::stage1Minimum($rule, $post), $label);

                $rows = [];
                foreach ($order as $i => [$studentPk, $gender]) {
                    [$outcome, $remark] = $outcomes[$i];
                    $rows[] = [
                        'election_draw_run_pk' => $runPk,
                        'election_post_pk'     => (int) $post->pk,
                        'student_pk'           => $studentPk,
                        'rank_no'              => $i + 1,
                        'gender'               => $gender ?: null,
                        'outcome'              => $outcome,
                        'remark'               => $remark,
                        'seat'                 => in_array($outcome, ['SELECTED', 'MOVED_UP'], true) ? 'HELD' : null,
                    ];
                }
                DB::table('election_draw_rank')->insert($rows);
            }

            $run = DB::table('election_draw_run')->where('pk', $runPk)->first();

            if ($rule->two_post_mode === 'HIGHER_RANK') {
                $posts = ElectionSetupService::posts($coursePk)->keyBy(fn ($p) => (int) $p->pk);
                foreach (self::conflicts($runPk) as $studentPk => $rows) {
                    $keep = $rows->sortBy(fn ($r) => sprintf('%05d-%05d', $r->rank_no, $posts[(int) $r->election_post_pk]->display_order ?? 0))->first();
                    self::release($run, $rule, (int) $studentPk, (int) $keep->election_post_pk, 'HIGHER_RANK', null,
                        'Kept the post where the OT ranked higher (Election Rules).', $userPk);
                }
            }

            return $run;
        });
    }

    /**
     * Figma 08 / E2: the OT keeps one post; the DN/ADN confirms. Final once saved.
     *
     * @return Collection<int, object> the choices written
     */
    public static function confirmChoice(int $runPk, int $studentPk, int $keepPostPk, int $employeePk, ?string $remarks, ?int $userPk): Collection
    {
        $remarks = self::text($remarks, 500, 'remarks', 'Remarks');

        return DB::transaction(function () use ($runPk, $studentPk, $keepPostPk, $employeePk, $remarks, $userPk) {
            $run  = self::lockStage1Run($runPk);
            $rule = self::lockRule((int) $run->course_master_pk);

            if ($rule->two_post_mode !== 'OT_CHOOSES') {
                self::fail('keep', 'Election Rules keep the post where the OT ranked higher; there is no choice to confirm.');
            }
            if (self::run((int) $run->course_master_pk, (int) $run->house_group_pk, self::CHIEF)) {
                self::fail('keep', 'The Chief Steward has been drawn; the Stage 1 result is final.');
            }
            self::requireHouseNominee($run, $employeePk, 'employee', 'Choose the DN or ADN who confirms the choice.');

            return self::release($run, $rule, $studentPk, $keepPostPk, 'OT_CHOOSES', $employeePk, $remarks, $userPk);
        });
    }

    /**
     * Decision D-1: nobody eligible was left for a released seat, so the DN/ADN adds a
     * nomination and that OT takes the seat directly. The Run ID does not change.
     */
    public static function fillOpenSeat(int $choicePk, int $studentPk, int $employeePk, ?int $userPk): object
    {
        return DB::transaction(function () use ($choicePk, $studentPk, $employeePk, $userPk) {
            $choice = DB::table('election_two_post_choice')->where('pk', $choicePk)->lockForUpdate()->first();
            if (! $choice) {
                self::fail('choice', 'Choose an open seat.');
            }
            $run  = self::lockStage1Run((int) $choice->election_draw_run_pk);
            $rule = self::lockRule((int) $run->course_master_pk);

            if ($choice->replacement_via !== null) {
                self::fail('choice', 'This seat is no longer open.');
            }
            if ($rule->shortfall_mode !== 'DN_ADN') {
                self::fail('choice', 'Election Rules leave a short post vacant; DN/ADN nominations are switched off for this course.');
            }
            self::requireHouseNominee($run, $employeePk, 'employee', 'Choose the DN or ADN who nominates.');

            $coursePk = (int) $run->course_master_pk;
            $post     = DB::table('election_post')->where('pk', $choice->released_post_pk)->first();
            $member   = NominationService::houseOf($studentPk, $coursePk);
            if (! $member || $member->house_group_pk !== (int) $run->house_group_pk) {
                self::fail('student', 'Choose an OT of this House.');
            }
            if ($studentPk === (int) $choice->student_pk) {
                self::fail('student', 'This OT gave up the seat in the two-post choice.');
            }

            $ranks = DB::table('election_draw_rank')->where('election_draw_run_pk', $run->pk)->get();
            if ($ranks->where('student_pk', $studentPk)->whereIn('seat', self::HOLDING)->isNotEmpty()) {
                self::fail('student', 'This OT already holds a seat in this House.');
            }
            if ($ranks->where('student_pk', $studentPk)->where('election_post_pk', $post->pk)->isNotEmpty()) {
                self::fail('student', "This OT is already in the draw order for {$post->title} and was not eligible for the seat.");
            }

            $gender  = self::genderCode(DB::table('student_master')->where('pk', $studentPk)->value('gender'));
            $holders = $ranks->where('election_post_pk', $post->pk)->whereIn('seat', self::HOLDING);
            $min     = self::stage1Minimum($rule, $post);
            if ($min && self::breaksRule((int) $post->seats_per_house - $holders->count(),
                $holders->where('gender', 'F')->count(), $holders->where('gender', 'M')->count(), $min, $gender)) {
                $needed = $holders->where('gender', 'F')->count() < $min ? 'F' : 'M';
                self::fail('student', 'A ' . self::genderWord($needed) . ' is needed to meet the ' . self::ruleLabel($rule) . " for {$post->title}.");
            }

            $now = NominationService::now();
            NominationService::insertNomination([
                'course_master_pk'         => $coursePk,
                'election_post_pk'         => (int) $post->pk,
                'house_group_pk'           => (int) $run->house_group_pk,
                'nominee_student_pk'       => $studentPk,
                'source'                   => 'DN_ADN',
                'nominated_by_employee_pk' => $employeePk,
                'submitted_at'             => $now,
                'created_by'               => $userPk,
            ]);

            DB::table('election_draw_rank')->insert([
                'election_draw_run_pk' => $run->pk,
                'election_post_pk'     => (int) $post->pk,
                'student_pk'           => $studentPk,
                'rank_no'              => (int) $ranks->where('election_post_pk', $post->pk)->max('rank_no') + 1,
                'gender'               => $gender ?: null,
                'outcome'              => 'ADDED',
                'remark'               => $choice->open_reason === 'GENDER'
                    ? 'Gender shortfall after two-post choice'
                    : 'No nominee left after two-post choice',
                'seat'                 => 'FILLED',
                'seat_remark'          => 'DN/ADN nomination; takes the seat directly',
            ]);

            DB::table('election_two_post_choice')->where('pk', $choice->pk)->update([
                'replacement_student_pk' => $studentPk,
                'replacement_via'        => 'DN_ADN',
                'filled_by_employee_pk'  => $employeePk,
                'filled_at'              => $now,
            ]);

            return DB::table('election_two_post_choice')->where('pk', $choice->pk)->first();
        });
    }

    /** Figma 09: draw the Chief Steward from the House's final Stewards. */
    public static function runChief(int $coursePk, int $housePk, array $meta, ?int $userPk): object
    {
        return DB::transaction(function () use ($coursePk, $housePk, $meta, $userPk) {
            $rule  = self::lockRule($coursePk);
            $house = self::requireHouse($coursePk, $housePk);
            $title = self::chiefTitle($coursePk, $housePk);

            $stage1 = self::run($coursePk, $housePk, self::STAGE1);
            if (! $stage1) {
                self::fail('draw', "Run Stage 1 for {$house->group_name} first.");
            }
            if ($done = self::run($coursePk, $housePk, self::CHIEF)) {
                self::fail('draw', "The {$title} of {$house->group_name} has already been drawn (Run ID {$done->run_code}).");
            }
            if (self::conflicts((int) $stage1->pk)->isNotEmpty()) {
                self::fail('draw', 'Confirm every two-post choice first.');
            }
            if (self::openSeats((int) $stage1->pk)->isNotEmpty()) {
                self::fail('draw', 'Fill the open seats first.');
            }

            $post = self::stewardPost($coursePk);
            if (! $post) {
                self::fail('draw', 'No nomination post fills the House, so there are no Stewards to draw from.');
            }
            $stewards = DB::table('election_draw_rank')
                ->where('election_draw_run_pk', $stage1->pk)
                ->where('election_post_pk', $post->pk)
                ->whereIn('seat', self::HOLDING)
                ->get()
                ->keyBy(fn ($r) => (int) $r->student_pk);
            if ($stewards->isEmpty()) {
                self::fail('draw', "{$house->group_name} has no {$post->title}s to draw from.");
            }

            $meta  = self::checkMeta($rule, $coursePk, $housePk, $meta);
            $runPk = self::insertRun($coursePk, $house, self::CHIEF, $meta, $userPk);

            $rows = [];
            foreach (self::shuffle($stewards->keys()->all(), $post, self::CHIEF) as $i => $studentPk) {
                $rows[] = [
                    'election_draw_run_pk' => $runPk,
                    'election_post_pk'     => (int) $post->pk,
                    'student_pk'           => $studentPk,
                    'rank_no'              => $i + 1,
                    'gender'               => $stewards[$studentPk]->gender,
                    'outcome'              => $i === 0 ? 'CHIEF' : 'STEWARD',
                    'remark'               => $i === 0 ? $title : null,
                ];
            }
            DB::table('election_draw_rank')->insert($rows);

            return DB::table('election_draw_run')->where('pk', $runPk)->first();
        });
    }

    // ------------------------------------------------------------------ internals

    /** Release every seat of the OT but $keepPostPk and pass each to the next eligible nominee. */
    private static function release(object $run, object $rule, int $studentPk, int $keepPostPk, string $mode, ?int $employeePk, ?string $remarks, ?int $userPk): Collection
    {
        $held = DB::table('election_draw_rank')
            ->where('election_draw_run_pk', $run->pk)
            ->where('student_pk', $studentPk)
            ->whereIn('seat', self::HOLDING)
            ->get();

        if ($held->count() < 2) {
            self::fail('keep', 'This OT holds only one post; there is nothing to choose.');
        }
        $keep = $held->firstWhere('election_post_pk', $keepPostPk);
        if (! $keep) {
            self::fail('keep', 'Choose one of the posts this OT was selected for.');
        }

        $posts  = ElectionSetupService::posts((int) $run->course_master_pk)->keyBy(fn ($p) => (int) $p->pk);
        $kept   = $posts[$keepPostPk];
        $name   = NominationService::students([$studentPk])->first()->name ?? 'The OT';
        $now    = NominationService::now();
        $written = collect();

        foreach ($held->reject(fn ($r) => $r->pk === $keep->pk) as $row) {
            $post = $posts[(int) $row->election_post_pk];

            DB::table('election_draw_rank')->where('pk', $row->pk)->update([
                'seat'        => 'RELEASED',
                'seat_remark' => "Kept {$kept->title}",
            ]);

            [$next, $reason, $skipped] = self::nextEligible($run, $rule, $post);

            if ($next) {
                DB::table('election_draw_rank')->where('pk', $next->pk)->update([
                    'seat'        => 'FILLED',
                    'seat_remark' => ($skipped
                        ? 'Next eligible ' . self::genderWord((string) $next->gender) . ' (' . self::ruleLabel($rule) . ')'
                        : 'Next in order')
                        . ": takes the seat {$name} released",
                ]);
            }

            $pk = DB::table('election_two_post_choice')->insertGetId([
                'election_draw_run_pk'     => $run->pk,
                'student_pk'               => $studentPk,
                'kept_post_pk'             => $keepPostPk,
                'released_post_pk'         => (int) $post->pk,
                'mode'                     => $mode,
                'replacement_student_pk'   => $next ? (int) $next->student_pk : null,
                'replacement_via'          => $next ? 'NEXT_IN_ORDER' : ($rule->shortfall_mode === 'VACANT' ? 'VACANT' : null),
                'open_reason'              => $next ? null : $reason,
                'confirmed_by_employee_pk' => $employeePk,
                'remarks'                  => $remarks,
                'confirmed_at'             => $now,
                'created_by'               => $userPk,
            ], 'pk');

            $written->push(DB::table('election_two_post_choice')->where('pk', $pk)->first());
        }

        return $written;
    }

    private static function effectText(object $post, ?object $next, ?string $reason, bool $skipped, object $rule): string
    {
        if ($next) {
            $p = NominationService::students([(int) $next->student_pk])->first();

            return "The {$post->title} seat goes to {$p->name}" . ($p->code ? " ({$p->code})" : '')
                . ($skipped ? ', the next eligible ' . self::genderWord((string) $next->gender) . ' (' . self::ruleLabel($rule) . ')' : ', next in order')
                . '.';
        }
        if ($rule->shortfall_mode === 'VACANT') {
            return "The {$post->title} seat stays vacant: no eligible nominee is left.";
        }

        return "The {$post->title} seat stays open: no eligible nominee is left"
            . ($reason === 'GENDER' ? ' to meet the ' . self::ruleLabel($rule) : '')
            . '. The DN/ADN adds a nomination for it.';
    }

    /** The gender an open seat must go to, or '' when either will do. */
    private static function openSeatGender(object $run, object $rule, ?object $post, object $choice): string
    {
        if (! $post || $choice->replacement_via !== null) {
            return '';
        }
        $min = self::stage1Minimum($rule, $post);
        if (! $min) {
            return '';
        }

        $holders = DB::table('election_draw_rank')
            ->where('election_draw_run_pk', $run->pk)
            ->where('election_post_pk', $post->pk)
            ->whereIn('seat', self::HOLDING)
            ->get();
        $remaining = (int) $post->seats_per_house - $holders->count();
        $women = $holders->where('gender', 'F')->count();
        $men   = $holders->where('gender', 'M')->count();

        $womanOk = ! self::breaksRule($remaining, $women, $men, $min, 'F');
        $manOk   = ! self::breaksRule($remaining, $women, $men, $min, 'M');

        return $womanOk && ! $manOk ? 'F' : ($manOk && ! $womanOk ? 'M' : '');
    }

    /** The post that fills the House itself (Steward), first in display order. */
    public static function stewardPost(int $coursePk): ?object
    {
        return ElectionSetupService::posts($coursePk)->whereNull('feeds_body_pk')->first();
    }

    /** The House's first OT position (Chief Steward), drawn from the Stewards. */
    public static function chiefTitle(int $coursePk, int $housePk): string
    {
        $title = DB::table('election_responsibility as r')
            ->join('election_body as b', 'b.pk', '=', 'r.election_body_pk')
            ->where('b.course_master_pk', $coursePk)
            ->where('b.house_group_pk', $housePk)
            ->where('r.person_type', 'OT')
            ->orderBy('r.rank_order')
            ->value('r.title');

        return $title ?: 'Chief Steward';
    }

    /** Run ID: RND-<course>-<house>-<nn>, e.g. RND-FC101-KJ-01; numbered per House. */
    public static function nextRunCode(int $coursePk, string $houseName): string
    {
        $prefix = 'RND-' . self::courseCode($coursePk) . '-' . self::houseCode($houseName) . '-';
        $n = 1;
        while (DB::table('election_draw_run')->where('run_code', $prefix . sprintf('%02d', $n))->exists()) {
            $n++;
        }

        return $prefix . sprintf('%02d', $n);
    }

    /** "101st FC" or "101st Foundation Course" => FC101. */
    public static function courseCode(int $coursePk): string
    {
        $c    = DB::table('course_master')->where('pk', $coursePk)->first(['course_name', 'couse_short_name']);
        $name = trim((string) ($c->couse_short_name ?? '') ?: (string) ($c->course_name ?? ''));

        preg_match('/\d+/', $name, $digits);
        $words   = preg_split('/[^A-Za-z]+/', preg_replace('/\d+(st|nd|rd|th)\b/i', '', $name), -1, PREG_SPLIT_NO_EMPTY);
        $letters = implode('', array_map(fn ($w) => ctype_upper($w) ? $w : strtoupper($w[0]), $words));
        $code    = substr($letters . ($digits[0] ?? ''), 0, 12);

        return $code !== '' ? $code : "C{$coursePk}";
    }

    public static function houseCode(string $name): string
    {
        $n = preg_replace('/\s+/', ' ', mb_strtolower(trim($name)));
        $n = str_replace('kangchendjunga', 'kangchenjunga', preg_replace('/\s+house$/', '', $n));

        if (isset(self::HOUSE_CODES[$n])) {
            return self::HOUSE_CODES[$n];
        }

        $words = preg_split('/[^a-z0-9]+/', $n, -1, PREG_SPLIT_NO_EMPTY);
        $code  = count($words) > 1
            ? implode('', array_map(fn ($w) => $w[0], array_slice($words, 0, 3)))
            : substr($words[0] ?? 'h', 0, 2);

        return strtoupper($code);
    }

    private static function insertRun(int $coursePk, object $house, string $stage, array $meta, ?int $userPk): int
    {
        return (int) DB::table('election_draw_run')->insertGetId([
            'course_master_pk'    => $coursePk,
            'house_group_pk'      => (int) $house->pk,
            'stage'               => $stage,
            'run_code'            => self::nextRunCode($coursePk, $house->group_name),
            'venue'               => $meta['venue'],
            'run_at'              => $meta['run_at'],
            'run_by_employee_pk'  => $meta['run_by'],
            'witness_employee_pk' => $meta['witness'],
            'remarks'             => $meta['remarks'],
            'locked_at'           => NominationService::now(),
            'created_by'          => $userPk,
        ], 'pk');
    }

    /** Venue, date and time, run by, and the DN/ADN present (Figma 05). */
    private static function checkMeta(object $rule, int $coursePk, int $housePk, array $meta): array
    {
        $venue = self::text($meta['venue'] ?? null, 255, 'venue', 'Venue');
        if ($venue === null) {
            self::fail('venue', 'Enter the venue of the house meeting.');
        }

        try {
            $at = Carbon::parse((string) ($meta['run_at'] ?? ''), 'Asia/Kolkata');
        } catch (\Throwable) {
            $at = null;
        }
        if (! $at || trim((string) ($meta['run_at'] ?? '')) === '') {
            self::fail('run_at', 'Enter the date and time of the draw.');
        }

        $runBy = $meta['run_by'] ?? null;
        if (! is_numeric($runBy) || ! DB::table('employee_master')->where('pk', (int) $runBy)->exists()) {
            self::fail('run_by', 'Choose who runs the draw (IT Technical Assistant).');
        }

        $witness = $meta['witness'] ?? null;
        $witness = is_numeric($witness) ? (int) $witness : null;
        if ($witness === null && $rule->dn_must_attend) {
            self::fail('witness', 'Election Rules need the DN/ADN present. Choose who is present.');
        }
        if ($witness !== null && ! self::houseNominees($coursePk, $housePk)->contains('pk', $witness)) {
            self::fail('witness', 'Choose the DN or ADN of this House, as set in Election Rules.');
        }

        return [
            'venue'   => $venue,
            'run_at'  => $at->format('Y-m-d H:i:s'),
            'run_by'  => (int) $runBy,
            'witness' => $witness,
            'remarks' => self::text($meta['remarks'] ?? null, 500, 'remarks', 'Remarks'),
        ];
    }

    private static function requireHouseNominee(object $run, int $employeePk, string $field, string $message): void
    {
        if (! self::houseNominees((int) $run->course_master_pk, (int) $run->house_group_pk)->contains('pk', $employeePk)) {
            self::fail($field, $message);
        }
    }

    private static function lockRule(int $coursePk): object
    {
        $rule = DB::table('election_rule')->where('course_master_pk', $coursePk)->lockForUpdate()->first();
        if (! $rule) {
            self::fail('course', 'This course has no Election Rules.');
        }

        return $rule;
    }

    private static function lockStage1Run(int $runPk): object
    {
        $run = DB::table('election_draw_run')->where('pk', $runPk)->where('stage', self::STAGE1)->lockForUpdate()->first();
        if (! $run) {
            self::fail('run', 'Choose a Stage 1 draw.');
        }

        return $run;
    }

    private static function requireHouse(int $coursePk, int $housePk): object
    {
        $house = ElectionSetupService::houseGroups($coursePk)->firstWhere('pk', $housePk);
        if (! $house) {
            self::fail('house', 'Choose a House of this course.');
        }

        return $house;
    }

    /** @return array<int, string> employee pk => name */
    private static function employeeNames(array $pks): array
    {
        $pks = array_values(array_unique(array_filter(array_map('intval', $pks))));
        if (! $pks) {
            return [];
        }

        return DB::table('employee_master')->whereIn('pk', $pks)
            ->get(['pk', 'first_name', 'middle_name', 'last_name'])
            ->mapWithKeys(fn ($e) => [(int) $e->pk => NominationService::fullName($e)])
            ->all();
    }

    /** STAGE2 posts across Houses: a warning only, once every House has run Stage 1 (decision D-2). */
    private static function stage2Warnings(int $coursePk, object $rule, Collection $posts, Collection $houses, Collection $runs): array
    {
        if (! $rule->gender_rule_enabled || $houses->isEmpty()) {
            return [];
        }
        $stage1 = $runs->flatten(1)->where('stage', self::STAGE1);
        if ($stage1->count() < $houses->count()) {
            return [];
        }

        $label    = self::ruleLabel($rule);
        $warnings = [];
        foreach ($posts->where('gender_rule', 'STAGE2') as $post) {
            $holders = DB::table('election_draw_rank')
                ->whereIn('election_draw_run_pk', $stage1->pluck('pk'))
                ->where('election_post_pk', $post->pk)
                ->whereIn('seat', self::HOLDING)
                ->get();
            $total = $holders->count();
            $min   = min((int) ceil($total / max(1, (int) $rule->gender_min_divisor)), intdiv($total, 2));
            $women = $holders->where('gender', 'F')->count();
            $men   = $holders->where('gender', 'M')->count();

            if ($min > 0 && ($women < $min || $men < $min)) {
                $warnings[] = "{$post->title}: {$women} " . self::genderWord('F', $women !== 1) . " and {$men} "
                    . self::genderWord('M', $men !== 1) . " selected across Houses; the {$label} asks for at least {$min} of each. Recorded as a warning; it does not block the draw.";
            }
        }

        return $warnings;
    }

    private static function text($value, int $max, string $field, string $name): ?string
    {
        $value = trim((string) $value);
        if (mb_strlen($value) > $max) {
            self::fail($field, "{$name} can be at most {$max} characters.");
        }

        return $value === '' ? null : $value;
    }

    private static function ordinal(int $n): string
    {
        $suffix = in_array($n % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th');

        return $n . $suffix;
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
