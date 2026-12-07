<?php

namespace App\Http\Controllers\Admin\Master;

use App\Http\Controllers\Concerns\AuditsClubSocietyActions;
use App\Http\Controllers\Controller;
use App\Services\ClubSociety\ElectionSetupService as Setup;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Communications -> Club/ Society -> Election Rules (Club/ Society Election, Phase 0).
 *
 * One screen per course: the rules (Figma R1, cards 1-7) plus the bodies' staff.
 * Anyone holding the `election_rules` menu permission can open it read-only; every
 * write route is also behind EnsureClubSocietySuperAdmin (BRD BR-01), so the
 * `$canEdit` flag passed to the view only hides controls the server refuses anyway.
 *
 * All rules live in ElectionSetupService; this controller validates input shape,
 * calls it and audits.
 */
class ElectionRulesController extends Controller
{
    use AuditsClubSocietyActions;

    public function index(Request $request)
    {
        $coursePk = $this->coursePkOrNull($request->query('course'));
        $courses  = $this->courseOptions();

        $data = [
            'courses'        => $courses,
            'coursePk'       => $coursePk,
            'courseLabel'    => $coursePk ? optional($courses->firstWhere('pk', $coursePk))->label : null,
            'copySources'    => $this->coursesWithRules($coursePk),
            'canEdit'        => (bool) isSidebarPrivilegedUser(),
            'rule'           => null,
        ];

        if ($coursePk) {
            $rule = Setup::rule($coursePk);
            $data['rule']        = $rule;
            $data['houseGroups'] = Setup::houseGroups($coursePk);

            if ($rule) {
                // Societies and their positions follow the mappings until nominations open
                // (QA sheet 17, 18). Only the Super Admin's visit writes; others see the last sync.
                if ($data['canEdit'] && ! Setup::isLocked($rule)) {
                    Setup::syncSocieties($coursePk);
                }

                $bodies = Setup::bodies($coursePk);
                $staff  = Setup::staffDrafts($coursePk);

                $data += [
                    'locked'      => Setup::isLocked($rule),
                    'published'   => Setup::hasPublishedOfficeBearers($coursePk),
                    'bodies'      => $bodies,
                    'resps'       => Setup::responsibilities($coursePk),
                    'posts'       => Setup::posts($coursePk),
                    'members'     => Setup::membersByBody($coursePk),
                    'problems'    => Setup::seatProblems($coursePk),
                    'totals'      => Setup::totals($coursePk),
                    'staff'       => $staff,
                    'employees'   => $this->employeeLabels(
                        $staff->pluck('employee_pk')->push($rule->draw_run_by_employee_pk)->filter()->all()
                    ),
                    'assistants'  => self::technicalAssistants($rule->draw_run_by_employee_pk ? (int) $rule->draw_run_by_employee_pk : null),
                    'mappingUrl'  => route('master.club.society.role.programme.mapping.index'),
                    'programmeMappingUrl' => route('master.club.society.programme.mapping.index'),
                    'updatedBy'   => $this->userName($rule->updated_by),
                    'copiedFrom'  => $rule->copied_from_course_pk
                        ? optional($courses->firstWhere('pk', (int) $rule->copied_from_course_pk))->label
                        : null,
                ];
            }
        }

        return view('admin.master.election_rules.index', $data);
    }

    /** "Set up with defaults": the 100th FC structure (BRD section 4). */
    public function setup(Request $request, $course)
    {
        $coursePk = $this->coursePkOrFail($course);

        Setup::createDefaults($coursePk, Auth::id());
        $this->auditClubSociety('election_rules.setup_defaults', ['course_master_pk' => $coursePk]);

        return $this->done($coursePk, 'Election Rules created from the default set-up. Review each card and save.');
    }

    /** "Copy from <course>" (Figma R1). */
    public function copy(Request $request, $course)
    {
        $coursePk = $this->coursePkOrFail($course);
        $validated = $request->validate([
            'copy_from' => ['required', 'integer', Rule::exists('election_rule', 'course_master_pk')],
        ], ['copy_from.required' => 'Choose a course to copy from.']);

        Setup::copyFrom((int) $validated['copy_from'], $coursePk, Auth::id());
        $this->auditClubSociety('election_rules.copy', [
            'course_master_pk' => $coursePk,
            'copied_from'      => (int) $validated['copy_from'],
        ]);

        return $this->done($coursePk, 'Election Rules copied. The nomination window and staff are not copied: set them for this course.');
    }

    public function save(Request $request, $course)
    {
        $coursePk = $this->coursePkOrFail($course);
        $rule     = Setup::rule($coursePk);
        if (! $rule) {
            abort(404, 'This course has no Election Rules yet.');
        }

        $locked = Setup::isLocked($rule);
        $card7  = [
            'revised_order_on_change' => ['nullable', 'boolean'],
            'notify_on_change'        => ['nullable', 'boolean'],
            'carry_forward_mode'      => ['required', Rule::in(Setup::CARRY_MODES)],
        ];

        $validated = $request->validate($locked ? $card7 : $card7 + [
            'max_nominations_per_ot'  => ['required', 'integer', 'min:1', 'max:10'],
            'nomination_open_at'      => ['nullable', 'date_format:Y-m-d\TH:i', 'required_with:nomination_close_at'],
            'nomination_close_at'     => ['nullable', 'date_format:Y-m-d\TH:i', 'required_with:nomination_open_at', 'after:nomination_open_at'],
            'shortfall_mode'          => ['required', Rule::in(Setup::SHORTFALL_MODES)],
            'gender_rule_enabled'     => ['nullable', 'boolean'],
            'gender_min_divisor'      => ['required', 'integer', Rule::in(array_keys(Setup::GENDER_DIVISORS))],
            'two_post_mode'           => ['required', Rule::in(Setup::TWO_POST_MODES)],
            // An active Technical Assistant, or the one already saved (QA sheet 19).
            'draw_run_by_employee_pk' => ['nullable', 'integer', Rule::in(array_keys(self::technicalAssistants(
                $rule->draw_run_by_employee_pk ? (int) $rule->draw_run_by_employee_pk : null
            )))],
            'dn_must_attend'          => ['nullable', 'boolean'],
            'members_must_attend'     => ['nullable', 'boolean'],

            'posts'                   => ['present', 'array', 'max:30'],
            'posts.*.pk'              => ['nullable', 'integer'],
            'posts.*.delete'          => ['nullable', 'boolean'],
            'posts.*.title'           => ['exclude_if:posts.*.delete,1', 'required', 'string', 'max:100'],
            'posts.*.seats_per_house' => ['exclude_if:posts.*.delete,1', 'required', 'integer', 'min:1', 'max:50'],
            'posts.*.feeds'           => ['exclude_if:posts.*.delete,1', 'required', 'string', 'max:20'],
            'posts.*.gender_rule'     => ['exclude_if:posts.*.delete,1', 'required', Rule::in(Setup::GENDER_SCOPES)],

            'positions'               => ['present', 'array', 'max:100'],
            'positions.*.pk'          => ['nullable', 'integer'],
            'positions.*.body_pk'     => ['nullable', 'integer'],
            'positions.*.delete'      => ['nullable', 'boolean'],
            'positions.*.title'       => ['exclude_if:positions.*.delete,1', 'required', 'string', 'max:100'],
            'positions.*.seats'       => ['exclude_if:positions.*.delete,1', 'required', 'integer', 'min:1', 'max:99'],
        ], [
            'nomination_close_at.after' => 'Nominations must close after they open.',
            'draw_run_by_employee_pk.in' => 'Choose an employee of the Computer section from the list.',
            'posts.*.title.required'    => 'Enter the post name.',
            'positions.*.title.required'=> 'Enter the position name.',
        ]);

        foreach (['nomination_open_at', 'nomination_close_at'] as $field) {
            if (! empty($validated[$field])) {
                $validated[$field] = Carbon::createFromFormat('Y-m-d\TH:i', $validated[$field])->format('Y-m-d H:i:00');
            }
        }

        Setup::save($coursePk, $validated, Auth::id(), $locked);
        $this->auditClubSociety('election_rules.save', [
            'course_master_pk' => $coursePk,
            'locked'           => $locked,
        ]);

        return $this->done($coursePk, $locked
            ? 'Saved. Nominations have opened, so only "After the order is published" was changed.'
            : 'Election Rules saved.');
    }

    public function saveStaff(Request $request, $course)
    {
        $coursePk = $this->coursePkOrFail($course);
        if (! Setup::rule($coursePk)) {
            abort(404, 'This course has no Election Rules yet.');
        }

        $validated = $request->validate([
            'staff'   => ['present', 'array', 'max:200'],
            'staff.*' => ['nullable', 'integer'],
        ]);

        Setup::saveStaff($coursePk, $validated['staff'], Auth::id());
        $this->auditClubSociety('election_rules.save_staff', [
            'course_master_pk' => $coursePk,
            'appointed'        => count(array_filter($validated['staff'])),
        ]);

        return $this->done($coursePk, 'Staff saved. They appear in the appointment order when it is published.', 'staff');
    }

    /** Select2 source for the staff and "Draw is run by" pickers: active employees only. */
    public function employees(Request $request)
    {
        $term = trim((string) $request->query('q', ''));

        $query = DB::table('employee_master')
            ->where('status', 1)
            ->orderBy('first_name')
            ->limit(20);

        if ($term !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term) . '%';
            $query->where(function ($q) use ($like) {
                $q->where('first_name', 'like', $like)
                  ->orWhere('last_name', 'like', $like)
                  ->orWhere('emp_id', 'like', $like);
            });
        }

        $results = $query->get(['pk', 'first_name', 'middle_name', 'last_name', 'emp_id'])
            ->map(fn ($e) => [
                'id'   => (int) $e->pk,
                'text' => self::personName($e) . ($e->emp_id ? " · {$e->emp_id}" : ''),
            ]);

        return response()->json(['results' => $results]);
    }

    // ---------------------------------------------------------------- helpers

    /**
     * "Draw is run by" choices (QA sheet 19): the active employees of the Computer
     * section (a department whose name starts with "Computer", such as Computer
     * Centre) and any active employee whose designation is Technical Assistant, by
     * name, plus the employee already saved so an existing choice still shows and saves.
     * Matched by name, not pk, so it holds on every database.
     *
     * @return array<int, string> employee pk => label
     */
    public static function technicalAssistants(?int $keepPk = null): array
    {
        $byDepartment  = Schema::hasTable('department_master') && Schema::hasColumn('employee_master', 'department_master_pk');
        $byDesignation = Schema::hasTable('designation_master') && Schema::hasColumn('employee_master', 'designation_master_pk');

        $list = [];
        if ($byDepartment || $byDesignation) {
            $list = DB::table('employee_master as e')
                ->when($byDepartment, fn ($q) => $q->leftJoin('department_master as dm', 'dm.pk', '=', 'e.department_master_pk'))
                ->when($byDesignation, fn ($q) => $q->leftJoin('designation_master as d', 'd.pk', '=', 'e.designation_master_pk'))
                ->where('e.status', 1)
                ->where(function ($q) use ($byDepartment, $byDesignation) {
                    if ($byDepartment) {
                        $q->orWhereRaw('UPPER(TRIM(dm.department_name)) LIKE ?', ['COMPUTER%']);
                    }
                    if ($byDesignation) {
                        $q->orWhereRaw('UPPER(TRIM(d.designation_name)) = ?', ['TECHNICAL ASSISTANT']);
                    }
                })
                ->orderBy('e.first_name')->orderBy('e.last_name')
                ->get(['e.pk', 'e.first_name', 'e.middle_name', 'e.last_name', 'e.emp_id'])
                ->mapWithKeys(fn ($e) => [(int) $e->pk => self::personName($e) . ($e->emp_id ? " · {$e->emp_id}" : '')])
                ->all();
        }

        if ($keepPk && ! isset($list[$keepPk])) {
            $e = DB::table('employee_master')->where('pk', $keepPk)->first(['pk', 'first_name', 'middle_name', 'last_name']);
            if ($e) {
                $list[$keepPk] = self::personName($e);
            }
        }

        return $list;
    }

    private function done(int $coursePk, string $message, string $anchor = '')
    {
        return redirect()
            ->to(route('master.election.rules.index', ['course' => $coursePk]) . ($anchor ? "#{$anchor}" : ''))
            ->with('success', $message);
    }

    private function coursePkOrNull($value): ?int
    {
        if (! is_scalar($value) || ! ctype_digit((string) $value)) {
            return null;
        }

        return DB::table('course_master')->where('pk', (int) $value)->exists() ? (int) $value : null;
    }

    private function coursePkOrFail($value): int
    {
        $pk = $this->coursePkOrNull($value);
        if ($pk === null) {
            throw ValidationException::withMessages(['course' => 'Choose a course.']);
        }

        return $pk;
    }

    /** Active courses, newest first, labelled the way the other Club/ Society screens label them. */
    private function courseOptions()
    {
        return DB::table('course_master')
            ->where('active_inactive', 1)
            ->orderByDesc('start_year')
            ->orderBy('course_name')
            ->get(['pk', 'course_name', 'couse_short_name'])
            ->map(fn ($c) => (object) [
                'pk'    => (int) $c->pk,
                'label' => $c->couse_short_name ?: $c->course_name,
            ]);
    }

    /** Courses that have rules to copy from, any status, newest first. */
    private function coursesWithRules(?int $exceptPk)
    {
        return DB::table('election_rule as r')
            ->join('course_master as c', 'c.pk', '=', 'r.course_master_pk')
            ->when($exceptPk, fn ($q) => $q->where('r.course_master_pk', '!=', $exceptPk))
            ->orderByDesc('c.start_year')
            ->get(['c.pk', 'c.course_name', 'c.couse_short_name'])
            ->map(fn ($c) => (object) [
                'pk'    => (int) $c->pk,
                'label' => $c->couse_short_name ?: $c->course_name,
            ]);
    }

    /** @return array<int, string> employee pk => full name */
    private function employeeLabels(array $pks): array
    {
        if (! $pks) {
            return [];
        }

        return DB::table('employee_master')
            ->whereIn('pk', array_unique($pks))
            ->get(['pk', 'first_name', 'middle_name', 'last_name'])
            ->mapWithKeys(fn ($e) => [(int) $e->pk => self::personName($e)])
            ->all();
    }

    private function userName($userPk): ?string
    {
        if (! $userPk) {
            return null;
        }

        $u = DB::table('user_credentials')->where('pk', $userPk)->first(['first_name', 'last_name']);

        return $u ? (self::personName($u) ?: null) : null;
    }

    private static function personName(object $e): string
    {
        return trim(preg_replace('/\s+/', ' ', implode(' ', [$e->first_name ?? '', $e->middle_name ?? '', $e->last_name ?? ''])));
    }
}
