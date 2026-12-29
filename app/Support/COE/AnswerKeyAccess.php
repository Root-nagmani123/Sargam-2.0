<?php

namespace App\Support\COE;

use App\Models\COE\SignatureMaster;
use App\Models\QuestionPaper;
use App\Models\User;
use App\Services\COE\MarksheetService;

/**
 * "Who can see your answer Key" (Figma, Add Question Paper, 2026-12-17): an objective paper's
 * faculty ticks, per paper, who besides themselves sees its answer key.
 *
 *   coe        "COE-Incharge"      = Signature Master's COE   COE's Question Paper list
 *   udc        "UDC (COE Section)" = Signature Master's UDC   COE's Question Paper list
 *   aao        "AAO (COE Section)" = Signature Master's AAO   COE's Question Paper list
 *   evaluator  "Evaluating Faculty" (the component's)        Evaluation & Marks Entry (Faculty)
 *   rajbhasha  "Rajbhasha"                                   Rajbhasha's views and Translate page
 *
 * Question Paper Approval (CC, 2026-12-21): on such a paper (QuestionPaper::isGated()) the ticked
 * users see the paper AND its key only once it is frozen (Published) and the course's Course
 * Coordinator has approved it (QuestionPaper::ccApproved()); a role not ticked never sees them on
 * COE's list. Rajbhasha still sees the paper to translate it (its key only after the approval).
 * The paper's own faculty always sees both; Super Admin too, where they reach it.
 *
 * COE Section ticks are people, not roles (2026-12-21, tester): a tick stands for whoever is the
 * Active Signature Master row of that designation **now** (MarksheetService::signatoryOf(), so
 * "COE-Incharge" / "UPPER DIVISION CLERK" / "ASSISTANT ADMINISTRATIVE OFFICER" count), matched on
 * the login's employee (user_credentials.user_id = employee_master_pk). Several Active rows: all of
 * them; none: nobody (the editor shows the tick disabled). The tick shows their names.
 *
 * A paper saved before the choice (`answer_key_viewers` NULL) and a descriptive paper (no key)
 * keep the rule they had: everyone on COE's list sees the paper (the key: everyone there for the
 * former), nobody else the key.
 */
class AnswerKeyAccess
{
    public const VIEWERS = [
        'coe' => 'COE-Incharge',
        'udc' => 'UDC (COE Section)',
        'aao' => 'AAO (COE Section)',
        'evaluator' => 'Evaluating Faculty',
        'rajbhasha' => 'Rajbhasha',
    ];

    /** The COE Section ticks and the Signature Master signatory each stands for. */
    public const PEOPLE = ['coe' => 'COE', 'udc' => 'UDC', 'aao' => 'AAO'];

    /** Signature Master's Active people per tick, read once per request (forget() drops it). */
    private static ?array $people = null;

    /** A paper saved before the choice, in the editor: those who saw it then (COE's list). */
    private const BEFORE = ['coe', 'udc', 'aao'];

    /** The posted ticks (JSON list or array), known keys only, in VIEWERS order. @return list<string> */
    public static function normalize($input): array
    {
        if (is_string($input)) {
            $input = json_decode($input, true);
        }
        $input = is_array($input) ? array_map('strval', $input) : [];

        return array_values(array_filter(array_keys(self::VIEWERS), fn (string $k) => in_array($k, $input, true)));
    }

    /** The ticked groups' labels ("UDC (COE Section) — GAURAV DUTT PANT, Rajbhasha"). @return list<string> */
    public static function labels(QuestionPaper $paper): array
    {
        return array_values(array_map(fn (string $k) => self::labelOf($k), $paper->keyViewers() ?? []));
    }

    /** A tick's label: a COE Section one with the names of its people now. */
    public static function labelOf(string $key): string
    {
        $base = self::VIEWERS[$key] ?? $key;
        if (! isset(self::PEOPLE[$key])) {
            return $base;
        }
        $names = array_column(self::people()[$key], 'name');

        return $base.' — '.($names ? implode(', ', $names) : 'Not assigned in Signature Master');
    }

    /** The ticks as the editor / Update Access show them. @return array<string, array{label: string, disabled: bool}> */
    public static function options(): array
    {
        $out = [];
        foreach (array_keys(self::VIEWERS) as $key) {
            $out[$key] = [
                'label' => self::labelOf($key),
                'disabled' => isset(self::PEOPLE[$key]) && self::people()[$key] === [],
            ];
        }

        return $out;
    }

    /**
     * Signature Master's Active people per COE Section tick.
     * @return array<string, list<array{employee: int, name: string}>>
     */
    public static function people(): array
    {
        if (self::$people !== null) {
            return self::$people;
        }
        $out = array_fill_keys(array_keys(self::PEOPLE), []);
        if (SignatureMaster::hasPersonColumn()) {
            $byTick = array_flip(self::PEOPLE);
            $rows = SignatureMaster::query()->where('active_inactive', 1)->whereNotNull('employee_master_pk')
                ->orderBy('pk')->get(['designation_name', 'person_name', 'employee_master_pk']);
            foreach ($rows as $row) {
                $tick = $byTick[MarksheetService::signatoryOf($row->designation_name) ?? ''] ?? null;
                if ($tick !== null && ! in_array((int) $row->employee_master_pk, array_column($out[$tick], 'employee'), true)) {
                    $out[$tick][] = ['employee' => (int) $row->employee_master_pk, 'name' => trim((string) $row->person_name)];
                }
            }
        }

        return self::$people = $out;
    }

    /** Drop the people read in this request (after Signature Master changes, e.g. in a test). */
    public static function forget(): void
    {
        self::$people = null;
    }

    /** The ticks the editor opens with: the paper's, else (saved before the choice) those who saw it then, else none. @return list<string> */
    public static function editorTicks(?QuestionPaper $paper): array
    {
        if ($paper === null || ! $paper->answerKey()) {
            return [];
        }

        return $paper->keyViewers() ?? self::BEFORE;
    }

    /**
     * COE's Question Paper list: may this user open the paper itself (View / Print)? A gated paper:
     * only a ticked COE Section person (Signature Master), once frozen and approved by the CC;
     * Super Admin always.
     */
    public static function paperOnCoeList(QuestionPaper $paper, ?User $user): bool
    {
        if (! $paper->isGated() || ($user && self::isSuperAdmin($user))) {
            return true;
        }

        return $paper->ccApproved() && self::isTickedPerson($paper, $user);
    }

    /**
     * What paperOnCoeList() reads of $user, as a cache key part: users with the same value see the
     * same files on COE's list ("all" = Super Admin, else the COE Section ticks they are now).
     */
    public static function coeListRights(?User $user): string
    {
        if ($user && self::isSuperAdmin($user)) {
            return 'all';
        }
        $employee = $user ? MarksheetService::employeePkOf($user) : null;

        return implode(',', $employee === null ? [] : array_keys(array_filter(self::people(),
            fn (array $people) => in_array($employee, array_column($people, 'employee'), true))));
    }

    /**
     * COE's Question Paper list: the key after the paper. A gated paper as paperOnCoeList(); a paper
     * saved before the choice: everyone here, as before; Super Admin always.
     */
    public static function onCoeList(QuestionPaper $paper, ?User $user): bool
    {
        if ($paper->keyViewers() === null || ($user && self::isSuperAdmin($user))) {
            return true;
        }

        return $paper->ccApproved() && self::isTickedPerson($paper, $user);
    }

    /** Rajbhasha's screens: the key only when ticked, and once frozen and approved by the CC. */
    public static function forRajbhasha(QuestionPaper $paper): bool
    {
        return in_array('rajbhasha', $paper->keyViewers() ?? [], true) && $paper->ccApproved();
    }

    /**
     * Evaluation & Marks Entry: the paper and its key for the paper's own faculty and Super Admin;
     * for an evaluating faculty when ticked, once frozen and approved by the CC.
     */
    public static function forEvaluator(QuestionPaper $paper, User $user, ?int $facultyPk): bool
    {
        return ($facultyPk !== null && (int) $paper->faculty_master_pk === $facultyPk)
            || self::isSuperAdmin($user)
            || (in_array('evaluator', $paper->keyViewers() ?? [], true) && $paper->ccApproved());
    }

    /** Question Paper / Answer Key View (2026-12-22): its menu's permission, given by person (menuPermissionsOf()), not by role. */
    public const VIEW_MENU_PERMISSION = 'coe_question_paper_key_view';

    /** Who counts as Rajbhasha for the "Rajbhasha" tick. */
    public const RAJBHASHA_PERMISSION = 'coe_my_question_paper_rajbhasha';

    /**
     * The ticks $user stands for: COE-Incharge / UDC / AAO when they are that Active Signature Master
     * person now, `rajbhasha` when they hold Rajbhasha's page. Evaluating Faculty is not here (they
     * have the Answer Key on Evaluation & Marks Entry). @return list<string>
     */
    public static function ticksOf(?User $user): array
    {
        if (! $user) {
            return [];
        }
        $out = [];
        $employee = MarksheetService::employeePkOf($user);
        if ($employee !== null) {
            foreach (self::people() as $key => $people) {
                if (in_array($employee, array_column($people, 'employee'), true)) {
                    $out[] = $key;
                }
            }
        }
        if ($user->getAllPermissions()->pluck('name')->contains(self::RAJBHASHA_PERMISSION)) {
            $out[] = 'rajbhasha';
        }

        return $out;
    }

    /** May $user open Question Paper / Answer Key View: Super Admin, or someone a faculty can tick. */
    public static function opensKeyView(?User $user): bool
    {
        return $user !== null && (self::isSuperAdmin($user) || self::ticksOf($user) !== []);
    }

    /**
     * Question Paper / Answer Key View: does $user see this paper and its key there? Frozen and
     * approved by the CC, and $user is one of those ticked (Super Admin: every such paper).
     */
    public static function onKeyView(QuestionPaper $paper, User $user): bool
    {
        if (! $paper->ccApproved()) {
            return false;
        }

        return self::isSuperAdmin($user) || array_intersect($paper->keyViewers() ?? [], self::ticksOf($user)) !== [];
    }

    /** Sidebar menus a user gets as a person, not through a role (merged into their permission names). @return list<string> */
    public static function menuPermissionsOf(?User $user): array
    {
        return self::opensKeyView($user) ? [self::VIEW_MENU_PERMISSION] : [];
    }

    /** Is $user one of the people (Signature Master, now) of a ticked COE Section tick? */
    private static function isTickedPerson(QuestionPaper $paper, ?User $user): bool
    {
        $employee = $user ? MarksheetService::employeePkOf($user) : null;
        if ($employee === null) {
            return false;
        }
        $viewers = $paper->keyViewers() ?? [];
        foreach (self::people() as $key => $people) {
            if (in_array($key, $viewers, true) && in_array($employee, array_column($people, 'employee'), true)) {
                return true;
            }
        }

        return false;
    }

    private static function isSuperAdmin(User $user): bool
    {
        return $user->hasRole('Super Admin') || $user->hasRole('SuperAdmin');
    }
}
