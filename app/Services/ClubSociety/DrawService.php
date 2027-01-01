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
    public const STAGE2 = 'STAGE2';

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

    /**
     * Select expression for an OT's gender, aliased `gender`: student_master.gender, else
     * the gender the OT gave on FC registration (student_master_firsts). OTs imported
     * into a course have no gender on student_master, only on their FC registration.
     *
     * @param  string  $alias  the query's alias for student_master
     */
    public static function genderSql(string $alias = 's'): \Illuminate\Database\Query\Expression
    {
        $own = "NULLIF(TRIM(`{$alias}`.`gender`), '')";

        if (! fc_schema_has_table('student_master_firsts') || ! fc_schema_has_column('student_master_firsts', 'gender')) {
            return DB::raw("{$own} as gender");
        }

        // student_master.user_id is the OT's login name (user_credentials.user_name).
        $col = fc_user_col('student_master_firsts');
        $fc  = $col === 'username'
            ? "SELECT f.gender FROM student_master_firsts f WHERE f.username = `{$alias}`.`user_id` LIMIT 1"
            : "SELECT f.gender FROM user_credentials uc JOIN student_master_firsts f ON f.`{$col}` = uc.pk"
                . " WHERE uc.user_name = `{$alias}`.`user_id` LIMIT 1";

        return DB::raw("COALESCE({$own}, ({$fc})) as gender");
    }

    /** One OT's gender code (F, M or ''), with the same FC registration fallback. */
    public static function genderOf(int $studentPk): string
    {
        return self::genderCode(DB::table('student_master as s')->where('s.pk', $studentPk)->value(self::genderSql('s')));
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
        return self::breaksNeeds($remaining, $women, $men, $min, $min, $gender);
    }

    /** As breaksRule, with the women and men needed given apart (capped to who was nominated). */
    public static function breaksNeeds(int $remaining, int $women, int $men, int $needWomen, int $needMen, string $gender): bool
    {
        $women += $gender === 'F' ? 1 : 0;
        $men   += $gender === 'M' ? 1 : 0;

        return max(0, $needWomen - $women) + max(0, $needMen - $men) > $remaining - 1;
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

        // The rule asks only for as many of a gender as were nominated: short of women
        // (or men) among the nominees, the seats go on in draw order (a readiness warning).
        $nominated = array_count_values(array_map(fn ($o) => (string) $o[1], array_values($order)));
        $needWomen = $min ? min($min, $nominated['F'] ?? 0) : 0;
        $needMen   = $min ? min($min, $nominated['M'] ?? 0) : 0;

        foreach (array_values($order) as $i => [, $gender]) {
            if ($taken >= $seats) {
                $out[] = ['BELOW_LIMIT', 'Below the seat limit'];
                continue;
            }

            if ($min && self::breaksNeeds($seats - $taken, $women, $men, $needWomen, $needMen, $gender)) {
                $needed = $gender === 'F' ? 'M' : ($gender === 'M' ? 'F' : ($women < $needWomen ? 'F' : 'M'));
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
        $bodyPk = DB::table('election_body')->where('course_master_pk', $coursePk)->where('house_group_pk', $housePk)->value('pk');

        return $bodyPk ? self::bodyNominees($coursePk, (int) $bodyPk) : collect();
    }

    /** A body's DN and ADN from Election Rules (not the clerk). */
    public static function bodyNominees(int $coursePk, int $bodyPk): Collection
    {
        return DB::table('office_bearer_assignment as a')
            ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->join('employee_master as e', 'e.pk', '=', 'a.employee_pk')
            ->where('a.course_master_pk', $coursePk)
            ->where('r.election_body_pk', $bodyPk)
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
            ->get(['n.election_post_pk', 'n.nominee_student_pk', 's.first_name', 's.middle_name', 's.last_name', 's.generated_OT_code', self::genderSql('s')]);

        $blocking = [];
        $warnings = [];

        if (NominationService::windowState($rule) !== NominationService::STATE_CLOSED) {
            $blocking[] = 'The draw runs after the nomination window closes.';
        }
        if ($rule->dn_must_attend && self::houseNominees($coursePk, $housePk)->isEmpty()) {
            $warnings[] = 'Election Rules ask for the DN/ADN to be present, and none is set for this House. The draw can still run.';
        }

        $posts = ElectionSetupService::posts($coursePk)->map(function ($post) use ($rule, $label, $nominees, &$blocking, &$warnings) {
            $rows   = $nominees->where('election_post_pk', $post->pk);
            $seats  = (int) $post->seats_per_house;
            $min    = self::stage1Minimum($rule, $post);
            $women  = $rows->filter(fn ($r) => self::genderCode($r->gender) === 'F')->count();
            $men    = $rows->filter(fn ($r) => self::genderCode($r->gender) === 'M')->count();
            $short  = max(0, $seats - $rows->count());

            if ($short > 0 && $rule->shortfall_mode === 'DN_ADN') {
                $warnings[] = "{$post->title}: short by {$short}. The draw can still run and " . ($short > 1 ? 'those seats stay' : 'that seat stays')
                    . ' vacant; to fill them, add DN/ADN nominations on House Nominations first.';
            } elseif ($short > 0) {
                $warnings[] = "{$post->title}: {$short} seat" . ($short > 1 ? 's' : '') . ' will stay vacant.';
            }

            if ($min) {
                $unknown = $rows->filter(fn ($r) => self::genderCode($r->gender) === '')->map(fn ($r) => NominationService::fullName($r) . ($r->generated_OT_code ? ' (' . $r->generated_OT_code . ')' : ''));
                if ($unknown->isNotEmpty()) {
                    $warnings[] = "{$post->title}: gender is not recorded for " . $unknown->implode(', ') . '. The draw can still run; the ' . $label . ' cannot count them.';
                }
                foreach (['F' => $women, 'M' => $men] as $g => $has) {
                    if ($has < $min) {
                        $warnings[] = "{$post->title}: the {$label} asks for at least {$min} " . self::genderWord($g, $min !== 1)
                            . " among the nominees; there " . ($has === 1 ? 'is' : 'are') . " {$has}. Stage 1 can still run and the seats go in draw order; "
                            . 'to meet the rule, add a DN/ADN nomination of a ' . self::genderWord($g) . ' on House Nominations first.';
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

        // The rule asks for no more of a gender than were nominated, and no more than can
        // still hold the post: those who hold it, those still free in the order and those
        // of the House outside the order whom the DN/ADN could add (D-1). A nominee who
        // released the seat or holds another one cannot take it, so with nobody of that
        // gender left anywhere the seat follows the order instead of staying open.
        $free    = $rows->filter(fn ($r) => $r->seat === null && ! $holdingElsewhere->has((int) $r->student_pk));
        $inOrder = $rows->pluck('student_pk')->map(fn ($p) => (int) $p)->flip();
        $outside = $min
            ? NominationService::houseMembers((int) $run->house_group_pk)
                ->reject(fn ($s) => $inOrder->has((int) $s->pk) || $holdingElsewhere->has((int) $s->pk))
                ->map(fn ($s) => self::genderCode($s->gender ?? null))
            : collect();
        $can = fn (string $g, int $holding) => $holding + $free->where('gender', $g)->count() + $outside->filter(fn ($x) => $x === $g)->count();
        $needWomen = $min ? min($min, $rows->where('gender', 'F')->count(), $can('F', $women)) : 0;
        $needMen   = $min ? min($min, $rows->where('gender', 'M')->count(), $can('M', $men)) : 0;

        $skippedForGender = false;
        foreach ($rows as $row) {
            if ($row->seat !== null || $holdingElsewhere->has((int) $row->student_pk)) {
                continue;
            }
            if ($min && self::breaksNeeds($remaining, $women, $men, $needWomen, $needMen, (string) $row->gender)) {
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

        $members = $choices->whereNull('replacement_via')->isNotEmpty()
            ? NominationService::houseMembers($housePk)->map(fn ($s) => NominationService::person($s))
            : collect();

        $board->choices = $choices->map(fn ($c) => (object) array_merge([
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
        ], self::openSeatOptions($stage1, $rule, $posts[(int) $c->released_post_pk] ?? null, $c, $members, $ranks)));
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
    public static function runStage1(int $coursePk, int $housePk, array $meta, ?int $userPk, bool $rerun = false): object
    {
        return DB::transaction(function () use ($coursePk, $housePk, $meta, $userPk, $rerun) {
            $rule  = self::lockRule($coursePk);
            $house = self::requireHouse($coursePk, $housePk);

            if ($done = self::run($coursePk, $housePk, self::STAGE1)) {
                if (! $rerun) {
                    self::fail('draw', "Stage 1 has already been run for {$house->group_name} (Run ID {$done->run_code}). The order is locked.");
                }
                self::refuseRerunAfterOrder($coursePk);
                if (DB::table('election_draw_run')->where('course_master_pk', $coursePk)->where('stage', self::STAGE2)->exists()) {
                    self::fail('draw', 'Stage 2 has been run for this course from these Stage 1 results; Stage 1 can no longer be run again.');
                }
                // Seats the DN/ADN filled after the old draw came from its two-post choices: withdraw them.
                $added = DB::table('election_two_post_choice')->where('election_draw_run_pk', $done->pk)
                    ->where('replacement_via', 'DN_ADN')->get(['released_post_pk', 'replacement_student_pk']);
                foreach ($added as $a) {
                    DB::table('election_nomination')
                        ->where('course_master_pk', $coursePk)->where('house_group_pk', $housePk)
                        ->where('election_post_pk', $a->released_post_pk)->where('nominee_student_pk', $a->replacement_student_pk)
                        ->where('source', 'DN_ADN')->where('status', 'SUBMITTED')
                        ->update(['status' => 'WITHDRAWN', 'live_key' => null, 'withdrawn_at' => NominationService::now()]);
                }
                if ($chief = self::run($coursePk, $housePk, self::CHIEF)) {
                    self::supersede($chief);
                }
                self::supersede($done);
            }

            $ready = self::readiness($coursePk, $housePk);
            if ($ready->blocking) {
                self::fail('draw', implode(' ', $ready->blocking));
            }

            $meta  = self::checkMeta($rule, self::houseNominees($coursePk, $housePk), 'this House', $meta, true);
            $runPk = self::insertRun($coursePk, $house, null, self::STAGE1, $meta, $userPk);
            $label = self::ruleLabel($rule);

            $nominees = DB::table('election_nomination as n')
                ->join('student_master as s', 's.pk', '=', 'n.nominee_student_pk')
                ->where('n.course_master_pk', $coursePk)
                ->where('n.house_group_pk', $housePk)
                ->where('n.status', 'SUBMITTED')
                ->get(['n.election_post_pk', 'n.nominee_student_pk', self::genderSql('s')]);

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
    public static function confirmChoice(int $runPk, int $studentPk, int $keepPostPk, ?int $employeePk, ?string $remarks, ?int $userPk): Collection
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
            if ($employeePk !== null) {
                self::requireHouseNominee($run, $employeePk, 'employee', 'Choose the DN or ADN who confirms the choice.');
            }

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
            // The gender rule holds only while the House still has a free OT of the gender
            // it asks for (openSeatOptions); with none left, any free OT may take the seat.
            $gender  = self::genderOf($studentPk);
            $options = self::openSeatOptions($run, $rule, $post, $choice, null, $ranks);
            $ownRow  = $ranks->where('student_pk', $studentPk)->where('election_post_pk', $post->pk)->first();
            if ($ownRow && (! $options['next'] || $ownRow->seat !== null)) {
                self::fail('student', "This OT is already in the draw order for {$post->title} and was not eligible for the seat.");
            }
            if ($options['gender'] !== '' && $gender !== $options['gender']) {
                self::fail('student', 'A ' . self::genderWord($options['gender']) . ' is needed to meet the ' . self::ruleLabel($rule) . " for {$post->title}.");
            }

            // A nominee of the post's own order, while the seat could pass down the order
            // anyway: the DN/ADN may pick them instead of the next one, and they take their
            // own row in the order (no second nomination).
            if ($ownRow) {
                $name = NominationService::students([(int) $choice->student_pk])->first()->name ?? 'The OT';
                DB::table('election_draw_rank')->where('pk', $ownRow->pk)->update([
                    'seat'        => 'FILLED',
                    'seat_remark' => "Chosen by the DN/ADN from the draw order: takes the seat {$name} released",
                ]);
                DB::table('election_two_post_choice')->where('pk', $choice->pk)->update([
                    'replacement_student_pk' => $studentPk,
                    'replacement_via'        => 'DN_ADN',
                    'open_reason'            => null,
                    'filled_by_employee_pk'  => $employeePk,
                    'filled_at'              => NominationService::now(),
                ]);

                return DB::table('election_two_post_choice')->where('pk', $choice->pk)->first();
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
    public static function runChief(int $coursePk, int $housePk, array $meta, ?int $userPk, bool $rerun = false): object
    {
        return DB::transaction(function () use ($coursePk, $housePk, $meta, $userPk, $rerun) {
            $rule  = self::lockRule($coursePk);
            $house = self::requireHouse($coursePk, $housePk);
            $title = self::chiefTitle($coursePk, $housePk);

            $stage1 = self::run($coursePk, $housePk, self::STAGE1);
            if (! $stage1) {
                self::fail('draw', "Run Stage 1 for {$house->group_name} first.");
            }
            if ($done = self::run($coursePk, $housePk, self::CHIEF)) {
                if (! $rerun) {
                    self::fail('draw', "The {$title} of {$house->group_name} has already been drawn (Run ID {$done->run_code}).");
                }
                self::refuseRerunAfterOrder($coursePk);
                self::supersede($done);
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

            $meta  = self::checkMeta($rule, self::houseNominees($coursePk, $housePk), 'this House', $meta, true);
            $runPk = self::insertRun($coursePk, $house, null, self::CHIEF, $meta, $userPk);

            // The House's OT positions in rank order: Chief Steward ×1, then Steward ×9.
            $positions = self::positions((int) DB::table('election_body')->where('course_master_pk', $coursePk)
                ->where('house_group_pk', $housePk)->value('pk'));

            $rows = [];
            foreach (self::shuffle($stewards->keys()->all(), $post, self::CHIEF) as $i => $studentPk) {
                $rows[] = [
                    'election_draw_run_pk'       => $runPk,
                    'election_post_pk'           => (int) $post->pk,
                    'student_pk'                 => $studentPk,
                    'rank_no'                    => $i + 1,
                    'election_responsibility_pk' => $positions[$i]->pk ?? null,
                    'gender'                     => $stewards[$studentPk]->gender,
                    'outcome'                    => $i === 0 ? 'CHIEF' : 'STEWARD',
                    'remark'                     => $i === 0 ? $title : null,
                ];
            }
            DB::table('election_draw_rank')->insert($rows);

            return DB::table('election_draw_run')->where('pk', $runPk)->first();
        });
    }

    // ------------------------------------------------------------------ Stage 2 (Phase 3)

    /** The course's societies (Officers' Mess, the three Societies) in display order. */
    public static function societies(int $coursePk): Collection
    {
        return ElectionSetupService::bodies($coursePk)->where('kind', 'SOCIETY')->values();
    }

    public static function bodyRun(int $coursePk, int $bodyPk): ?object
    {
        return DB::table('election_draw_run')
            ->where('course_master_pk', $coursePk)
            ->where('election_body_pk', $bodyPk)
            ->where('stage', self::STAGE2)
            ->first();
    }

    /**
     * A society's members: the OTs holding a seat, after two-post choices, in a post
     * that feeds it, from every House's Stage 1 (Figma 10).
     *
     * @return Collection<int, object> in House order, then Stage 1 rank
     */
    public static function stage2Members(int $coursePk, int $bodyPk): Collection
    {
        $postPks = ElectionSetupService::posts($coursePk)->where('feeds_body_pk', $bodyPk)->pluck('pk')->map(fn ($p) => (int) $p);
        if ($postPks->isEmpty()) {
            return collect();
        }

        $rows = DB::table('election_draw_rank as k')
            ->join('election_draw_run as r', 'r.pk', '=', 'k.election_draw_run_pk')
            ->join('group_type_master_course_master_map as h', 'h.pk', '=', 'r.house_group_pk')
            ->where('r.course_master_pk', $coursePk)
            ->where('r.stage', self::STAGE1)
            ->whereIn('k.election_post_pk', $postPks)
            ->whereIn('k.seat', self::HOLDING)
            ->orderBy('h.pk')
            ->orderBy('k.rank_no')
            ->get(['k.student_pk', 'k.gender', 'k.election_post_pk', 'k.rank_no', 'r.run_code', 'r.house_group_pk', 'h.group_name']);

        $people = NominationService::students($rows->pluck('student_pk')->all());

        return $rows->map(fn ($r) => (object) [
            'pk'      => (int) $r->student_pk,
            'person'  => $people->get((int) $r->student_pk),
            'gender'  => $r->gender,
            'postPk'  => (int) $r->election_post_pk,
            'house'   => $r->group_name,
            'runCode' => $r->run_code,
        ])->values();
    }

    /**
     * What stops a society's Stage 2: every House must have finished Stage 1 with
     * all two-post choices and open seats settled ("Starts after all houses finish
     * Stage 1"). The gender rule is shown, never enforced (decision D-2).
     */
    public static function stage2Readiness(int $coursePk, int $bodyPk): object
    {
        $rule     = ElectionSetupService::rule($coursePk);
        $body     = ElectionSetupService::bodies($coursePk)->firstWhere('pk', $bodyPk);
        $members  = self::stage2Members($coursePk, $bodyPk);
        $slots    = self::positions($bodyPk);
        $blocking = [];

        foreach (ElectionSetupService::houseGroups($coursePk) as $house) {
            $run = self::run($coursePk, (int) $house->pk, self::STAGE1);
            if (! $run) {
                $blocking[] = "{$house->group_name}: Stage 1 has not been run.";
            } elseif (self::conflicts((int) $run->pk)->isNotEmpty()) {
                $blocking[] = "{$house->group_name}: two-post choices are pending.";
            } elseif (self::openSeats((int) $run->pk)->isNotEmpty()) {
                $blocking[] = "{$house->group_name}: a released seat is still open.";
            }
        }
        if ($members->count() > count($slots)) {
            $blocking[] = "{$body->name} has {$members->count()} members but only " . count($slots) . ' positions. Fix its positions in Election Rules.';
        }
        if ($rule->dn_must_attend && self::bodyNominees($coursePk, $bodyPk)->isEmpty()) {
            $blocking[] = "The DN/ADN must be present, and none is set for {$body->name}. Set them in Election Rules first.";
        }

        $feeding = ElectionSetupService::posts($coursePk)->where('feeds_body_pk', $bodyPk);
        $applies = (bool) $rule->gender_rule_enabled && $feeding->contains(fn ($p) => $p->gender_rule !== 'NONE');
        $n       = $members->count();
        $min     = min((int) ceil($n / max(1, (int) $rule->gender_min_divisor)), intdiv($n, 2));
        $women   = $members->where('gender', 'F')->count();
        $men     = $members->where('gender', 'M')->count();

        return (object) [
            'members'  => $members,
            'slots'    => $slots,
            'blocking' => $blocking,
            'women'    => $women,
            'men'      => $men,
            'applies'  => $applies,
            'min'      => $min,
            'ruleMet'  => ! $applies || $min === 0 || ($women >= $min && $men >= $min),
            'label'    => self::ruleLabel($rule),
        ];
    }

    /**
     * Figma 01 and BRD C-09: one row per course with Election Rules, newest first. A course
     * whose office bearers were copied holds no election: its schedule is "Not needed" and
     * its randomisation reads "Copied from <course>".
     *
     * Progress counts draw units: each House is done when its Chief Steward is drawn, each
     * society when its Stage 2 is run.
     */
    public static function drives(string $status = 'active'): Collection
    {
        $courses = DB::table('election_rule as r')
            ->join('course_master as c', 'c.pk', '=', 'r.course_master_pk')
            ->where('c.active_inactive', $status === 'archive' ? 0 : 1)
            ->orderByDesc('c.start_year')
            ->orderByDesc('c.pk')
            ->get(['c.pk', 'c.course_name', 'c.couse_short_name', 'c.start_year', 'r.nomination_open_at', 'r.nomination_close_at']);
        if ($courses->isEmpty()) {
            return collect();
        }
        $pks = $courses->pluck('pk')->map(fn ($p) => (int) $p)->all();

        $copies = CarryForwardService::copiedCourses($status)->keyBy('coursePk');
        $orders = DB::table('appointment_order')->whereIn('course_master_pk', $pks)->where('type', 'ORIGINAL')
            ->get(['pk', 'course_master_pk', 'status'])->keyBy(fn ($o) => (int) $o->course_master_pk);
        $nominations = DB::table('election_nomination')->whereIn('course_master_pk', $pks)->where('status', 'SUBMITTED')
            ->select('course_master_pk', DB::raw('COUNT(*) as c'))->groupBy('course_master_pk')->pluck('c', 'course_master_pk');
        $runs = DB::table('election_draw_run')->whereIn('course_master_pk', $pks)->whereIn('stage', [self::CHIEF, self::STAGE2])
            ->select('course_master_pk', DB::raw('COUNT(*) as c'))->groupBy('course_master_pk')->pluck('c', 'course_master_pk');
        $anyRun = DB::table('election_draw_run')->whereIn('course_master_pk', $pks)->distinct()->pluck('course_master_pk')
            ->map(fn ($p) => (int) $p)->all();

        return $courses->map(function ($c) use ($copies, $orders, $nominations, $runs, $anyRun) {
            $pk     = (int) $c->pk;
            $short  = $c->couse_short_name ?: $c->course_name;
            $houses = ElectionSetupService::houseGroups($pk)->count();
            $socs   = self::societies($pk)->count();
            $order  = $orders->get($pk);
            $copy   = in_array($pk, $anyRun, true) ? null : $copies->get($pk);
            $done   = (int) ($runs[$pk] ?? 0);
            $total  = $houses + $socs;

            if ($copy) {
                [$state, $label] = ['COPIED', "Copied from {$copy->source}"];
            } elseif (($order->status ?? null) === 'PUBLISHED') {
                [$state, $label] = ['PUBLISHED', 'Published'];
            } elseif (in_array($pk, $anyRun, true)) {
                [$state, $label] = ['IN_PROGRESS', 'In Progress · ' . min($done, $total) . "/{$total}"];
            } else {
                [$state, $label] = ['NOT_STARTED', 'Not started'];
            }

            $window = NominationService::windowState((object) ['nomination_open_at' => $c->nomination_open_at, 'nomination_close_at' => $c->nomination_close_at]);

            return (object) [
                'coursePk'    => $pk,
                'drive'       => "Office Bearers – {$short}",
                'course'      => $short,
                'year'        => $c->start_year ? substr((string) $c->start_year, 0, 4) : '',
                'schedule'    => $copy ? 'Not needed' : [
                    NominationService::STATE_NOT_SCHEDULED => 'Not scheduled',
                    NominationService::STATE_UPCOMING      => 'Scheduled',
                    NominationService::STATE_OPEN          => 'Open',
                    NominationService::STATE_CLOSED        => 'Closed',
                ][$window] ?? '—',
                'bodies'      => "{$houses} " . ($houses === 1 ? 'House' : 'Houses') . " · {$socs} " . ($socs === 1 ? 'Society' : 'Societies'),
                'nominations' => $copy ? null : (int) ($nominations[$pk] ?? 0),
                'state'       => $state,
                'label'       => $label,
                'copied'      => (bool) $copy,
                'orderReady'  => $order !== null || in_array($pk, $anyRun, true),
            ];
        });
    }

    /** Figma 02, lower table: one row per society. */
    public static function stage2Overview(int $coursePk): Collection
    {
        return self::societies($coursePk)->map(function ($body) use ($coursePk) {
            $run   = self::bodyRun($coursePk, (int) $body->pk);
            $ready = $run ? null : self::stage2Readiness($coursePk, (int) $body->pk);
            $slots = collect(self::positions((int) $body->pk))->groupBy('title')
                ->map(fn ($g, $t) => $g->count() > 1 ? "{$t} ×{$g->count()}" : $t)->implode(', ');

            return (object) [
                'pk'        => (int) $body->pk,
                'name'      => $body->name,
                'members'   => $run
                    ? DB::table('election_draw_rank')->where('election_draw_run_pk', $run->pk)->count()
                    : $ready->members->count(),
                'positions' => $slots,
                'applies'   => $run ? null : $ready->applies,
                'run'       => $run,
                'status'    => $run ? 'Done' : ($ready->blocking ? 'Not ready' : 'Ready for Stage 2'),
            ];
        });
    }

    /** Figma 10: one society's Stage 2 screen. */
    public static function bodyBoard(int $coursePk, int $bodyPk): object
    {
        $rule = ElectionSetupService::rule($coursePk);
        $body = ElectionSetupService::bodies($coursePk)->firstWhere('pk', $bodyPk);
        $run  = self::bodyRun($coursePk, $bodyPk);

        $board = (object) [
            'rule'      => $rule,
            'body'      => $body,
            'venue'     => $body->meeting_venue ?? null,
            'stage1'    => null,
            'run'       => $run,
            'readiness' => self::stage2Readiness($coursePk, $bodyPk),
            'rows'      => collect(),
            'staff'     => self::bodyNominees($coursePk, $bodyPk),
            'employees' => [],
        ];

        if ($run) {
            $ranks = DB::table('election_draw_rank')->where('election_draw_run_pk', $run->pk)->orderBy('rank_no')->get();
            $titles = DB::table('election_responsibility')->whereIn('pk', $ranks->pluck('election_responsibility_pk')->filter())->pluck('title', 'pk');
            $members = $board->readiness->members->keyBy('pk');
            $people = NominationService::students($ranks->pluck('student_pk')->all());

            $board->rows = $ranks->map(fn ($r) => (object) [
                'rank'     => (int) $r->rank_no,
                'person'   => $people->get((int) $r->student_pk),
                'gender'   => $r->gender,
                'house'    => $members[(int) $r->student_pk]->house ?? '—',
                'runCode'  => $members[(int) $r->student_pk]->runCode ?? '—',
                'position' => $titles[$r->election_responsibility_pk] ?? 'Not allocated',
            ]);
            $board->employees = self::employeeNames([$run->run_by_employee_pk, $run->witness_employee_pk]);
        }

        return $board;
    }

    /** Figma 10: allocate a society's positions by draw order among its members. */
    public static function runStage2(int $coursePk, int $bodyPk, array $meta, ?int $userPk, bool $rerun = false): object
    {
        return DB::transaction(function () use ($coursePk, $bodyPk, $meta, $userPk, $rerun) {
            $rule = self::lockRule($coursePk);
            $body = self::societies($coursePk)->firstWhere('pk', $bodyPk);
            if (! $body) {
                self::fail('body', 'Choose a society of this course.');
            }
            if ($done = self::bodyRun($coursePk, $bodyPk)) {
                if (! $rerun) {
                    self::fail('draw', "Stage 2 has already been run for {$body->name} (Run ID {$done->run_code}). The positions are locked.");
                }
                self::refuseRerunAfterOrder($coursePk);
                self::supersede($done);
            }

            $ready = self::stage2Readiness($coursePk, $bodyPk);
            if ($ready->blocking) {
                self::fail('draw', implode(' ', $ready->blocking));
            }
            if ($ready->members->isEmpty()) {
                self::fail('draw', "{$body->name} has no members to allocate positions to.");
            }

            $meta    = self::checkMeta($rule, self::bodyNominees($coursePk, $bodyPk), $body->name, $meta, true);
            $runPk   = self::insertRun($coursePk, null, $body, self::STAGE2, $meta, $userPk);
            $members = $ready->members->keyBy('pk');

            $rows = [];
            foreach (self::shuffle($members->keys()->all(), (object) ['pk' => null, 'title' => $body->name], self::STAGE2) as $i => $studentPk) {
                $slot = $ready->slots[$i];
                $rows[] = [
                    'election_draw_run_pk'       => $runPk,
                    'election_post_pk'           => $members[$studentPk]->postPk,
                    'student_pk'                 => $studentPk,
                    'rank_no'                    => $i + 1,
                    'election_responsibility_pk' => $slot->pk,
                    'gender'                     => $members[$studentPk]->gender,
                    'outcome'                    => 'POSITION',
                    'remark'                     => $slot->title,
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

    /**
     * An open seat that a nominee of the post's draw order can take after all: the seat
     * goes to them exactly as it would have at the two-post choice (NEXT_IN_ORDER). For
     * seats left open while the rule still waited for a gender nobody could supply.
     */
    public static function passOpenSeat(int $choicePk, ?int $userPk): object
    {
        return DB::transaction(function () use ($choicePk, $userPk) {
            $choice = DB::table('election_two_post_choice')->where('pk', $choicePk)->lockForUpdate()->first();
            if (! $choice) {
                self::fail('choice', 'Choose an open seat.');
            }
            $run  = self::lockStage1Run((int) $choice->election_draw_run_pk);
            $rule = self::lockRule((int) $run->course_master_pk);

            if ($choice->replacement_via !== null) {
                self::fail('choice', 'This seat is no longer open.');
            }
            if (self::run((int) $run->course_master_pk, (int) $run->house_group_pk, self::CHIEF)) {
                self::fail('choice', 'The Chief Steward has been drawn; the Stage 1 result is final.');
            }

            $post = DB::table('election_post')->where('pk', $choice->released_post_pk)->first();
            [$next, , $skipped] = self::nextEligible($run, $rule, $post);
            if (! $next) {
                self::fail('choice', "Nobody left in the draw order for {$post->title} can take this seat; the DN/ADN adds a nomination instead.");
            }

            $name = NominationService::students([(int) $choice->student_pk])->first()->name ?? 'The OT';
            DB::table('election_draw_rank')->where('pk', $next->pk)->update([
                'seat'        => 'FILLED',
                'seat_remark' => ($skipped
                    ? 'Next eligible ' . self::genderWord((string) $next->gender) . ' (' . self::ruleLabel($rule) . ')'
                    : 'Next in order')
                    . ": takes the seat {$name} released",
            ]);
            DB::table('election_two_post_choice')->where('pk', $choice->pk)->update([
                'replacement_student_pk' => (int) $next->student_pk,
                'replacement_via'        => 'NEXT_IN_ORDER',
                'open_reason'            => null,
            ]);

            return DB::table('election_two_post_choice')->where('pk', $choice->pk)->first();
        });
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

    /**
     * Who may take an open seat (decision D-1): OTs of the House who hold no seat in the
     * run, are not in the post's draw order and did not give the seat up. When the gender
     * rule asks for a woman (or a man), only they are offered, but only while the House
     * has one free: with none left the rule cannot be met, so any free OT may take it
     * rather than the seat staying open for good.
     *
     * @return array{gender: string, needed: string, relaxed: bool, candidates: Collection}
     */
    public static function openSeatOptions(object $run, object $rule, ?object $post, object $choice, ?Collection $members = null, ?Collection $ranks = null): array
    {
        $none = ['gender' => '', 'needed' => '', 'relaxed' => false, 'candidates' => collect(), 'next' => null];
        if (! $post || $choice->replacement_via !== null) {
            return $none;
        }

        // Someone in the post's draw order can take the seat: it goes to them (passOpenSeat).
        [$nextRow] = self::nextEligible($run, $rule, $post);
        $next = $nextRow ? NominationService::students([(int) $nextRow->student_pk])->first() : null;

        $members ??= NominationService::houseMembers((int) $run->house_group_pk)->map(fn ($s) => NominationService::person($s));
        $ranks   ??= DB::table('election_draw_rank')->where('election_draw_run_pk', $run->pk)->get();

        // While the seat could pass down the post's order, its free nominees may be picked too.
        $taken = $ranks->filter(fn ($r) => in_array($r->seat, self::HOLDING, true)
                || ((int) $r->election_post_pk === (int) $post->pk && ! ($next && $r->seat === null)))
            ->pluck('student_pk')->map(fn ($p) => (int) $p)->push((int) $choice->student_pk)->flip();
        $free = collect($members)->reject(fn ($m) => $taken->has((int) $m->pk))->values();

        $needed = self::openSeatGender($run, $rule, $post, $choice);
        $match  = $needed !== '' ? $free->where('gender', $needed)->values() : $free;
        $relaxed = $needed !== '' && $match->isEmpty();

        return [
            'gender'     => $relaxed ? '' : $needed,
            'needed'     => $needed,
            'relaxed'    => $relaxed,
            'candidates' => $relaxed ? $free : $match,
            'next'       => $next,
        ];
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

    /** Run ID: RND-<course>-<house or society code>-<nn>, e.g. RND-FC101-KJ-01; numbered per code. */
    public static function nextRunCode(int $coursePk, string $code): string
    {
        $prefix = 'RND-' . self::courseCode($coursePk) . '-' . $code . '-';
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

    /** Society codes for Run IDs (Figma 10: RND-FC101-MS-01 for the Officers' Mess). */
    private const BODY_CODES = [
        "officers' mess" => 'MS', 'officers mess' => 'MS', 'society for social service' => 'SS',
        'house journal society' => 'HJ', 'alumni association' => 'AA',
    ];

    public static function bodyCode(string $name): string
    {
        $n = preg_replace('/\s+/', ' ', mb_strtolower(trim(str_replace('’', "'", $name))));

        return self::BODY_CODES[$n] ?? self::houseCode($n);
    }

    /**
     * A body's OT positions in rank order, one entry per seat: Chief Steward, Steward ×9;
     * President (PMC), Secretary, Treasurer, Member ×5. Draw position n gets entry n.
     *
     * @return array<int, object{pk:int, title:string}>
     */
    public static function positions(int $bodyPk): array
    {
        $out = [];
        $rows = DB::table('election_responsibility')
            ->where('election_body_pk', $bodyPk)
            ->where('person_type', 'OT')
            ->orderBy('rank_order')
            ->orderBy('pk')
            ->get(['pk', 'title', 'seats']);
        foreach ($rows as $r) {
            for ($i = 0; $i < (int) $r->seats; $i++) {
                $out[] = (object) ['pk' => (int) $r->pk, 'title' => $r->title];
            }
        }

        return $out;
    }

    private static function insertRun(int $coursePk, ?object $house, ?object $body, string $stage, array $meta, ?int $userPk): int
    {
        return (int) DB::table('election_draw_run')->insertGetId([
            'course_master_pk'    => $coursePk,
            'house_group_pk'      => $house ? (int) $house->pk : null,
            'election_body_pk'    => $body ? (int) $body->pk : null,
            'stage'               => $stage,
            'scope_key'           => ($house ? 'H' . $house->pk : 'B' . $body->pk) . ':' . $stage,
            'run_code'            => self::nextRunCode($coursePk, $house ? self::houseCode($house->group_name) : self::bodyCode($body->name)),
            'venue'               => $meta['venue'],
            'run_at'              => $meta['run_at'],
            'run_by_employee_pk'  => $meta['run_by'],
            'witness_employee_pk' => $meta['witness'],
            'remarks'             => $meta['remarks'],
            'locked_at'           => NominationService::now(),
            'created_by'          => $userPk,
        ], 'pk');
    }

    /**
     * Run it again: the earlier run stays on record under a superseded stage ("X" + stage)
     * with its ranks and choices, and no longer counts as the run of its House or society.
     */
    private static function supersede(object $run): void
    {
        DB::table('election_draw_run')->where('pk', $run->pk)->update([
            'stage'     => 'X' . $run->stage,
            'scope_key' => $run->scope_key . '#' . $run->pk,
        ]);
    }

    /** Office bearers are appointed from the draws once the order is published. */
    private static function refuseRerunAfterOrder(int $coursePk): void
    {
        if (AppointmentOrderService::isPublished($coursePk)) {
            self::fail('draw', 'The appointment order of this course is published; the draw can no longer be run again.');
        }
    }

    /**
     * Venue, date and time, run by, and the DN/ADN present (Figma 05). With $optional
     * every field may be left blank; a blank date and time is taken as now.
     */
    private static function checkMeta(object $rule, Collection $nominees, string $whose, array $meta, bool $optional = false): array
    {
        $venue = self::text($meta['venue'] ?? null, 255, 'venue', 'Venue');
        if ($venue === null && ! $optional) {
            self::fail('venue', 'Enter the venue of the meeting.');
        }

        $atText = trim((string) ($meta['run_at'] ?? ''));
        try {
            $at = $atText === '' ? null : Carbon::parse($atText, 'Asia/Kolkata');
        } catch (\Throwable) {
            self::fail('run_at', 'Enter a valid date and time of the draw.');
        }
        if (! $at) {
            if (! $optional) {
                self::fail('run_at', 'Enter the date and time of the draw.');
            }
            $at = NominationService::now();
        }

        $runBy = $meta['run_by'] ?? null;
        $runBy = ($runBy === null || $runBy === '') ? null : $runBy;
        if ($runBy === null && ! $optional) {
            self::fail('run_by', 'Choose who runs the draw (IT Technical Assistant).');
        }
        if ($runBy !== null && (! is_numeric($runBy) || ! DB::table('employee_master')->where('pk', (int) $runBy)->exists())) {
            self::fail('run_by', 'Choose who runs the draw (IT Technical Assistant).');
        }

        $witness = $meta['witness'] ?? null;
        $witness = is_numeric($witness) ? (int) $witness : null;
        if ($witness === null && $rule->dn_must_attend && ! $optional) {
            self::fail('witness', 'Election Rules need the DN/ADN present. Choose who is present.');
        }
        if ($witness !== null && ! $nominees->contains('pk', $witness)) {
            self::fail('witness', "Choose the DN or ADN of {$whose}, as set in Election Rules.");
        }

        return [
            'venue'   => $venue,
            'run_at'  => $at->format('Y-m-d H:i:s'),
            'run_by'  => $runBy === null ? null : (int) $runBy,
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
