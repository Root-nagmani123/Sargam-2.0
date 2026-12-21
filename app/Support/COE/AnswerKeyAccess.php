<?php

namespace App\Support\COE;

use App\Models\QuestionPaper;
use App\Models\User;

/**
 * "Who can see your answer Key" (Figma, Add Question Paper, 2026-12-17): an objective paper's
 * faculty ticks, per paper, who besides themselves sees its answer key.
 *
 *   coe        "LDC (COE Section)" = the Spatie role COE     COE's Question Paper list
 *   udc        "UDC (COE Section)" = the role UDC            COE's Question Paper list
 *   aao        "AAO (COE Section)" = the role AAO            COE's Question Paper list
 *   evaluator  "Evaluating Faculty" (the component's)        Evaluation & Marks Entry (Faculty)
 *   rajbhasha  "Rajbhasha"                                   Rajbhasha's views and Translate page
 *
 * Question Paper Approval (CC, 2026-12-21): on such a paper (QuestionPaper::isGated()) the ticked
 * users see the paper AND its key only once it is frozen (Published) and the course's Course
 * Coordinator has approved it (QuestionPaper::ccApproved()); a role not ticked never sees them on
 * COE's list. Rajbhasha still sees the paper to translate it (its key only after the approval).
 * The paper's own faculty always sees both; Super Admin too, where they reach it.
 *
 * A paper saved before the choice (`answer_key_viewers` NULL) and a descriptive paper (no key)
 * keep the rule they had: everyone on COE's list sees the paper (the key: everyone there for the
 * former), nobody else the key.
 */
class AnswerKeyAccess
{
    public const VIEWERS = [
        'coe' => 'LDC (COE Section)',
        'udc' => 'UDC (COE Section)',
        'aao' => 'AAO (COE Section)',
        'evaluator' => 'Evaluating Faculty',
        'rajbhasha' => 'Rajbhasha',
    ];

    /** The COE Section ticks and the role each stands for. */
    private const ROLES = ['coe' => 'COE', 'udc' => 'UDC', 'aao' => 'AAO'];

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

    /** The ticked groups' labels ("LDC (COE Section), Rajbhasha"). @return list<string> */
    public static function labels(QuestionPaper $paper): array
    {
        return array_values(array_map(fn (string $k) => self::VIEWERS[$k], $paper->keyViewers() ?? []));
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
     * only a ticked COE Section role, once frozen and approved by the CC; Super Admin always.
     */
    public static function paperOnCoeList(QuestionPaper $paper, ?User $user): bool
    {
        if (! $paper->isGated() || ($user && self::isSuperAdmin($user))) {
            return true;
        }

        return $paper->ccApproved() && self::hasTickedRole($paper, $user);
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

        return $paper->ccApproved() && self::hasTickedRole($paper, $user);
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

    private static function hasTickedRole(QuestionPaper $paper, ?User $user): bool
    {
        if (! $user) {
            return false;
        }
        $viewers = $paper->keyViewers() ?? [];
        foreach (self::ROLES as $key => $role) {
            if (in_array($key, $viewers, true) && $user->hasRole($role)) {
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
