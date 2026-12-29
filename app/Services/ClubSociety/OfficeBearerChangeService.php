<?php

namespace App\Services\ClubSociety;

use App\Models\NoticeNotification;
use App\Services\Messaging\EmailService;
use App\Services\NotificationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Club/ Society Election, Phase 4: changes after the appointment order is published
 * (BRD Feature B, B-01 to B-24).
 *
 * Assignments are never overwritten (B-17): a change closes the old row (ENDED, with
 * an end date) and opens a new one, and writes an append-only Change History entry,
 * all in one transaction under the course's rule lock.
 *
 *  REPLACE      another OT or employee takes the seat (also fills a VACANT seat)
 *  ROLE_CHANGE  two seats of one body swap holders (Steward <-> Chief Steward); one
 *               history row per person who moved
 *  REMOVE       the seat is left VACANT
 *
 * B-13: a replacement is suggested from the locked Stage 1 order of the seat's post and
 * House, skipping OTs who hold a post, have left the House, or would break the gender
 * rule. Decision D-3 is open; until it is made the proposed default applies: the Stage 1
 * list first, and when it is exhausted the Super Admin chooses another OT of the House
 * (B-14, with a justification when the choice breaks the rule) or leaves the seat vacant.
 * No Vacancy Re-selection drive is built.
 *
 * B-20/B-21: every saved change marked for a revised order waits until the Super Admin
 * publishes one corrigendum, numbered "<original no> (Corr. n)"; the original order
 * stays untouched.
 */
class OfficeBearerChangeService
{
    public const REASONS = [
        'LEFT'        => 'Left the course (withdrawn)',
        'MEDICAL'     => 'Medical',
        'TRANSFERRED' => 'Transferred/ relieved (staff)',
        'DN_REQUEST'  => 'Request of DN/ADN',
        'OTHER'       => 'Other',
    ];

    public const ACTIONS = [
        'REPLACE'     => 'Replace the office bearer',
        'ROLE_CHANGE' => 'Change the responsibility',
        'REMOVE'      => 'Remove and leave the seat vacant',
    ];

    public const TYPE_LABELS = [
        'PUBLISH'     => 'Order published',
        'REPLACE'     => 'Replaced',
        'ROLE_CHANGE' => 'Responsibility changed',
        'REMOVE'      => 'Removed (seat vacant)',
        'COPY'        => 'Copied from another course',
    ];

    private const LIVE = ['ACTIVE', 'VACANT'];

    // ------------------------------------------------------------------ reads

    /**
     * Courses whose office bearers are live: the original order is published, or the
     * list was copied from another course (Phase 5). Feature B applies only to these.
     */
    public static function courses(): Collection
    {
        $live = DB::table('appointment_order')->where('type', 'ORIGINAL')->where('status', 'PUBLISHED')->select('course_master_pk')
            ->union(DB::table('office_bearer_change')->where('change_type', 'COPY')->select('course_master_pk'));

        return DB::table('course_master as c')
            ->whereIn('c.pk', $live)
            ->orderByDesc('c.start_year')
            ->orderBy('c.course_name')
            ->get(['c.pk', 'c.course_name', 'c.couse_short_name'])
            ->map(fn ($c) => (object) ['pk' => (int) $c->pk, 'label' => $c->couse_short_name ?: $c->course_name]);
    }

    /**
     * What a course's office bearers stand on: the published original order, and/or the
     * copy from another course. `date` is the earliest a change may take effect.
     */
    public static function baseline(int $coursePk): ?object
    {
        $order = AppointmentOrderService::original($coursePk);
        $order = ($order->status ?? null) === 'PUBLISHED' ? $order : null;
        $copy  = DB::table('office_bearer_change')->where('course_master_pk', $coursePk)->where('change_type', 'COPY')->orderBy('pk')->first();
        if (! $order && ! $copy) {
            return null;
        }

        $source = $copy && ($copy->source_course_pk ?? null) ? AppointmentOrderService::course((int) $copy->source_course_pk) : null;
        $by = $copy && $copy->changed_by
            ? DB::table('user_credentials')->where('pk', $copy->changed_by)->first(['first_name', 'last_name'])
            : null;

        return (object) [
            'order'  => $order,
            'copy'   => $copy,
            'source' => $source,
            'by'     => $by ? trim(($by->first_name ?? '') . ' ' . ($by->last_name ?? '')) : null,
            'date'   => $order ? substr((string) $order->order_date, 0, 10) : substr((string) $copy->effective_date, 0, 10),
        ];
    }

    /**
     * B-01: the current holders per body, staff first, then OTs in position order.
     *
     * @return Collection<int, object{pk:int, name:string, kind:string, rows:array}>
     */
    public static function current(int $coursePk): Collection
    {
        $rows = DB::table('office_bearer_assignment as a')
            ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->where('a.course_master_pk', $coursePk)
            ->whereIn('a.status', self::LIVE)
            ->orderByRaw("CASE WHEN a.person_type = 'STAFF' THEN 0 ELSE 1 END")
            ->orderBy('r.rank_order')
            ->orderBy('a.draw_rank')
            ->orderBy('a.pk')
            ->get(['a.*', 'r.title', 'r.election_body_pk']);

        $people = self::people($rows);
        $former = self::formerHolders($rows->where('status', 'VACANT'), $coursePk);

        return ElectionSetupService::bodies($coursePk)->map(fn ($b) => (object) [
            'pk'   => (int) $b->pk,
            'name' => $b->name,
            'kind' => $b->kind,
            'house_group_pk' => $b->house_group_pk ? (int) $b->house_group_pk : null,
            'rows' => $rows->where('election_body_pk', $b->pk)->values()
                ->map(fn ($a) => tap(self::seatRow($a, $people), fn ($r) => $r->former = $former[(int) $a->pk] ?? null))->all(),
        ]);
    }

    /**
     * B5 (Figma): a seat left vacant by Copy to Next Course names whom it was copied from,
     * e.g. "C08 · not in Phase I". Keyed by the vacant assignment's pk.
     */
    private static function formerHolders(Collection $vacant, int $coursePk): array
    {
        $sourcePks = $vacant->pluck('source_assignment_pk')->filter()->map(fn ($p) => (int) $p)->all();
        if (! $sourcePks) {
            return [];
        }
        $sources = DB::table('office_bearer_assignment')->whereIn('pk', $sourcePks)->where('course_master_pk', '!=', $coursePk)
            ->get(['pk', 'student_pk'])->keyBy(fn ($r) => (int) $r->pk);
        $codes = DB::table('student_master')->whereIn('pk', $sources->pluck('student_pk')->filter()->all())->pluck('generated_OT_code', 'pk');
        $short = AppointmentOrderService::course($coursePk)->short;

        $out = [];
        foreach ($vacant as $a) {
            $src = $sources->get((int) $a->source_assignment_pk);
            if ($src && $src->student_pk) {
                $out[(int) $a->pk] = trim(($codes[$src->student_pk] ?? 'OT') . " · not in {$short}");
            }
        }

        return $out;
    }

    /** One seat with everything the Update Office Bearer screen and the rules need. */
    public static function seat(int $assignmentPk, bool $lock = false): object
    {
        $query = DB::table('office_bearer_assignment')->where('pk', $assignmentPk);
        $a = ($lock ? $query->lockForUpdate() : $query)->first();
        if (! $a || ! in_array($a->status, self::LIVE, true)) {
            self::fail('assignment', 'This office bearer has already been changed. Reload the list and try again.');
        }

        $base = self::baseline((int) $a->course_master_pk);
        if (! $base) {
            self::fail('assignment', 'Office bearers can be changed only after the appointment order is published.');
        }

        $resp = DB::table('election_responsibility')->where('pk', $a->election_responsibility_pk)->first();
        $body = DB::table('election_body')->where('pk', $resp->election_body_pk)->first();
        $rule = ElectionSetupService::rule((int) $a->course_master_pk);

        $people = self::people(collect([$a]));
        $holder = self::seatRow((object) array_merge((array) $a, ['title' => $resp->title]), $people);

        $house = self::houseOfSeat($a, $body);
        $post  = $a->person_type === 'OT'
            ? ($body->kind === 'HOUSE'
                ? DrawService::stewardPost((int) $a->course_master_pk)
                : ElectionSetupService::posts((int) $a->course_master_pk)->firstWhere('feeds_body_pk', $body->pk))
            : null;

        $student = $a->student_pk ? DB::table('student_master')->where('pk', $a->student_pk)->first(['gender']) : null;

        return (object) [
            'a'        => $a,
            'coursePk' => (int) $a->course_master_pk,
            'resp'     => $resp,
            'body'     => $body,
            'rule'     => $rule,
            'order'    => $base->order,
            'since'    => $base->date,
            'holder'   => $holder,
            'gender'   => $student ? DrawService::genderCode($student->gender) : '',
            'house'    => $house,
            'post'     => $post,
            'min'      => $post ? DrawService::stage1Minimum($rule, $post) : null,
            'label'    => DrawService::ruleLabel($rule),
        ];
    }

    /**
     * B-13: the locked Stage 1 order of the seat's post and House, each nominee marked
     * eligible or with the reason they are skipped. `next` is the first eligible.
     */
    public static function suggestions(object $seat): object
    {
        $empty = (object) ['run' => null, 'list' => [], 'next' => null, 'why' => null];

        if ($seat->a->person_type !== 'OT') {
            return $empty;
        }
        if (! $seat->house || ! $seat->post) {
            $empty->why = 'The seat has no House to draw from. Choose an OT below.';

            return $empty;
        }

        $run = DrawService::run($seat->coursePk, $seat->house->pk, DrawService::STAGE1);
        if (! $run) {
            $empty->why = 'No Stage 1 draw is on record for this House.';

            return $empty;
        }

        $ranks = DB::table('election_draw_rank')
            ->where('election_draw_run_pk', $run->pk)
            ->where('election_post_pk', $seat->post->pk)
            ->orderBy('rank_no')
            ->get();

        $holders = self::holders($seat->coursePk);
        $members = NominationService::houseMembers($seat->house->pk)->keys()->map(fn ($p) => (int) $p)->all();
        $people  = NominationService::students($ranks->pluck('student_pk')->map(fn ($p) => (int) $p)->all());
        $counts  = self::genderCounts($seat);

        $list = [];
        $seen = [];
        foreach ($ranks as $r) {
            $pk = (int) $r->student_pk;
            if (isset($seen[$pk])) {
                continue;
            }
            $seen[$pk] = true;
            $p = $people->get($pk);
            $check = self::check($seat, $counts, $p->gender ?? '');

            $status = match (true) {
                $pk === (int) $seat->a->student_pk => 'Leaving this seat',
                in_array($pk, $holders, true)      => 'Holds a post',
                ! in_array($pk, $members, true)    => 'Has left the House',
                ! $check->ok                       => "Would break the {$seat->label}",
                default                            => null,
            };

            $list[] = (object) [
                'studentPk' => $pk,
                'name'      => $p->name ?? '',
                'code'      => $p->code ?? '',
                'photo'     => $p->photo ?? null,
                'gender'    => $p->gender ?? '',
                'rank'      => (int) $r->rank_no,
                'runCode'   => $run->run_code,
                'runPk'     => (int) $run->pk,
                'eligible'  => $status === null,
                'status'    => $status ?? 'Eligible',
                'check'     => $check,
            ];
        }

        $next = collect($list)->firstWhere('eligible', true);

        return (object) [
            'run'  => $run,
            'list' => $list,
            'next' => $next,
            'why'  => $next ? null : 'No eligible nominee is left in the Stage 1 order. Choose another OT of the House, or remove the office bearer and leave the seat vacant.',
        ];
    }

    /** B-14: other OTs who may take the seat, with the rule check for each. */
    public static function manualOptions(object $seat): Collection
    {
        if ($seat->a->person_type !== 'OT') {
            return collect();
        }

        $members = $seat->house
            ? NominationService::houseMembers($seat->house->pk)
            : self::courseOts($seat->coursePk);
        $holders = self::holders($seat->coursePk);
        $counts  = self::genderCounts($seat);

        return collect($members)
            ->reject(fn ($s) => in_array((int) $s->pk, $holders, true) || (int) $s->pk === (int) $seat->a->student_pk)
            ->map(function ($s) use ($seat, $counts) {
                $p = NominationService::person($s);
                $p->check = self::check($seat, $counts, $p->gender);

                return $p;
            })
            ->sortBy('name')
            ->values();
    }

    /** Seats of the same body a holder can swap with (B-11 b). */
    public static function swapTargets(object $seat): Collection
    {
        $rows = DB::table('office_bearer_assignment as a')
            ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->where('r.election_body_pk', $seat->body->pk)
            ->where('a.course_master_pk', $seat->coursePk)
            ->where('a.person_type', $seat->a->person_type)
            ->whereIn('a.status', self::LIVE)
            ->where('a.pk', '!=', $seat->a->pk)
            ->where('r.pk', '!=', $seat->resp->pk)
            ->orderBy('r.rank_order')
            ->orderBy('a.draw_rank')
            ->get(['a.*', 'r.title']);

        $people = self::people($rows);

        return $rows->map(fn ($a) => self::seatRow($a, $people));
    }

    // ------------------------------------------------------------------ change

    /**
     * Save one change (B-11 to B-17). Returns the pks of the history rows written.
     *
     * @return array<int, int>
     */
    public static function apply(int $assignmentPk, array $data, ?int $userPk): array
    {
        $action = (string) ($data['action'] ?? '');
        if (! array_key_exists($action, self::ACTIONS)) {
            self::fail('action', 'Choose what to do: replace, change the responsibility, or remove.');
        }

        $first = DB::table('office_bearer_assignment')->where('pk', $assignmentPk)->first(['course_master_pk']);
        if (! $first) {
            self::fail('assignment', 'This office bearer has already been changed. Reload the list and try again.');
        }

        return DB::transaction(function () use ($assignmentPk, $first, $action, $data, $userPk) {
            self::lockRule((int) $first->course_master_pk);
            $seat   = self::seat($assignmentPk, true);
            $common = self::common($seat, $data);

            return match ($action) {
                'REPLACE'     => self::replace($seat, $data, $common, $userPk),
                'ROLE_CHANGE' => self::swap($seat, $data, $common, $userPk),
                'REMOVE'      => self::remove($seat, $common, $userPk),
            };
        });
    }

    private static function replace(object $seat, array $data, array $common, ?int $userPk): array
    {
        $a = $seat->a;
        $extra = ['draw_run_pk' => null, 'draw_rank' => null, 'rule_check' => null, 'justification' => null];

        if ($a->person_type === 'STAFF') {
            $employee = $data['employee'] ?? null;
            if (! is_numeric($employee) || ! DB::table('employee_master')->where('pk', (int) $employee)->exists()) {
                self::fail('employee', 'Choose the employee who takes the seat.');
            }
            if ((int) $employee === (int) $a->employee_pk) {
                self::fail('employee', 'Choose a different employee from the current holder.');
            }
            $person = ['employee_pk' => (int) $employee, 'student_pk' => null];
            $via = 'REPLACEMENT';
        } else {
            $student = $data['student'] ?? null;
            if (! is_numeric($student)) {
                self::fail('student', 'Choose the OT who takes the seat.');
            }
            $student = (int) $student;

            $suggest = self::suggestions($seat);
            $fromList = collect($suggest->list)->first(fn ($c) => $c->studentPk === $student && $c->eligible);
            $manual   = $fromList ? null : self::manualOptions($seat)->firstWhere('pk', $student);
            if (! $fromList && ! $manual) {
                self::fail('student', 'Choose an OT of this House who does not hold a post.');
            }

            $check = $fromList ? $fromList->check : $manual->check;
            $justification = trim((string) ($data['justification'] ?? ''));
            if (! $check->ok && $justification === '') {
                self::fail('justification', "This choice breaks the {$seat->label}. Enter a justification to save it.");
            }
            if (mb_strlen($justification) > 1000) {
                self::fail('justification', 'Keep the justification to 1000 characters.');
            }

            $person = ['student_pk' => $student, 'employee_pk' => null];
            $via    = $fromList ? 'REPLACEMENT' : 'MANUAL';
            $extra  = [
                'draw_run_pk'   => $fromList->runPk ?? null,
                'draw_rank'     => $fromList->rank ?? null,
                'rule_check'    => mb_substr($check->text, 0, 255),
                'justification' => $justification !== '' ? $justification : null,
            ];
        }

        self::close($a, $common['effective']);
        $newPk = self::open($a, (int) $a->election_responsibility_pk, $person, 'ACTIVE', $via, $common['effective'], $a->draw_rank, $userPk);

        return [self::log($seat->coursePk, 'REPLACE', (int) $a->pk, $newPk, $common, $extra, $userPk)];
    }

    private static function swap(object $seat, array $data, array $common, ?int $userPk): array
    {
        $a = $seat->a;
        $targetPk = $data['target'] ?? null;
        $target = is_numeric($targetPk) ? self::swapTargets($seat)->firstWhere('pk', (int) $targetPk) : null;
        if (! $target) {
            self::fail('target', 'Choose the responsibility to move to.');
        }
        $b = DB::table('office_bearer_assignment')->where('pk', $target->pk)->lockForUpdate()->first();
        if (! $b || ! in_array($b->status, self::LIVE, true)) {
            self::fail('target', 'That seat has just been changed. Reload and try again.');
        }
        if ($a->status === 'VACANT' && $b->status === 'VACANT') {
            self::fail('target', 'Both seats are vacant; there is nobody to move.');
        }
        if ($b->start_date && $common['effective'] < substr((string) $b->start_date, 0, 10)) {
            self::fail('effective_date', 'The effective date cannot be before ' . Carbon::parse($b->start_date)->format('d/m/Y') . ', when the other holder took over.');
        }

        $personOf = fn ($x) => ['student_pk' => $x->student_pk, 'employee_pk' => $x->employee_pk];
        $holds    = fn ($x) => $x->status === 'ACTIVE';

        self::close($a, $common['effective']);
        self::close($b, $common['effective']);
        // Seat A now holds B's person and seat B holds A's; each seat keeps its place in the list.
        $newOnA = self::open($a, (int) $a->election_responsibility_pk, $personOf($b), $holds($b) ? 'ACTIVE' : 'VACANT', 'MANUAL', $common['effective'], $a->draw_rank, $userPk, (int) $b->pk);
        $newOnB = self::open($b, (int) $b->election_responsibility_pk, $personOf($a), $holds($a) ? 'ACTIVE' : 'VACANT', 'MANUAL', $common['effective'], $b->draw_rank, $userPk, (int) $a->pk);

        $pks = [];
        $group = null;
        foreach ([[$a, $newOnB], [$b, $newOnA]] as [$old, $new]) {
            if (! $holds($old)) {
                continue;
            }
            $pk = self::log($seat->coursePk, 'ROLE_CHANGE', (int) $old->pk, $new, $common, ['change_group' => $group], $userPk);
            if ($group === null) {
                $group = $pk;
                DB::table('office_bearer_change')->where('pk', $pk)->update(['change_group' => $pk]);
            }
            $pks[] = $pk;
        }

        return $pks;
    }

    private static function remove(object $seat, array $common, ?int $userPk): array
    {
        $a = $seat->a;
        if ($a->status === 'VACANT') {
            self::fail('action', 'The seat is already vacant.');
        }

        self::close($a, $common['effective']);
        $newPk = self::open($a, (int) $a->election_responsibility_pk, ['student_pk' => null, 'employee_pk' => null], 'VACANT', 'MANUAL', $common['effective'], $a->draw_rank, $userPk);

        return [self::log($seat->coursePk, 'REMOVE', (int) $a->pk, $newPk, $common, [], $userPk)];
    }

    /** B-12, B-16: reason, effective date, remarks and the revised-order tick. */
    private static function common(object $seat, array $data): array
    {
        $reason = (string) ($data['reason'] ?? '');
        if (! array_key_exists($reason, self::REASONS)) {
            self::fail('reason', 'Choose the reason for the change.');
        }

        $effective = self::date($data['effective_date'] ?? null, 'effective_date', 'Enter the date the change takes effect.');
        if ($effective < $seat->since) {
            self::fail('effective_date', 'The effective date cannot be before the ' . ($seat->order ? 'order' : 'copy') . ' date (' . Carbon::parse($seat->since)->format('d/m/Y') . ').');
        }
        if ($seat->a->start_date && $effective < substr((string) $seat->a->start_date, 0, 10)) {
            self::fail('effective_date', 'The effective date cannot be before ' . Carbon::parse($seat->a->start_date)->format('d/m/Y') . ', when the current holder took over.');
        }

        $remarks = trim((string) ($data['remarks'] ?? ''));
        if (mb_strlen($remarks) > 500) {
            self::fail('remarks', 'Keep the remarks to 500 characters.');
        }
        if ($reason === 'OTHER' && $remarks === '') {
            self::fail('remarks', 'Describe the reason in the remarks when it is "Other".');
        }

        $revise = array_key_exists('revised_order', $data)
            ? filter_var($data['revised_order'], FILTER_VALIDATE_BOOLEAN)
            : (bool) $seat->rule->revised_order_on_change;

        // A copied list without an order of its own has no order to revise.
        $revise = $revise && $seat->order !== null;

        return ['reason' => $reason, 'effective' => $effective, 'remarks' => $remarks !== '' ? $remarks : null, 'revise' => $revise];
    }

    private static function close(object $a, string $effective): void
    {
        DB::table('office_bearer_assignment')->where('pk', $a->pk)->update(['status' => 'ENDED', 'end_date' => $effective]);
    }

    private static function open(object $old, int $respPk, array $person, string $status, string $via, string $start, $drawRank, ?int $userPk, ?int $source = null): int
    {
        return (int) DB::table('office_bearer_assignment')->insertGetId([
            'course_master_pk'           => $old->course_master_pk,
            'election_responsibility_pk' => $respPk,
            'person_type'                => $old->person_type,
            'student_pk'                 => $status === 'ACTIVE' ? $person['student_pk'] : null,
            'employee_pk'                => $status === 'ACTIVE' ? $person['employee_pk'] : null,
            'start_date'                 => $start,
            'appointed_via'              => $via,
            'election_draw_run_pk'       => $old->election_draw_run_pk,
            'draw_rank'                  => $drawRank,
            'source_assignment_pk'       => $source ?? (int) $old->pk,
            'status'                     => $status,
            'created_by'                 => $userPk,
        ], 'pk');
    }

    private static function log(int $coursePk, string $type, int $oldPk, int $newPk, array $common, array $extra, ?int $userPk): int
    {
        return (int) DB::table('office_bearer_change')->insertGetId(array_merge([
            'course_master_pk'  => $coursePk,
            'change_type'       => $type,
            'old_assignment_pk' => $oldPk,
            'new_assignment_pk' => $newPk,
            'reason_code'       => $common['reason'],
            'remarks'           => $common['remarks'],
            'effective_date'    => $common['effective'],
            'changed_by'        => $userPk,
            'changed_at'        => NominationService::now(),
            'in_revised_order'  => $common['revise'] ? 1 : 0,
        ], array_filter($extra, fn ($v) => $v !== null)), 'pk');
    }

    // ------------------------------------------------------------------ history

    /**
     * B-22: every change, the original publication first.
     *
     * @return Collection<int, object>
     */
    public static function history(int $coursePk): Collection
    {
        $changes = DB::table('office_bearer_change')->where('course_master_pk', $coursePk)->orderBy('changed_at')->orderBy('pk')->get();

        $assignmentPks = $changes->flatMap(fn ($c) => [$c->old_assignment_pk, $c->new_assignment_pk])->filter()->unique()->values()->all();
        $assignments = $assignmentPks
            ? DB::table('office_bearer_assignment as a')
                ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
                ->join('election_body as b', 'b.pk', '=', 'r.election_body_pk')
                ->whereIn('a.pk', $assignmentPks)
                ->get(['a.*', 'r.title', 'b.name as body_name'])
                ->keyBy(fn ($a) => (int) $a->pk)
            : collect();
        $people = self::people($assignments->values());

        $orders = DB::table('appointment_order')->where('course_master_pk', $coursePk)->get()->keyBy(fn ($o) => (int) $o->pk);
        $users  = DB::table('user_credentials')->whereIn('pk', $changes->pluck('changed_by')->filter()->unique()->all())
            ->get(['pk', 'first_name', 'last_name'])
            ->mapWithKeys(fn ($u) => [(int) $u->pk => trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? ''))]);

        return $changes->map(function ($c) use ($assignments, $people, $orders, $users) {
            $old = $c->old_assignment_pk ? $assignments->get((int) $c->old_assignment_pk) : null;
            $new = $c->new_assignment_pk ? $assignments->get((int) $c->new_assignment_pk) : null;
            $order = $c->appointment_order_pk ? $orders->get((int) $c->appointment_order_pk) : null;

            $status = match (true) {
                $c->change_type === 'COPY' && ! $order  => 'Copied (no order)',
                $order && $order->type === 'ORIGINAL'    => 'Original order · Published',
                $order !== null                          => "Corr. {$order->corr_no} · Published",
                ! $c->in_revised_order                   => 'No revised order',
                default                                  => 'Awaiting revised order',
            };

            return (object) [
                'pk'            => (int) $c->pk,
                'type'          => $c->change_type,
                'typeLabel'     => self::TYPE_LABELS[$c->change_type] ?? $c->change_type,
                'changedAt'     => $c->changed_at,
                'effective'     => $c->effective_date,
                'body'          => $old->body_name ?? $new->body_name ?? '',
                'oldResp'       => $old->title ?? null,
                'newResp'       => $new->title ?? null,
                'old'           => $old ? self::seatRow($old, $people) : null,
                'new'           => $new ? self::seatRow($new, $people) : null,
                'reason'        => self::REASONS[$c->reason_code] ?? null,
                'remarks'       => $c->remarks,
                'justification' => $c->justification,
                'ruleCheck'     => $c->rule_check ?? null,
                'drawRank'      => $c->draw_rank ?? null,
                'runCode'       => ($c->draw_run_pk ?? null) ? DB::table('election_draw_run')->where('pk', $c->draw_run_pk)->value('run_code') : null,
                'changedBy'     => $c->changed_by ? ($users->get((int) $c->changed_by) ?: 'User ' . $c->changed_by) : '—',
                'status'        => $status,
                'pending'       => ! $order && (bool) $c->in_revised_order && ! in_array($c->change_type, ['PUBLISH', 'COPY'], true),
                'orderPk'       => $order ? (int) $order->pk : null,
            ];
        });
    }

    /** Changes waiting for the next corrigendum. */
    public static function pending(int $coursePk): Collection
    {
        return self::history($coursePk)->where('pending', true)->values();
    }

    /**
     * B-05: the current list of every body as a PDF, photos embedded from the original
     * files (print resolution, NF-06) and contact details. Shared by the admin and OT screens.
     */
    public static function listPdf(int $coursePk): string
    {
        $info = AppointmentOrderService::course($coursePk);
        $html = view('admin.master.office_bearer.list_pdf', [
            'course'     => $info,
            'bodies'     => self::current($coursePk),
            'order'      => self::baseline($coursePk)?->order,
            'exportDate' => now('Asia/Kolkata')->format('d/m/Y, h:i A'),
        ])->render();

        return AppointmentOrderService::renderPdf($html, "Office Bearers – {$info->short}", false);
    }

    /** Download file name for a course's list export, without extension. */
    public static function listFileName(int $coursePk): string
    {
        return 'office-bearers-' . trim(preg_replace('/[^A-Za-z0-9-]+/', '-', AppointmentOrderService::course($coursePk)->short), '-');
    }

    /** Published corrigenda of the course, newest first. */
    public static function corrigenda(int $coursePk): Collection
    {
        return DB::table('appointment_order')->where('course_master_pk', $coursePk)
            ->where('type', 'CORRIGENDUM')->orderByDesc('corr_no')->get();
    }

    // ------------------------------------------------------------------ revised order

    /** B-20, B-21: one corrigendum for every waiting change. */
    public static function publishRevised(int $coursePk, array $data, ?int $userPk): object
    {
        $written = null;

        try {
            return DB::transaction(function () use ($coursePk, $data, $userPk, &$written) {
                self::lockRule($coursePk);
                $original = DB::table('appointment_order')->where('course_master_pk', $coursePk)->where('type', 'ORIGINAL')->lockForUpdate()->first();
                if (($original->status ?? null) !== 'PUBLISHED') {
                    self::fail('order', 'Publish the appointment order first.');
                }

                $pending = self::pending($coursePk);
                if ($pending->isEmpty()) {
                    self::fail('order', 'No change is waiting for a revised order.');
                }

                $date = self::date($data['order_date'] ?? null, 'order_date', 'Enter the date of the revised order.');
                if ($date < substr((string) $original->order_date, 0, 10)) {
                    self::fail('order_date', 'The revised order cannot be dated before the original order.');
                }
                $signer = $data['signed_by'] ?? null;
                if (! is_numeric($signer) || ! DB::table('employee_master')->where('pk', (int) $signer)->exists()) {
                    self::fail('signed_by', 'Choose the signing officer.');
                }
                $designation = trim((string) ($data['signer_designation'] ?? ''));
                if ($designation === '' || mb_strlen($designation) > 255) {
                    self::fail('signer_designation', "Enter the signing officer's designation (at most 255 characters).");
                }

                $n = (int) DB::table('appointment_order')->where('course_master_pk', $coursePk)->where('type', 'CORRIGENDUM')->max('corr_no') + 1;
                $course = AppointmentOrderService::course($coursePk);
                $now = NominationService::now();

                $orderPk = (int) DB::table('appointment_order')->insertGetId([
                    'course_master_pk'      => $coursePk,
                    'type'                  => 'CORRIGENDUM',
                    'order_no'              => mb_substr("{$original->order_no} (Corr. {$n})", 0, 100),
                    'corr_no'               => $n,
                    'order_date'            => $date,
                    'signed_by_employee_pk' => (int) $signer,
                    'signer_designation'    => $designation,
                    'intro'                 => "In partial modification of Order No. {$original->order_no} dated "
                        . Carbon::parse($original->order_date)->format('d/m/Y')
                        . ", the following changes are made in the office bearers of the Houses, the Officers' Mess and the Societies of the {$course->name}. The rest of that order remains unchanged.",
                    'status'                => 'DRAFT',
                    'parent_order_pk'       => (int) $original->pk,
                    'created_by'            => $userPk,
                ], 'pk');
                $order = DB::table('appointment_order')->where('pk', $orderPk)->first();
                $order->status = 'PUBLISHED';

                $path = 'notice_docs/appointment-order-' . $coursePk . '-' . $orderPk . '.pdf';
                Storage::disk(AppointmentOrderService::DISK)->put($path, self::corrigendumPdf($coursePk, $order, $pending));
                $written = $path;

                $notice = NoticeNotification::create([
                    'notice_title'    => mb_substr("Revised order: office bearers, {$course->short} ({$order->order_no})", 0, 255),
                    'description'     => '<p>' . e("The revised order {$order->order_no} dated " . Carbon::parse($date)->format('d/m/Y')
                        . " for the office bearers of the {$course->name} is attached. The original order {$original->order_no} otherwise remains in force.") . '</p>',
                    'notice_type'     => 'Office order',
                    'display_date'    => $now->format('Y-m-d'),
                    'document'        => $path,
                    'target_audience' => 'All',
                    'audience_mode'   => NoticeNotification::MODE_ALL,
                    'created_by'      => (int) $userPk,
                    'active_inactive' => 1,
                ]);

                DB::table('appointment_order')->where('pk', $orderPk)->update([
                    'status'       => 'PUBLISHED',
                    'pdf_path'     => $path,
                    'published_at' => $now,
                    'published_by' => $userPk,
                    'notice_pk'    => (int) $notice->pk,
                ]);
                DB::table('office_bearer_change')->whereIn('pk', $pending->pluck('pk')->all())->update(['appointment_order_pk' => $orderPk]);

                return DB::table('appointment_order')->where('pk', $orderPk)->first();
            });
        } catch (\Throwable $e) {
            if ($written) {
                Storage::disk(AppointmentOrderService::DISK)->delete($written);
            }
            throw $e;
        }
    }

    public static function corrigendumPdf(int $coursePk, object $order, Collection $changes): string
    {
        $html = view('admin.master.office_bearer.corrigendum_document', [
            'order'   => $order,
            'course'  => AppointmentOrderService::course($coursePk),
            'changes' => $changes,
            'signer'  => AppointmentOrderService::signer($order),
            'pdf'     => true,
        ])->render();

        return AppointmentOrderService::renderPdf($html, "Revised order {$order->order_no}", $order->status !== 'PUBLISHED');
    }

    // ------------------------------------------------------------------ notifications

    /** B-24: tell the people affected and the body's DN/ADN, when Election Rules say so. */
    public static function notify(array $changePks): void
    {
        try {
            $changes = DB::table('office_bearer_change')->whereIn('pk', $changePks)->get();
            if ($changes->isEmpty()) {
                return;
            }
            $rule = ElectionSetupService::rule((int) $changes->first()->course_master_pk);
            if (! $rule || ! $rule->notify_on_change) {
                return;
            }

            $history = self::history((int) $changes->first()->course_master_pk)->whereIn('pk', $changes->pluck('pk')->all());
            $mail = [];
            foreach ($history as $h) {
                $date = Carbon::parse($h->effective)->format('d/m/Y');
                $receivers = [];

                if ($h->new && ! $h->new->vacant) {
                    $receivers[self::receiver($h->new)] = ["Office bearer: {$h->newResp}", "You are appointed {$h->newResp}, {$h->body}, from {$date}."];
                }
                if ($h->old && ! $h->old->vacant && ($h->type !== 'ROLE_CHANGE')) {
                    $receivers[self::receiver($h->old)] ??= ["Office bearer: {$h->oldResp}", "Your appointment as {$h->oldResp}, {$h->body}, ends on {$date}."];
                }

                $summary = "{$h->body}, {$h->oldResp}: " . ($h->old->name ?? 'Vacant') . ' → ' . (($h->new && ! $h->new->vacant) ? $h->new->name : 'Vacant')
                    . ($h->newResp && $h->newResp !== $h->oldResp ? " ({$h->newResp})" : '') . ", from {$date}.";
                foreach (self::bodyNominees($h) as $employeePk) {
                    $receivers['E' . $employeePk] ??= ['Office bearer change', $summary];
                }

                foreach ($receivers as $key => [$title, $message]) {
                    if ($key === '' || $key === 'S0' || $key === 'E0') {
                        continue;
                    }
                    app(NotificationService::class)->create((int) substr($key, 1), NominationNotifier::TYPE, 'OfficeBearerChange', $h->pk, $title, $message);
                    $mail[] = [$key, $title, $message];
                }
            }

            // B-24 email, after every bell is in: one failed address never costs a bell.
            foreach ($mail as [$key, $title, $message]) {
                self::email($key, $title, $message);
            }
        } catch (\Throwable $e) {
            Log::warning('club_society.office_bearer_notify_failed', ['changes' => $changePks, 'error' => class_basename($e)]);
        }
    }

    /** B-24: the email copy of a change bell, to the OT's or the employee's address on record. */
    private static function email(string $key, string $title, string $message): void
    {
        try {
            $pk = (int) substr($key, 1);
            $address = $key[0] === 'S'
                ? DB::table('student_master')->where('pk', $pk)->value('email')
                : (($e = DB::table('employee_master')->where('pk', $pk)->first(['email', 'officalemail'])) ? ($e->officalemail ?: $e->email) : null);
            if (! $address || ! filter_var($address, FILTER_VALIDATE_EMAIL)) {
                return;
            }
            (new EmailService("Sargam: {$title}"))->sendBulk(collect([$address]), $message . "\n\nOpen Sargam > Club/ Society > Office Bearers for the current list.");
        } catch (\Throwable $e) {
            Log::warning('club_society.office_bearer_email_failed', ['receiver' => $key, 'error' => class_basename($e)]);
        }
    }

    // ------------------------------------------------------------------ helpers

    /** OTs of a course without a House to draw from: its House members and its enrolled OTs. */
    public static function courseOts(int $coursePk): Collection
    {
        $pks = ElectionSetupService::houseGroups($coursePk)
            ->flatMap(fn ($h) => NominationService::houseMembers((int) $h->pk)->keys()->all())
            ->merge(CarryForwardService::enrolledPks($coursePk))
            ->map(fn ($p) => (int) $p)->unique()->values()->all();

        return $pks
            ? DB::table('student_master')->whereIn('pk', $pks)
                ->get(['pk', 'first_name', 'middle_name', 'last_name', 'generated_OT_code', 'photo_path', 'gender'])
                ->keyBy(fn ($s) => (int) $s->pk)
            : collect();
    }

    /** Student pks holding a post in the course now. */
    private static function holders(int $coursePk): array
    {
        return DB::table('office_bearer_assignment')
            ->where('course_master_pk', $coursePk)
            ->where('person_type', 'OT')
            ->where('status', 'ACTIVE')
            ->whereNotNull('student_pk')
            ->pluck('student_pk')
            ->map(fn ($p) => (int) $p)
            ->all();
    }

    /** The House the seat draws from: the body's own, or the last OT holder's for a society. */
    private static function houseOfSeat(object $a, object $body): ?object
    {
        if ($body->kind === 'HOUSE') {
            return $body->house_group_pk ? (object) ['pk' => (int) $body->house_group_pk, 'name' => $body->name] : null;
        }
        if ($a->person_type !== 'OT') {
            return null;
        }

        $studentPk = $a->student_pk;
        $cursor = $a;
        for ($i = 0; ! $studentPk && $cursor && $cursor->source_assignment_pk && $i < 20; $i++) {
            $cursor = DB::table('office_bearer_assignment')->where('pk', $cursor->source_assignment_pk)->first();
            $studentPk = $cursor->student_pk ?? null;
        }
        if (! $studentPk) {
            return null;
        }

        $houses = ElectionSetupService::houseGroups((int) $a->course_master_pk)->keyBy(fn ($h) => (int) $h->pk);
        $pk = DB::table('student_course_group_map')
            ->where('student_master_pk', $studentPk)
            ->whereIn('group_type_master_course_master_map_pk', $houses->keys()->all())
            ->orderByDesc('active_inactive')
            ->value('group_type_master_course_master_map_pk');

        return $pk ? (object) ['pk' => (int) $pk, 'name' => $houses->get((int) $pk)->group_name] : null;
    }

    /**
     * Women and men among the other holders of the seat's post in its House: the
     * House's OT seats, or the society's members from that House.
     *
     * @return array{F:int, M:int}
     */
    private static function genderCounts(object $seat): array
    {
        if (! $seat->min) {
            return ['F' => 0, 'M' => 0];
        }

        $query = DB::table('office_bearer_assignment as a')
            ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->join('student_master as s', 's.pk', '=', 'a.student_pk')
            ->where('r.election_body_pk', $seat->body->pk)
            ->where('a.person_type', 'OT')
            ->where('a.status', 'ACTIVE')
            ->where('a.pk', '!=', $seat->a->pk);

        if ($seat->body->kind !== 'HOUSE' && $seat->house) {
            $query->whereIn('a.student_pk', DB::table('student_course_group_map')
                ->where('group_type_master_course_master_map_pk', $seat->house->pk)
                ->select('student_master_pk'));
        }

        $counts = ['F' => 0, 'M' => 0];
        foreach ($query->pluck('s.gender') as $g) {
            $code = DrawService::genderCode($g);
            if ($code !== '') {
                $counts[$code]++;
            }
        }

        return $counts;
    }

    /** The rule check for giving the seat to a $gender (B-13, B-14). */
    private static function check(object $seat, array $counts, string $gender): object
    {
        if (! $seat->min) {
            return (object) ['ok' => true, 'text' => "The {$seat->label} does not apply to this seat."];
        }

        $before = $counts;
        if ($seat->a->status === 'ACTIVE' && $seat->gender !== '') {
            $before[$seat->gender]++;
        }
        $after = $counts;
        if ($gender !== '') {
            $after[$gender]++;
        }

        $ok = true;
        foreach (['F', 'M'] as $g) {
            if ($after[$g] < $seat->min && $after[$g] < $before[$g]) {
                $ok = false;
            }
        }

        $text = "Women {$after['F']} / Men {$after['M']} after the change · ";
        if ($ok) {
            $text .= ($after['F'] >= $seat->min && $after['M'] >= $seat->min) ? "{$seat->label} met" : "no worse than before ({$seat->label} needs {$seat->min} each)";
        } else {
            $short = $after['F'] < $seat->min && $after['F'] < $before['F'] ? 'F' : 'M';
            $text .= "breaks the {$seat->label} (at least {$seat->min} " . DrawService::genderWord($short, true) . ')';
        }

        return (object) ['ok' => $ok, 'text' => $text];
    }

    /** Profiles for a set of assignment rows, keyed "S<pk>" / "E<pk>". */
    private static function people(Collection $rows): array
    {
        $students  = AppointmentOrderService::students($rows->where('person_type', 'OT')->pluck('student_pk')->filter()->map(fn ($p) => (int) $p)->all());
        $employees = AppointmentOrderService::employees($rows->where('person_type', 'STAFF')->pluck('employee_pk')->filter()->map(fn ($p) => (int) $p)->all());

        $genders = $rows->where('person_type', 'OT')->pluck('student_pk')->filter()->isNotEmpty()
            ? DB::table('student_master')->whereIn('pk', $rows->pluck('student_pk')->filter()->all())->pluck('gender', 'pk')->all()
            : [];

        $out = [];
        foreach ($students as $pk => $p) {
            $p->gender = DrawService::genderCode($genders[$pk] ?? null);
            $out["S{$pk}"] = $p;
        }
        foreach ($employees as $pk => $p) {
            $p->gender = '';
            $out["E{$pk}"] = $p;
        }

        return $out;
    }

    private static function seatRow(object $a, array $people): object
    {
        $key = $a->person_type === 'OT' ? 'S' . (int) $a->student_pk : 'E' . (int) $a->employee_pk;
        $p = ($a->student_pk || $a->employee_pk) ? ($people[$key] ?? null) : null;

        return (object) [
            'pk'             => (int) $a->pk,
            'responsibility' => $a->title ?? '',
            'respPk'         => (int) $a->election_responsibility_pk,
            'type'           => $a->person_type,
            'status'         => $a->status,
            'vacant'         => $a->status === 'VACANT' || ! $p,
            'name'           => $p->name ?? null,
            'formal'         => $p->formal ?? null,
            'code'           => $p->code ?? null,
            'email'          => $p->email ?? null,
            'mobile'         => $p->mobile ?? null,
            'photoUrl'       => $p->photoUrl ?? null,
            'photoFile'      => $p->photoFile ?? null,
            'missing'        => false,
            'former'         => null,
            'gender'         => $p->gender ?? '',
            'since'          => $a->start_date,
            'until'          => $a->end_date ?? null,
            'studentPk'      => $a->student_pk ? (int) $a->student_pk : null,
            'employeePk'     => $a->employee_pk ? (int) $a->employee_pk : null,
        ];
    }

    private static function receiver(object $row): string
    {
        return $row->type === 'OT' ? 'S' . (int) $row->studentPk : 'E' . (int) $row->employeePk;
    }

    /** The DN and ADN of the change's body, from the current staff rows. */
    private static function bodyNominees(object $h): array
    {
        $assignmentPk = $h->new->pk ?? $h->old->pk ?? null;
        if (! $assignmentPk) {
            return [];
        }
        $bodyPk = DB::table('office_bearer_assignment as a')
            ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->where('a.pk', $assignmentPk)
            ->value('r.election_body_pk');

        return DB::table('office_bearer_assignment as a')
            ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->where('r.election_body_pk', $bodyPk)
            ->where('a.person_type', 'STAFF')
            ->where('a.status', 'ACTIVE')
            ->where('r.title', 'like', '%Nominee%')
            ->pluck('a.employee_pk')
            ->map(fn ($p) => (int) $p)
            ->all();
    }

    private static function date($raw, string $field, string $message): string
    {
        $raw = (string) $raw;
        try {
            $date = Carbon::createFromFormat('Y-m-d', $raw, 'Asia/Kolkata');
        } catch (\Throwable) {
            $date = null;
        }
        if (! $date || $date->format('Y-m-d') !== $raw) {
            self::fail($field, $message);
        }

        return $raw;
    }

    private static function lockRule(int $coursePk): object
    {
        $rule = DB::table('election_rule')->where('course_master_pk', $coursePk)->lockForUpdate()->first();
        if (! $rule) {
            self::fail('course', 'This course has no Election Rules.');
        }

        return $rule;
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
