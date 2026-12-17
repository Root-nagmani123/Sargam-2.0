<?php

namespace App\Support\COE;

use App\Models\QuestionPaper;
use App\Models\User;

/**
 * "Who can see your answer Key" (Figma, Add Question Paper, 2026-12-17): an objective paper's
 * faculty ticks, per paper, who besides themselves sees its answer key. Only the key: the paper's
 * own flow (faculty → Rajbhasha → freeze) is not changed by it.
 *
 *   coe        "LDC (COE Section)" = the Spatie role COE     COE's Question Paper list
 *   udc        "UDC (COE Section)" = the role UDC            COE's Question Paper list
 *   aao        "AAO (COE Section)" = the role AAO            COE's Question Paper list
 *   evaluator  "Evaluating Faculty" (the component's)        Evaluation & Marks Entry (Faculty)
 *   rajbhasha  "Rajbhasha"                                   Rajbhasha's views and Translate page
 *
 * The paper's own faculty always sees it; Super Admin too, where they reach it. A paper saved
 * before the choice (`answer_key_viewers` NULL) keeps the rule it had: everyone on COE's list,
 * nobody else.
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

    /** The ticks the editor opens with: the paper's, else (saved before the choice) those who saw it then, else none. @return list<string> */
    public static function editorTicks(?QuestionPaper $paper): array
    {
        if ($paper === null || ! $paper->answerKey()) {
            return [];
        }

        return $paper->keyViewers() ?? self::BEFORE;
    }

    /** COE's Question Paper list: the user's COE Section role was ticked (or Super Admin, or a paper saved before). */
    public static function onCoeList(QuestionPaper $paper, ?User $user): bool
    {
        $viewers = $paper->keyViewers();
        if ($viewers === null || ($user && self::isSuperAdmin($user))) {
            return true;
        }
        if (! $user) {
            return false;
        }
        foreach (self::ROLES as $key => $role) {
            if (in_array($key, $viewers, true) && $user->hasRole($role)) {
                return true;
            }
        }

        return false;
    }

    /** Rajbhasha's screens: only when ticked. */
    public static function forRajbhasha(QuestionPaper $paper): bool
    {
        return in_array('rajbhasha', $paper->keyViewers() ?? [], true);
    }

    /** Evaluation & Marks Entry: ticked, or the paper's own faculty, or Super Admin. */
    public static function forEvaluator(QuestionPaper $paper, User $user, ?int $facultyPk): bool
    {
        return in_array('evaluator', $paper->keyViewers() ?? [], true)
            || ($facultyPk !== null && (int) $paper->faculty_master_pk === $facultyPk)
            || self::isSuperAdmin($user);
    }

    private static function isSuperAdmin(User $user): bool
    {
        return $user->hasRole('Super Admin') || $user->hasRole('SuperAdmin');
    }
}
