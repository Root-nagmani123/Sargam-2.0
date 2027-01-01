<?php

namespace App\Services\COE;

use App\Http\Controllers\Admin\COE\VenueAllocationController;
use App\Models\COE\EvaluationMark;
use App\Models\COE\SeatPlan;
use App\Models\COE\SignatureMaster;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * COE → Duty Pay (2026-12-30): rates, payment rules, the invigilation duties and evaluation work they
 * price, and the payments COE marks.
 *
 *  - Duties come from Venue Allocation: one **session** = one person in one role in one room of a
 *    **frozen** seating plan (coe_seat_plan_venue_invigilator_members; a faculty row reads as the
 *    faculty's employee). Notified on = the freeze (published_at). There is no invigilator attendance,
 *    so a session is **completed** once its exam date (component's, else the plan's) has passed;
 *    Cancel Duty already removes the person (decided 2026-12-30).
 *  - Evaluation: one **answer sheet** = one approved, not-absent mark a faculty entered
 *    (coe_evaluation_marks.evaluated_by_faculty_pk, status Approved or Faculty-approved), every subject
 *    at the one Evaluation rate.
 *  - Rate of a duty = the role's rate with the latest effective_from on or before the duty's date
 *    (notified on for a session, approved on for a script). A Deactivated rate prices only dates before
 *    its deactivation; a role without a rate pays 0 and is flagged.
 */
class DutyPayService
{
    /**
     * Evaluation pay (answer sheets from Result Entry) on or off. On (turned off and on again 2026-12-31). Off: Duty Pay
     * holds Venue Allocation's roles only; the rate dropdown, filters and Honorarium leave evaluation out.
     * Its code and any rates saved for it are kept; set true to bring it back.
     */
    public const WITH_EVALUATION = true;

    /**
     * Evaluation duties (priced per answer sheet from Result Entry). The invigilation duties are not
     * listed here: they are Venue Allocation's roles, see roles().
     */
    private const EVALUATION_ROLES = [
        // One extra role besides Venue Allocation's (decided 2026-12-31): every subject, Hindi included.
        'evaluation' => ['label' => 'Evaluation (answer sheets)', 'css' => 'inv', 'kind' => 'script'],
    ];

    /** Badge colour of the known invigilation roles; a role added later in Venue Allocation gets 'asst'. */
    private const ROLE_CSS = ['chief' => 'chief', 'assistant' => 'asst', 'mts' => 'mts'];

    /**
     * Duty roles that take a rate, in display order: every invigilator role of Venue Allocation
     * (VenueAllocationController::INVIGILATOR_ROLES, same key and label, per session), then the
     * evaluation roles (per script). A role added in Venue Allocation shows here, in the rates,
     * reports and filters, without a change in Duty Pay.
     *
     * @return array<string, array{label:string, css:string, kind:string}>
     */
    public static function roles(): array
    {
        $out = [];
        foreach (VenueAllocationController::INVIGILATOR_ROLES as $key => $def) {
            $out[$key] = ['label' => $def['label'], 'css' => self::ROLE_CSS[$key] ?? 'asst', 'kind' => 'session'];
        }

        return self::WITH_EVALUATION ? $out + self::EVALUATION_ROLES : $out;
    }

    /** @return list<string> Venue Allocation's invigilator role keys (coe_seat_plan_venue_invigilator_members.role). */
    public static function invigilationRoles(): array
    {
        return array_keys(VenueAllocationController::INVIGILATOR_ROLES);
    }

    /** Label of a role; a key no longer offered (e.g. removed from Venue Allocation) reads as itself. */
    public static function roleLabel(string $key): string
    {
        return self::roles()[$key]['label'] ?? ucwords(str_replace('_', ' ', $key));
    }

    /** Payment status of a person's pay for a month (coe_duty_payments.status); no row = Not updated. */
    public const PAY_PAID = 1;

    public const PAY_PENDING = 2;

    public const PAY_UNPAID = 3;

    public const PAYMENT_STATUSES = [self::PAY_PAID => 'Paid', self::PAY_PENDING => 'Pending', self::PAY_UNPAID => 'Unpaid'];

    public const NOT_UPDATED = 'Not updated';

    /** Mark Paid: payment modes offered. */
    public const PAYMENT_MODES = ['Bank transfer (NEFT)', 'Bank transfer (RTGS)', 'Cheque', 'Cash', 'PFMS'];

    /** Mark Unpaid: reasons offered (Other = typed). */
    public const UNPAID_REASONS = ['Payment on hold – budget not released', 'Bank details missing', 'Not payable – absent from duty', 'Duty disputed – under verification'];

    /** key => [label, help, kind it fits]. */
    public const PAY_BASES = [
        'session_completed' => ['Per session', 'completed sessions only', 'session'],
        'session_notified' => ['Per session', 'all notified sessions', 'session'],
        'script' => ['Per answer sheet', 'approved marks only', 'script'],
    ];

    /** key => [title, help, default]. Only pay_completed_only changes an amount today. */
    public const RULES = [
        'pay_completed_only' => ['Pay only completed sessions', 'Sessions whose exam date has not passed are not paid', '1'],
        'partial_half' => ['Allow partial pay for half sessions', 'Pay 50% when duty is less than half of the session (needs invigilator attendance, not recorded yet)', '0'],
        'lock_on_sign' => ['Lock rates once a report is signed', 'Signed Invigilation Duty / Honorarium reports keep the rate used', '1'],
        'show_rate_on_notification' => ['Show rate on duty notification', 'Duty notification shows role and rate per session', '1'],
        'session_hours' => ['Session length', 'Up to', '3'],
    ];

    public const SESSION_HOURS = ['2', '3', '4', '6'];

    public const STATUS_ACTIVE = 1;

    public const STATUS_ARCHIVED = 2;

    public const STATUS_DEACTIVATED = 0;

    /** @var array<string, Collection>|null role => its Active / Archived rates, newest effective first */
    private ?array $priced = null;

    private ?array $rulesCache = null;

    /** sessions() per filter, for this request: one page asks for the same month several times. */
    private array $sessionsCache = [];

    /* ───────────────────────── Rates ───────────────────────── */

    /** Rates of one status (Active / Archived / Deactivated), role order, each with its role's "applicable to". */
    public function rates(int $status, ?string $role = null): Collection
    {
        $order = array_flip(array_keys(self::roles()));
        $applicable = $this->applicableTo();

        return DB::table('coe_duty_rates as r')
            ->leftJoin('coe_duty_rates as n', 'n.pk', '=', 'r.replaced_by_pk')
            // who replaced it; a Deactivated rate: who deactivated it
            ->leftJoin('user_credentials as uc', 'uc.pk', '=', DB::raw('COALESCE(n.created_by, r.modified_by)'))
            ->where('r.status', $status)
            ->whereIn('r.duty_role', array_keys(self::roles()))
            ->when($role, fn ($q) => $q->where('r.duty_role', $role))
            ->orderByDesc('r.effective_from')->orderByDesc('r.pk')
            ->get(['r.*', 'n.rate as new_rate', 'n.effective_from as new_from', 'uc.first_name as by_first', 'uc.last_name as by_last'])
            ->map(function ($r) use ($applicable) {
                $r->applicable = $applicable[$r->duty_role] ?? '';
                $r->role = self::roles()[$r->duty_role];
                $r->basis = self::PAY_BASES[$r->pay_basis] ?? [$r->pay_basis, '', ''];
                $r->approved_by = trim($r->by_first.' '.$r->by_last);

                return $r;
            })
            ->sortBy(fn ($r) => $order[$r->duty_role])
            ->values();
    }

    /** @var array<string, string>|null */
    private ?array $applicableCache = null;

    /**
     * Who each role applies to, read from Venue Allocation's own rules (VenueAllocationController::
     * INVIGILATOR_ROLES: employee groups for Chief, designations for Assistant / MTS), so the two never
     * disagree. Evaluation roles: the faculty who evaluate. Shown only; not chosen per rate.
     *
     * @return array<string, string> role => text
     */
    public function applicableTo(): array
    {
        if ($this->applicableCache !== null) {
            return $this->applicableCache;
        }
        $defs = VenueAllocationController::INVIGILATOR_ROLES;
        $groupPks = array_merge(...array_map(fn ($d) => $d['groups'] ?? [], array_values($defs)));
        $desigPks = array_merge(...array_map(fn ($d) => $d['designations'] ?? [], array_values($defs)));
        $groups = $groupPks ? DB::table('employee_group_master')->whereIn('pk', $groupPks)->pluck('emp_group_name', 'pk')->all() : [];
        $desigs = $desigPks ? DB::table('designation_master')->whereIn('pk', $desigPks)->pluck('designation_name', 'pk')->all() : [];
        $tidy = function ($name) {
            $name = trim((string) $name);

            return $name === strtoupper($name) ? ucwords(strtolower($name)) : $name;
        };
        $names = fn (array $pks, array $from) => implode(', ', array_filter(array_map(
            fn ($pk) => isset($from[$pk]) ? $tidy($from[$pk]) : null, $pks)));

        $out = [];
        foreach ($defs as $role => $d) {
            $out[$role] = implode('; ', array_filter([
                isset($d['groups']) ? trim($names($d['groups'], $groups).' employees') : null,
                isset($d['designations']) ? $names($d['designations'], $desigs) : null,
            ]));
        }
        $out['evaluation'] = 'Faculty who evaluate the answer sheets';

        return $this->applicableCache = $out;
    }

    /**
     * Save a rate. The Active rate with the same effective date, rate and pay basis only gets its
     * remarks changed; otherwise the new rate becomes Active and the role's old one is Archived, so it
     * shows in the history (it keeps pricing duties dated before the new effective date; with the same
     * effective date, a correction, it prices nothing any more).
     *
     * @param  array{pk?: int|null, duty_role: string, rate: numeric, pay_basis: string, effective_from: string, remarks?: string|null}  $in
     */
    public function saveRate(array $in, ?int $userPk): object
    {
        $role = (string) $in['duty_role'];
        $kind = self::roles()[$role]['kind'] ?? null;
        if ($kind === null) {
            throw ValidationException::withMessages(['duty_role' => 'Pick a duty role.']);
        }
        if ((self::PAY_BASES[$in['pay_basis']][2] ?? null) !== $kind) {
            throw ValidationException::withMessages(['pay_basis' => 'This pay basis does not fit '.self::roleLabel($role).'.']);
        }
        $from = Carbon::parse($in['effective_from'])->toDateString();
        $now = now();

        $row = DB::transaction(function () use ($in, $role, $from, $userPk, $now) {
            $current = DB::table('coe_duty_rates')->where('duty_role', $role)->where('status', self::STATUS_ACTIVE)
                ->lockForUpdate()->first();
            $values = [
                'rate' => round((float) $in['rate'], 2),
                'pay_basis' => $in['pay_basis'],
                'remarks' => trim((string) ($in['remarks'] ?? '')) ?: null,
            ];

            // Only the remarks changed: kept in place, nothing for the history.
            if ($current && $current->effective_from === $from
                && round((float) $current->rate, 2) === $values['rate'] && $current->pay_basis === $values['pay_basis']) {
                DB::table('coe_duty_rates')->where('pk', $current->pk)
                    ->update($values + ['modified_by' => $userPk, 'modified_date' => $now]);

                return $current->pk;
            }
            if ($current && $from < $current->effective_from) {
                throw ValidationException::withMessages(['effective_from' => 'A new rate must take effect after the current rate ('
                    .Carbon::parse($current->effective_from)->format('d M Y').'). To correct the current rate, keep its effective date.']);
            }

            $pk = DB::table('coe_duty_rates')->insertGetId($values + [
                'duty_role' => $role, 'effective_from' => $from, 'status' => self::STATUS_ACTIVE,
                'created_by' => $userPk, 'created_date' => $now,
            ]);
            if ($current) {
                DB::table('coe_duty_rates')->where('pk', $current->pk)->update([
                    'status' => self::STATUS_ARCHIVED, 'replaced_by_pk' => $pk, 'modified_by' => $userPk, 'modified_date' => $now,
                ]);
            }

            return $pk;
        });
        $this->priced = null;
        $this->sessionsCache = [];

        return DB::table('coe_duty_rates')->where('pk', $row)->first();
    }

    /** Deactivate an Active rate: from today the role has no rate (duties price at 0, flagged) until a new one is saved. */
    public function deactivate(int $pk, ?int $userPk): bool
    {
        $this->priced = null;
        $this->sessionsCache = [];

        return DB::table('coe_duty_rates')->where('pk', $pk)->where('status', self::STATUS_ACTIVE)
            ->update(['status' => self::STATUS_DEACTIVATED, 'modified_by' => $userPk, 'modified_date' => now()]) > 0;
    }

    /**
     * Activate a Deactivated rate again: the same rate is saved anew from its own effective date (also for
     * duties notified while it was off), and the deactivated row stays, so the history keeps it. Only while
     * the role has no Active rate.
     */
    public function activate(int $pk, ?int $userPk): object
    {
        return DB::transaction(function () use ($pk, $userPk) {
            $old = DB::table('coe_duty_rates')->where('pk', $pk)->where('status', self::STATUS_DEACTIVATED)->lockForUpdate()->first();
            if (! $old) {
                throw ValidationException::withMessages(['rate' => 'Only a deactivated rate can be activated.']);
            }
            if (DB::table('coe_duty_rates')->where('duty_role', $old->duty_role)->where('status', self::STATUS_ACTIVE)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['rate' => self::roleLabel($old->duty_role)
                    .' already has an active rate. Deactivate it first, or use Edit to change it.']);
            }

            return $this->saveRate((array) $old, $userPk);
        });
    }

    /**
     * The rate row pricing $role on $date (Y-m-d), or null: the latest effective_from on or before the
     * date. A Deactivated rate still prices dates before the day it was deactivated, and nothing after
     * (an older Archived rate does not come back); a rate saved after the deactivation does, also with
     * an earlier effective date.
     */
    public function rateOn(string $role, ?string $date): ?object
    {
        if ($this->priced === null) {
            $this->priced = DB::table('coe_duty_rates')
                ->orderByDesc('effective_from')->orderByDesc('pk')->get()
                ->groupBy('duty_role')->all();
        }
        $date ??= now()->toDateString();
        $after = 0;   // pk of a rate deactivated by then: only rates saved after it count
        foreach ($this->priced[$role] ?? [] as $rate) {
            if ($rate->effective_from > $date || $rate->pk < $after) {
                continue;
            }
            if ((int) $rate->status === self::STATUS_DEACTIVATED
                && $date >= substr((string) ($rate->modified_date ?? $rate->created_date), 0, 10)) {
                $after = (int) $rate->pk;

                continue;
            }

            return $rate;
        }

        return null;
    }

    /* ───────────────────────── Rules ───────────────────────── */

    /** key => value, defaults for keys never saved. */
    public function rules(): array
    {
        if ($this->rulesCache === null) {
            $saved = DB::table('coe_duty_pay_rules')->pluck('rule_value', 'rule_key')->all();
            $this->rulesCache = array_map(fn ($def) => $def[2], self::RULES);
            foreach ($saved as $k => $v) {
                if (isset(self::RULES[$k])) {
                    $this->rulesCache[$k] = (string) $v;
                }
            }
        }

        return $this->rulesCache;
    }

    public function saveRules(array $in, ?int $userPk): void
    {
        $now = now();
        foreach (self::RULES as $key => $def) {
            $value = $key === 'session_hours'
                ? (in_array((string) ($in[$key] ?? ''), self::SESSION_HOURS, true) ? (string) $in[$key] : $def[2])
                : (! empty($in[$key]) ? '1' : '0');
            DB::table('coe_duty_pay_rules')->updateOrInsert(['rule_key' => $key], ['rule_value' => $value, 'modified_by' => $userPk, 'modified_date' => $now]);
        }
        $this->rulesCache = null;
        $this->sessionsCache = [];
    }

    /* ───────────────────────── Invigilation sessions ───────────────────────── */

    /**
     * One entry per session on a frozen plan, priced.
     *
     * @param  array{month?: string|null, course?: int|null, drive?: int|null, role?: string|null}  $f
     */
    public function sessions(array $f = []): Collection
    {
        $f = array_filter(array_intersect_key($f, array_flip(['month', 'course', 'drive', 'role'])));
        ksort($f);
        $key = json_encode($f);

        return $this->sessionsCache[$key] ??= $this->loadSessions($f);
    }

    private function loadSessions(array $f): Collection
    {
        $day = 'DATE(COALESCE(dcm.exam_date, sp.exam_date))';
        $month = $f['month'] ?? null;
        $payCompletedOnly = $this->rules()['pay_completed_only'] === '1';
        $today = now()->toDateString();

        return DB::table('coe_seat_plan_venue_invigilator_members as inv')
            ->join('coe_seat_plan_venues as spv', 'spv.pk', '=', 'inv.seat_plan_venue_pk')
            ->join('coe_seat_plans as sp', 'sp.pk', '=', 'spv.seat_plan_pk')
            ->join('course_master as cm', 'cm.pk', '=', 'sp.course_master_pk')
            ->leftJoin('examination_drive_component_maps as dcm', 'dcm.id', '=', 'sp.examination_drive_component_map_id')
            ->leftJoin('examination_drives as ed', 'ed.id', '=', 'dcm.examination_drive_id')
            ->leftJoin('faculty_master as fm', 'fm.pk', '=', 'inv.faculty_pk')
            ->where('sp.status', SeatPlan::STATUS_PUBLISHED)
            ->whereIn('inv.role', self::invigilationRoles())
            ->whereRaw('COALESCE(inv.employee_pk, fm.employee_master_pk) IS NOT NULL')
            ->when($month, fn ($q) => $q->whereRaw("DATE_FORMAT($day, '%Y-%m') = ?", [$month]))
            ->when($f['course'] ?? null, fn ($q, $c) => $q->where('sp.course_master_pk', $c))
            ->when($f['drive'] ?? null, fn ($q, $d) => $q->where('dcm.examination_drive_id', $d))
            ->when($f['role'] ?? null, fn ($q, $r) => $q->where('inv.role', $r))
            ->orderByRaw("$day")
            ->get([
                DB::raw('COALESCE(inv.employee_pk, fm.employee_master_pk) as person'), 'inv.role', 'spv.pk as room',
                DB::raw("$day as day"), DB::raw('DATE(sp.published_at) as notified_on'),
                'cm.pk as course_pk', 'cm.course_name', 'sp.batch', 'ed.id as drive_id', 'ed.drive_name', 'sp.exam_name',
            ])
            ->map(function ($s) use ($payCompletedOnly, $today) {
                $s->person = (int) $s->person;
                $s->completed = $s->day !== null && $s->day < $today;
                $rate = $this->rateOn($s->role, $s->notified_on ?? $s->day);
                $s->rate = $rate ? (float) $rate->rate : null;
                $paysAll = $rate && $rate->pay_basis === 'session_notified' && ! $payCompletedOnly;
                $s->counted = $rate !== null && ($s->completed || $paysAll);
                $s->amount = $s->counted ? $s->rate : 0.0;
                $s->course = CourseParticipants::plainName($s->course_name);
                $s->exam = CourseParticipants::plainName($s->drive_name) ?: CourseParticipants::plainName($s->exam_name) ?: '—';

                return $s;
            });
    }

    /** Months (Y-m) that have a session on a frozen plan, newest first. */
    public function months(): array
    {
        return DB::table('coe_seat_plan_venue_invigilator_members as inv')
            ->join('coe_seat_plan_venues as spv', 'spv.pk', '=', 'inv.seat_plan_venue_pk')
            ->join('coe_seat_plans as sp', 'sp.pk', '=', 'spv.seat_plan_pk')
            ->leftJoin('examination_drive_component_maps as dcm', 'dcm.id', '=', 'sp.examination_drive_component_map_id')
            ->where('sp.status', SeatPlan::STATUS_PUBLISHED)
            ->whereIn('inv.role', self::invigilationRoles())
            ->whereRaw('COALESCE(dcm.exam_date, sp.exam_date) IS NOT NULL')
            ->selectRaw("DISTINCT DATE_FORMAT(COALESCE(dcm.exam_date, sp.exam_date), '%Y-%m') as m")
            ->orderByDesc('m')->pluck('m')->all();
    }

    /**
     * Invigilation Duty Report rows: one per person + role + course + examination of the month.
     *
     * @return array{rows: array, kpi: array, missing_rates: array}
     */
    public function dutyReport(array $f): array
    {
        $sessions = $this->sessions($f);
        $people = $this->people($sessions->pluck('person')->unique()->all());

        $rows = $sessions->groupBy(fn ($s) => $s->person.'|'.$s->role.'|'.$s->course_pk.'|'.($s->drive_id ?? 'x'.$s->exam))
            ->map(function (Collection $g) use ($people) {
                $s = $g->first();
                $p = $people[$s->person] ?? ['name' => 'Employee #'.$s->person, 'designation' => '', 'faculty' => false];
                $notified = $g->count();
                $completed = $g->where('completed', true)->count();
                $rates = $g->pluck('rate')->filter(fn ($r) => $r !== null)->unique()->values();

                return [
                    'person' => $s->person, 'name' => $p['name'], 'designation' => $p['designation'],
                    'role' => $s->role, 'role_label' => self::roleLabel($s->role), 'css' => (self::roles()[$s->role]['css'] ?? 'asst'),
                    'course' => $s->course.($s->batch ? ' ('.$s->batch.')' : ''), 'exam' => $s->exam,
                    'dates' => self::dayList($g->pluck('day')->filter()->unique()->all()),
                    'notified_on' => $g->pluck('notified_on')->filter()->min(),
                    'notified' => $notified, 'completed' => $completed,
                    'rate' => $rates->count() === 1 ? $rates->first() : ($rates->isEmpty() ? null : $rates->max()),
                    'mixed_rate' => $rates->count() > 1,
                    'amount' => (float) $g->sum('amount'),
                    'status' => $completed === $notified ? 'Completed' : ($completed === 0 ? 'Upcoming' : 'In progress'),
                ];
            })
            ->sortBy([['name', 'asc'], ['role_label', 'asc']])->values()->all();

        return [
            'rows' => $rows,
            'kpi' => [
                'persons' => $sessions->pluck('person')->unique()->count(),
                'sessions' => $sessions->count(),
                'completed' => $sessions->where('completed', true)->count(),
                'amount' => (float) $sessions->sum('amount'),
            ],
            'missing_rates' => $sessions->whereNull('rate')->pluck('role')->unique()->map(fn ($r) => self::roleLabel($r))->values()->all(),
        ];
    }

    /* ───────────────────────── Payments ───────────────────────── */

    /**
     * Payment status of a month: every person with an amount payable (all courses) or a status set, with
     * Paid / Pending / Unpaid / Not updated and the totals per status. $f: course, drive, role, pay_status.
     */
    public function payments(string $month, array $f = []): array
    {
        // Payable = the whole month (every course), as it is paid; the Course / Examination / Duty role
        // filters only pick whose rows show (a person with a matching session).
        $sessions = $this->sessions(['month' => $month]);
        $shown = ($f['course'] ?? null) || ($f['drive'] ?? null) || ($f['role'] ?? null)
            ? $this->sessions(['month' => $month] + array_intersect_key($f, array_flip(['course', 'drive', 'role'])))->pluck('person')->unique()->flip()
            : null;
        $payable = $sessions->groupBy('person')->map(fn (Collection $g) => [
            'amount' => (float) $g->sum('amount'),
            'notified' => $g->count(),
            'counted' => $g->where('counted', true)->count(),
            'roles' => $g->pluck('role')->unique()->values()->all(),
        ])->filter(fn ($p) => $p['amount'] > 0);
        $records = DB::table('coe_duty_payments')->where('pay_month', $month)->get()->keyBy('employee_pk');
        $pks = $payable->keys()->merge($records->keys())->unique()
            ->filter(fn ($pk) => $shown === null || isset($shown[$pk]))->values();
        $people = $this->people($pks->all());
        $users = DB::table('user_credentials')
            ->whereIn('pk', $records->map(fn ($r) => $r->modified_by ?? $r->created_by)->filter()->unique()->all() ?: [0])
            ->get(['pk', 'first_name', 'last_name'])->mapWithKeys(fn ($u) => [(int) $u->pk => trim($u->first_name.' '.$u->last_name)]);

        $all = $pks->map(function ($pk) use ($payable, $records, $people, $users) {
            $pk = (int) $pk;
            $p = $people[$pk] ?? ['name' => 'Employee #'.$pk, 'designation' => ''];
            $due = $payable[$pk] ?? ['amount' => 0.0, 'notified' => 0, 'counted' => 0, 'roles' => []];
            $rec = $records[$pk] ?? null;
            $status = $rec ? (self::PAYMENT_STATUSES[(int) $rec->status] ?? 'Paid') : self::NOT_UPDATED;
            $by = $rec ? ($rec->modified_by ?? $rec->created_by) : null;

            return [
                'person' => $pk, 'name' => $p['name'], 'designation' => $p['designation'],
                'roles' => array_map(fn ($r) => ['label' => self::roleLabel($r), 'css' => self::roles()[$r]['css'] ?? 'asst'], $due['roles']),
                'sessions' => $due['counted'] === $due['notified'] ? (string) $due['counted'] : $due['counted'].' of '.$due['notified'],
                'amount' => $due['amount'],
                'status' => $status,
                // Paid keeps the amount paid then; payable now may differ ("now due").
                'paid_amount' => $rec && (int) $rec->status === self::PAY_PAID ? (float) $rec->amount : null,
                'paid_on' => $rec->paid_on ?? null,
                'reference' => $rec->bill_reference ?? null,
                'mode' => $rec->payment_mode ?? null,
                'bill_no' => $rec->bill_no ?? null,
                'reason' => $rec->unpaid_reason ?? null,
                'updated_by' => $by ? ($users[(int) $by] ?? 'User #'.$by) : null,
                'updated_on' => $rec ? ($rec->modified_date ?? $rec->created_date) : null,
            ];
        });

        $sum = fn (string $st) => [
            'persons' => $all->where('status', $st)->count(),
            'amount' => (float) $all->where('status', $st)->sum(fn ($r) => $r['paid_amount'] ?? $r['amount']),
        ];
        $order = array_flip(['Pending', self::NOT_UPDATED, 'Unpaid', 'Paid']);
        $rows = $all->when($f['pay_status'] ?? null, fn ($c, $st) => $c->where('status', $st))
            ->sortBy([fn ($a, $b) => $order[$a['status']] <=> $order[$b['status']], ['name', 'asc']])->values()->all();

        return [
            'rows' => $rows,
            'total' => ['persons' => $all->count(), 'amount' => (float) $all->sum('amount')],
            'paid' => $sum('Paid'), 'pending' => $sum('Pending'), 'unpaid' => $sum('Unpaid'), 'not_updated' => $sum(self::NOT_UPDATED),
        ];
    }

    /**
     * Set the month's payment status of persons (Paid / Pending / Unpaid), each change logged.
     * Paid: paid_on, payment_mode, reference, at the amount payable now. Pending: bill_no. Unpaid: reason.
     * Persons with nothing payable and no record are skipped. Returns how many were changed.
     */
    public function setPaymentStatus(string $month, array $employeePks, int $status, array $in, ?int $userPk): int
    {
        if (! isset(self::PAYMENT_STATUSES[$status])) {
            throw ValidationException::withMessages(['status' => 'Pick Paid, Pending or Unpaid.']);
        }
        $due = collect($this->payments($month)['rows'])->keyBy('person');
        $now = now();
        $changed = 0;

        try {
            DB::transaction(function () use ($month, $employeePks, $status, $in, $userPk, $now, $due, &$changed) {
                foreach (array_unique(array_map('intval', $employeePks)) as $pk) {
                    $row = $due[$pk] ?? null;
                    if (! $row) {
                        continue;
                    }
                    $current = DB::table('coe_duty_payments')->where('pay_month', $month)->where('employee_pk', $pk)->lockForUpdate()->first();
                    if (! $current && $row['amount'] <= 0) {
                        continue;
                    }
                    $paid = $status === self::PAY_PAID;
                    $values = [
                        'status' => $status,
                        'amount' => $paid ? $row['amount'] : null,
                        'paid_on' => $paid ? Carbon::parse($in['paid_on'])->toDateString() : null,
                        'payment_mode' => $paid ? $in['payment_mode'] : null,
                        'bill_reference' => $paid ? trim($in['reference']) : null,
                        'bill_no' => $status === self::PAY_PENDING ? trim($in['bill_no']) : null,
                        'unpaid_reason' => $status === self::PAY_UNPAID ? trim($in['reason']) : null,
                    ];
                    if ($current) {
                        DB::table('coe_duty_payments')->where('pk', $current->pk)->update($values + ['modified_by' => $userPk, 'modified_date' => $now]);
                    } else {
                        DB::table('coe_duty_payments')->insert($values + ['pay_month' => $month, 'employee_pk' => $pk, 'created_by' => $userPk, 'created_date' => $now]);
                    }
                    DB::table('coe_duty_payment_logs')->insert([
                        'pay_month' => $month, 'employee_pk' => $pk,
                        'old_status' => $current ? (int) $current->status : null, 'new_status' => $status,
                        'amount' => $row['amount'],
                        'details' => mb_substr(implode(' · ', array_filter([
                            $values['paid_on'], $values['payment_mode'], $values['bill_reference'], $values['bill_no'], $values['unpaid_reason'],
                        ])), 0, 255) ?: null,
                        'created_by' => $userPk, 'created_date' => $now,
                    ]);
                    $changed++;
                }
            });
        } catch (\Illuminate\Database\QueryException $e) {
            // Two people saving the same person's first status at once: the unique (month, person) key.
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw ValidationException::withMessages(['persons' => 'Someone else updated these persons just now. Reload and try again.']);
            }
            throw $e;
        }

        return $changed;
    }

    /* ───────────────────────── Honorarium ───────────────────────── */

    /** Courses with a frozen plan or an approved evaluation, [pk => name], by name. */
    public function honorariumCourses(): array
    {
        $fromPlans = DB::table('coe_seat_plans')->where('status', SeatPlan::STATUS_PUBLISHED)->select('course_master_pk as pk');
        $fromMarks = DB::table('coe_evaluation_marks as em')->join('examination_drives as ed', 'ed.id', '=', 'em.examination_drive_id')
            ->whereNotNull('em.evaluated_by_faculty_pk')->select('ed.course_master_pk as pk');

        return DB::table('course_master')->whereIn('pk', $fromPlans->union($fromMarks))
            ->orderBy('course_name')->get(['pk', 'course_name'])
            ->mapWithKeys(fn ($c) => [(int) $c->pk => CourseParticipants::plainName($c->course_name)])->all();
    }

    /** Drives of a course, [id => name]. */
    public function drivesOf(?int $course): array
    {
        if (! $course) {
            return [];
        }

        return DB::table('examination_drives')->where('course_master_pk', $course)->orderBy('drive_name')
            ->get(['id', 'drive_name'])->mapWithKeys(fn ($d) => [(int) $d->id => CourseParticipants::plainName($d->drive_name)])->all();
    }

    /**
     * Honorarium of a course (optionally one drive): per person, one line per duty and rate —
     * invigilation sessions by role, and evaluation scripts.
     *
     * @param  string  $type  '' (all) | invigilation | evaluation
     */
    public function honorarium(int $course, ?int $drive, string $type = ''): array
    {
        $lines = collect();

        if ($type === '' || $type === 'invigilation') {
            foreach ($this->sessions(['course' => $course, 'drive' => $drive])->where('counted', true) as $s) {
                $lines->push(['key' => 'e'.$s->person, 'employee' => $s->person, 'faculty' => null,
                    'role' => $s->role, 'duty' => 'Invigilation – '.self::roleLabel($s->role), 'group' => 'invigilation', 'rate' => $s->rate]);
            }
        }

        if (self::WITH_EVALUATION && $type !== 'invigilation') {
            DB::table('coe_evaluation_marks as em')
                ->join('examination_drives as ed', 'ed.id', '=', 'em.examination_drive_id')
                ->join('faculty_master as fm', 'fm.pk', '=', 'em.evaluated_by_faculty_pk')
                ->leftJoin('subject_master as sm', 'sm.pk', '=', 'em.subject_master_pk')
                ->where('ed.course_master_pk', $course)
                ->when($drive, fn ($q) => $q->where('em.examination_drive_id', $drive))
                ->whereIn('em.status', [EvaluationMark::STATUS_APPROVED, EvaluationMark::STATUS_FACULTY_APPROVED])
                ->where(fn ($q) => $q->whereNull('em.is_absent')->orWhere('em.is_absent', 0))
                ->get(['fm.pk as faculty', 'fm.employee_master_pk as employee', 'sm.subject_name',
                    DB::raw('DATE(COALESCE(em.approved_at, em.modified_date, em.created_date)) as day')])
                ->each(function ($m) use ($lines, $type) {
                    $role = 'evaluation';
                    if ($type !== '' && $type !== $role) {
                        return;
                    }
                    $rate = $this->rateOn($role, $m->day);
                    if ($rate === null) {
                        return;
                    }
                    $lines->push(['key' => $m->employee ? 'e'.$m->employee : 'f'.$m->faculty, 'employee' => $m->employee ? (int) $m->employee : null,
                        'faculty' => (int) $m->faculty, 'role' => $role, 'duty' => self::roleLabel($role), 'group' => $role, 'rate' => (float) $rate->rate]);
                });
        }

        $employees = $this->people($lines->pluck('employee')->filter()->unique()->all());
        $faculty = DB::table('faculty_master')->whereIn('pk', $lines->pluck('faculty')->filter()->unique()->all() ?: [0])
            ->get(['pk', 'full_name', 'first_name', 'last_name', 'current_designation'])->keyBy('pk');

        $people = $lines->groupBy('key')->map(function (Collection $g) use ($employees, $faculty) {
            $first = $g->first();
            $emp = $first['employee'] ? ($employees[$first['employee']] ?? null) : null;
            $fac = $first['faculty'] ? ($faculty[$first['faculty']] ?? null) : null;
            $duties = $g->groupBy(fn ($l) => $l['duty'].'|'.$l['rate'])->map(fn (Collection $d) => [
                'duty' => $d->first()['duty'], 'n' => $d->count(), 'rate' => $d->first()['rate'], 'amount' => $d->count() * $d->first()['rate'],
            ])->sortBy('duty')->values()->all();

            return [
                'name' => $emp['name'] ?? trim((string) ($fac->full_name ?? '')) ?: trim(($fac->first_name ?? '').' '.($fac->last_name ?? '')),
                'designation' => ($emp['designation'] ?? '') ?: trim((string) ($fac->current_designation ?? '')),
                'category' => ($fac || ($emp['faculty'] ?? false)) ? 'Faculty' : 'Staff',
                'duties' => $duties,
                'total' => array_sum(array_column($duties, 'amount')),
            ];
        })->sortBy([['category', 'asc'], ['name', 'asc']])->values()->all();

        $groups = [];
        foreach (['invigilation' => ['Invigilation', 'sessions'], 'evaluation' => ['Evaluation', 'answer sheets']] as $g => [$label, $unit]) {
            $of = $lines->where('group', $g);
            if ($of->isNotEmpty()) {
                $groups[] = ['label' => $label, 'unit' => $unit, 'n' => $of->count(), 'amount' => (float) $of->sum('rate')];
            }
        }

        return ['people' => $people, 'groups' => $groups, 'total' => (float) $lines->sum('rate')];
    }

    /* ───────────────────────── Shared ───────────────────────── */

    /**
     * Employees by pk: name (title + first middle last), designation, and whether they are faculty
     * (a faculty_master row links to them).
     *
     * @return array<int, array{name: string, designation: string, faculty: bool}>
     */
    public function people(array $pks): array
    {
        $pks = array_values(array_filter(array_map('intval', $pks)));
        if ($pks === []) {
            return [];
        }
        $faculty = DB::table('faculty_master')->whereIn('employee_master_pk', $pks)->pluck('employee_master_pk')->map(fn ($v) => (int) $v)->all();

        return DB::table('employee_master as em')
            ->leftJoin('designation_master as dm', 'dm.pk', '=', 'em.designation_master_pk')
            ->whereIn('em.pk', $pks)
            ->get(['em.pk', 'em.title', 'em.first_name', 'em.middle_name', 'em.last_name', 'dm.designation_name'])
            ->mapWithKeys(fn ($e) => [(int) $e->pk => [
                'name' => trim(implode(' ', array_filter([$e->title, $e->first_name, $e->middle_name, $e->last_name]))) ?: 'Employee #'.$e->pk,
                'designation' => trim((string) $e->designation_name),
                'faculty' => in_array((int) $e->pk, $faculty, true),
            ]])->all();
    }

    /**
     * Prepared by (UDC), Checked by (AAO), Approved by (COE): the first Active Signature Master row of
     * each, as [name, role, image]. Image = the row's signature as a data URI (inlined, so a report
     * reader needs no permission for the signature file route, and the PDF reads it as is), null when
     * the row has none or its file is gone: a blank line to sign on.
     */
    public function signers(): array
    {
        // As the COE reports (ReportSignatures): newest Active row first. Of a designation's rows, one
        // with a readable image wins, then the designation's own name (COE / COE-Incharge before the
        // Deputy Director alias), then the newest.
        $rows = DB::table('coe_signature_master')->where('active_inactive', 1)->orderByDesc('pk')
            ->get(['designation_name', 'person_name', 'signature_path']);
        $by = [];
        foreach ($rows as $r) {
            $as = MarksheetService::signatoryOf($r->designation_name);
            if (! $as) {
                continue;
            }
            $image = self::signatureImage((string) $r->signature_path);
            $own = in_array(strtoupper(trim((string) $r->designation_name)), [$as, 'COE-INCHARGE'], true);
            $score = ($image ? 2 : 0) + ($own ? 1 : 0);
            if (! isset($by[$as]) || $score > $by[$as][2]) {
                $by[$as] = [trim((string) $r->person_name), $image, $score];
            }
        }

        return [
            [$by['UDC'][0] ?? '—', 'Prepared by – UDC', $by['UDC'][1] ?? null],
            [$by['AAO'][0] ?? '—', 'Checked by – AAO', $by['AAO'][1] ?? null],
            [$by['COE'][0] ?? '—', 'Approved by – Controller of Examinations', $by['COE'][1] ?? null],
        ];
    }

    /** A Signature Master image (on the private disk) as a data URI, read as the COE reports read it; null when missing. */
    private static function signatureImage(string $path): ?string
    {
        $disk = Storage::disk(SignatureMaster::DISK);
        if ($path === '' || str_contains($path, '..') || ! $disk->exists($path)) {
            return null;
        }
        $file = $disk->path($path);
        $mime = function_exists('mime_content_type') ? (string) mime_content_type($file) : '';
        if (! str_starts_with($mime, 'image/')) {
            $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
                'png' => 'image/png', 'jpg', 'jpeg' => 'image/jpeg', default => '',
            };
        }

        return $mime !== '' && $mime !== 'image/svg+xml'
            ? 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($file))
            : null;
    }

    /** "07–09, 12 Sep 2026; 02 Oct 2026": days grouped by month, runs of three or more joined. */
    public static function dayList(array $days): string
    {
        sort($days);
        $out = [];
        foreach (collect($days)->groupBy(fn ($d) => substr($d, 0, 7)) as $month => $list) {
            $nums = $list->map(fn ($d) => (int) substr($d, 8, 2))->values()->all();
            $parts = [];
            for ($i = 0, $n = count($nums); $i < $n; $i = $j + 1) {
                for ($j = $i; $j + 1 < $n && $nums[$j + 1] === $nums[$j] + 1; $j++);
                $parts[] = $j - $i >= 2
                    ? sprintf('%02d–%02d', $nums[$i], $nums[$j])
                    : implode(', ', array_map(fn ($k) => sprintf('%02d', $nums[$k]), range($i, $j)));
            }
            $out[] = implode(', ', $parts).' '.Carbon::parse($month.'-01')->format('M Y');
        }

        return implode('; ', $out) ?: '—';
    }

    /** "Rupees Six Thousand One Hundred and Fifty only" (Indian system: thousand, lakh, crore). */
    public static function amountInWords(float $amount): string
    {
        $rupees = (int) floor($amount);
        $paise = (int) round(($amount - $rupees) * 100);
        $words = $rupees === 0 ? 'Zero' : self::words($rupees);

        return 'Rupees '.$words.($paise ? ' and '.self::words($paise).' Paise' : '').' only';
    }

    private static function words(int $n): string
    {
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve',
            'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        $two = fn ($x) => $x < 20 ? $ones[$x] : trim($tens[intdiv($x, 10)].' '.$ones[$x % 10]);

        $parts = [];
        foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand'], [100, 'Hundred']] as [$size, $name]) {
            if ($n >= $size) {
                $parts[] = ($size === 10000000 && intdiv($n, $size) >= 100 ? self::words(intdiv($n, $size)) : $two(intdiv($n, $size))).' '.$name;
                $n %= $size;
            }
        }
        if ($n > 0) {
            $parts[] = ($parts ? 'and ' : '').$two($n);
        }

        return implode(' ', $parts);
    }
}
