<?php

namespace App\Services\ClubSociety;

use App\Models\NoticeNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Club/ Society Election, Phase 5: carry office bearers forward to Phase I / Phase II
 * (BRD Feature C, C-01 to C-11).
 *
 * The source list is read as it stands on the copy date, Feature B changes included
 * (C-07). The review (C-04, C-05) checks enrolment in the target course: an OT who is
 * not enrolled is not copied; the Super Admin leaves the seat vacant (default) or picks
 * an enrolled OT. Nothing is written until copy() runs (C-06), and then in one
 * transaction: the target's Election Rules structure (copied from the source when the
 * target has none), new ACTIVE / VACANT rows with source_assignment_pk, the COPY entry
 * as the first line of the target's Change History (C-11) and, when asked, a published
 * appointment order for the target (C-03). The source course is never touched.
 *
 * A target that already has Election Rules keeps them: seats are matched by body name
 * and responsibility title, and a seat it does not have is listed and not copied.
 */
class CarryForwardService
{
    public const STATUS = [
        'COPY'         => 'Will be copied',
        'NOT_ENROLLED' => 'Not enrolled',
        'VACANT'       => 'Vacant in the source',
        'NOT_SELECTED' => 'Not copied (option off)',
        'NOT_IN_RULES' => 'No such seat in the target',
    ];

    private const RULE_COLUMNS = [
        'max_nominations_per_ot', 'shortfall_mode', 'gender_rule_enabled', 'gender_min_divisor',
        'two_post_mode', 'draw_run_by_employee_pk', 'dn_must_attend', 'members_must_attend',
        'revised_order_on_change', 'notify_on_change', 'carry_forward_mode',
    ];

    /** OTs enrolled in a course (student_master_course__map). */
    public static function enrolledPks(int $coursePk): array
    {
        if (! Schema::hasTable('student_master_course__map')) {
            return [];
        }

        return DB::table('student_master_course__map')
            ->where('course_master_pk', $coursePk)
            ->where('active_inactive', 1)
            ->pluck('student_master_pk')
            ->map(fn ($p) => (int) $p)
            ->unique()
            ->values()
            ->all();
    }

    /** A course is offered only when at least this share of the source's OT office bearers is enrolled in it. */
    public const MIN_OVERLAP = 0.5;

    /**
     * C-01: courses that start after the source, have no office bearers yet (no published
     * or copied list, no draw of their own), and continue the same programme.
     *
     * Sargam records no programme link between courses, so "the same programme" is read
     * from enrolment: at least MIN_OVERLAP of the source's OT office bearers (or, when it
     * has none, of its OTs) are enrolled in the target. The FC's Phase I qualifies (in the
     * Figma example 58 of 64); an unrelated in-service course, with none of them, does not.
     *
     * @return Collection<int, object{pk:int, label:string, start:?string, enrolled:int, of:int}>
     */
    public static function targets(int $sourcePk): Collection
    {
        $start = DB::table('course_master')->where('pk', $sourcePk)->value('start_year');

        $candidates = DB::table('course_master')
            ->where('pk', '!=', $sourcePk)
            ->when($start, fn ($q) => $q->where('start_year', '>', $start))
            ->whereNotIn('pk', DB::table('office_bearer_assignment')->whereIn('status', ['ACTIVE', 'VACANT', 'ENDED'])->select('course_master_pk'))
            ->whereNotIn('pk', DB::table('election_draw_run')->select('course_master_pk'))
            ->whereNotIn('pk', DB::table('appointment_order')->where('status', 'PUBLISHED')->select('course_master_pk'))
            ->orderBy('start_year')
            ->orderBy('course_name')
            ->get(['pk', 'course_name', 'couse_short_name', 'start_year']);
        if ($candidates->isEmpty()) {
            return collect();
        }

        $ots = self::sourceOts($sourcePk);
        if (! $ots) {
            return collect();
        }
        $overlap = self::overlap($ots, $candidates->pluck('pk')->map(fn ($p) => (int) $p)->all());
        $needed  = (int) ceil(count($ots) * self::MIN_OVERLAP);

        return $candidates
            ->filter(fn ($c) => ($overlap[(int) $c->pk] ?? 0) >= max(1, $needed))
            ->values()
            ->map(fn ($c) => (object) [
                'pk'       => (int) $c->pk,
                'label'    => $c->couse_short_name ?: $c->course_name,
                'start'    => $c->start_year,
                'enrolled' => (int) ($overlap[(int) $c->pk] ?? 0),
                'of'       => count($ots),
            ]);
    }

    /** The OTs holding a seat in the source now; when there are none, the source's OTs. */
    private static function sourceOts(int $sourcePk): array
    {
        $holders = DB::table('office_bearer_assignment')->where('course_master_pk', $sourcePk)->where('status', 'ACTIVE')
            ->where('person_type', 'OT')->whereNotNull('student_pk')->pluck('student_pk')->map(fn ($p) => (int) $p)->unique()->values()->all();
        if ($holders) {
            return $holders;
        }

        return ElectionSetupService::houseGroups($sourcePk)
            ->flatMap(fn ($h) => NominationService::houseMembers((int) $h->pk)->keys()->all())
            ->merge(self::enrolledPks($sourcePk))
            ->map(fn ($p) => (int) $p)->unique()->values()->all();
    }

    /** course pk => how many of $students are enrolled in it (course map or an active House). */
    private static function overlap(array $students, array $coursePks): array
    {
        $pairs = collect();
        if (Schema::hasTable('student_master_course__map')) {
            $pairs = $pairs->merge(DB::table('student_master_course__map')
                ->whereIn('course_master_pk', $coursePks)->whereIn('student_master_pk', $students)->where('active_inactive', 1)
                ->get(['course_master_pk as c', 'student_master_pk as s']));
        }
        $pairs = $pairs->merge(DB::table('student_course_group_map as m')
            ->join('group_type_master_course_master_map as g', 'g.pk', '=', 'm.group_type_master_course_master_map_pk')
            ->whereIn('g.course_name', $coursePks)->whereIn('m.student_master_pk', $students)
            ->where('m.active_inactive', 1)->where('g.active_inactive', 1)
            ->get(['g.course_name as c', 'm.student_master_pk as s']));

        return $pairs->unique(fn ($p) => $p->c . ':' . $p->s)->countBy(fn ($p) => (int) $p->c)->all();
    }

    /** C-03: what the dialog counts. */
    public static function counts(int $sourcePk): object
    {
        $rows = collect(OfficeBearerChangeService::current($sourcePk)->flatMap(fn ($b) => $b->rows));

        return (object) [
            'ot'    => $rows->where('type', 'OT')->where('vacant', false)->count(),
            'staff' => $rows->where('type', 'STAFF')->where('vacant', false)->count(),
        ];
    }

    /** C-04, C-05: every seat of the source with what the copy will do to it. */
    public static function review(int $sourcePk, int $targetPk, array $opts): object
    {
        $ot     = (bool) ($opts['ot'] ?? true);
        $staff  = (bool) ($opts['staff'] ?? true);
        $target = AppointmentOrderService::course($targetPk);
        $map    = self::mapping($sourcePk, $targetPk);
        $enrolled = self::enrolledPks($targetPk);

        $rows = [];
        $used = [];
        foreach (OfficeBearerChangeService::current($sourcePk) as $body) {
            foreach ($body->rows as $row) {
                $targetResp = $map === null ? $row->respPk : ($map[$row->respPk] ?? null);
                if ($targetResp !== null && $map !== null) {
                    $used[$targetResp] = ($used[$targetResp] ?? 0) + 1;
                    if ($used[$targetResp] > (int) DB::table('election_responsibility')->where('pk', $targetResp)->value('seats')) {
                        $targetResp = null;
                    }
                }

                [$status, $note] = match (true) {
                    $targetResp === null                    => ['NOT_IN_RULES', "{$target->short} Election Rules have no such seat; it is not copied."],
                    $row->type === 'OT' && ! $ot            => ['NOT_SELECTED', 'OT office bearers are not copied; the seat is left vacant.'],
                    $row->type === 'STAFF' && ! $staff      => ['NOT_SELECTED', "Staff are not copied; the staff set in {$target->short} Election Rules is used, or the seat is left vacant."],
                    $row->vacant                            => ['VACANT', 'Vacant in the source; stays vacant.'],
                    $row->type === 'OT' && ! in_array($row->studentPk, $enrolled, true) => ['NOT_ENROLLED', "Not enrolled in {$target->short}."],
                    default                                 => ['COPY', null],
                };

                $rows[] = (object) array_merge((array) $row, [
                    'body'       => $body->name,
                    'targetResp' => $targetResp,
                    'status'     => $status,
                    'label'      => self::STATUS[$status],
                    'note'       => $note,
                    'attention'  => in_array($status, ['NOT_ENROLLED', 'NOT_IN_RULES'], true),
                ]);
            }
        }

        $rows   = collect($rows);

        // Figma B3: "Not enrolled · IPS", the service the OT belongs to, where Sargam records it.
        $services = self::services($rows->where('status', 'NOT_ENROLLED')->pluck('studentPk')->filter()->all());
        $rows->each(fn ($r) => $r->service = $r->studentPk ? ($services[$r->studentPk] ?? null) : null);

        $copied = $rows->where('status', 'COPY')->pluck('studentPk')->filter()->all();
        $options = collect(array_diff($enrolled, $copied))->isEmpty()
            ? collect()
            : DB::table('student_master as s')->whereIn('s.pk', array_values(array_diff($enrolled, $copied)))
                ->get(['s.pk', 's.first_name', 's.middle_name', 's.last_name', 's.generated_OT_code', 's.photo_path', DrawService::genderSql('s')])
                ->map(fn ($s) => NominationService::person($s))
                ->sortBy('name')->values();

        return (object) [
            'source'      => AppointmentOrderService::course($sourcePk),
            'target'      => $target,
            'targetPk'    => $targetPk,
            'rows'        => $rows,
            'total'       => $rows->count(),
            'copy'        => $rows->where('status', 'COPY')->count(),
            'notEnrolled' => $rows->where('status', 'NOT_ENROLLED')->count(),
            'split'       => [
                'total' => ['ot' => $rows->where('type', 'OT')->count(), 'staff' => $rows->where('type', 'STAFF')->count()],
                'copy'  => ['ot' => $rows->where('status', 'COPY')->where('type', 'OT')->count(), 'staff' => $rows->where('status', 'COPY')->where('type', 'STAFF')->count()],
            ],
            'attention'   => $rows->where('attention', true)->count(),
            'options'     => $options,
            'createsRules' => $map === null,
            'opts'        => ['ot' => $ot, 'staff' => $staff],
        ];
    }

    /**
     * C-06: write the copy. $data: ot, staff, publish (bools), choice[source assignment
     * pk] = 'VACANT' or a student pk, and the order fields when publish is on.
     */
    public static function copy(int $sourcePk, int $targetPk, array $data, ?int $userPk): object
    {
        $opts = [
            'ot'    => filter_var($data['ot'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'staff' => filter_var($data['staff'] ?? true, FILTER_VALIDATE_BOOLEAN),
        ];
        $publish = filter_var($data['publish'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $choices = is_array($data['choice'] ?? null) ? $data['choice'] : [];

        $written = null;
        try {
            return DB::transaction(function () use ($sourcePk, $targetPk, $data, $userPk, $opts, $publish, $choices, &$written) {
                DB::table('election_rule')->where('course_master_pk', $sourcePk)->lockForUpdate()->first();
                if (! OfficeBearerChangeService::baseline($sourcePk)) {
                    self::fail('course', 'The office bearers of this course are not published yet.');
                }
                DB::table('course_master')->where('pk', $targetPk)->lockForUpdate()->first();
                if (! self::targets($sourcePk)->contains('pk', $targetPk)) {
                    self::fail('to', 'Choose a later course that has no office bearers yet and in which at least half of these OT office bearers are enrolled.');
                }

                $review = self::review($sourcePk, $targetPk, $opts);
                $picked = self::checkChoices($review, $choices);

                $header = null;
                if ($publish) {
                    $header = AppointmentOrderService::checkHeader(array_merge(['intro' => self::intro($review)], array_filter([
                        'order_no' => $data['order_no'] ?? null, 'order_date' => $data['order_date'] ?? null,
                        'signed_by' => $data['signed_by'] ?? null, 'signer_designation' => $data['signer_designation'] ?? null,
                        'intro' => $data['intro'] ?? null,
                    ], fn ($v) => $v !== null && $v !== '')));
                }

                $map    = self::ensureStructure($sourcePk, $targetPk, $userPk);
                $start  = $header['order_date'] ?? NominationService::now()->format('Y-m-d');
                $drafts = DB::table('office_bearer_assignment')->where('course_master_pk', $targetPk)
                    ->where('person_type', 'STAFF')->where('status', 'DRAFT')->get()->keyBy(fn ($a) => (int) $a->election_responsibility_pk);

                $copied = $vacant = 0;
                $seat = [];
                foreach ($review->rows as $row) {
                    if ($row->status === 'NOT_IN_RULES') {
                        continue;
                    }
                    $resp  = (int) $map[$row->respPk];
                    $rank  = $seat[$resp] = ($seat[$resp] ?? 0) + 1;
                    $draft = $row->type === 'STAFF' ? $drafts->get($resp) : null;

                    if ($row->status === 'NOT_SELECTED' && $draft) {
                        // Staff not copied: the target's own Election Rules staff take office.
                        DB::table('office_bearer_assignment')->where('pk', $draft->pk)->update(['status' => 'ACTIVE', 'start_date' => $start, 'draw_rank' => $rank]);
                        $drafts->forget($resp);
                        $copied++;
                        continue;
                    }
                    if ($draft && $row->status === 'COPY') {
                        // The copied staff member supersedes the target's draft.
                        DB::table('office_bearer_assignment')->where('pk', $draft->pk)->update(['status' => 'ENDED', 'end_date' => $start]);
                        $drafts->forget($resp);
                    }

                    [$status, $student, $employee, $via] = match ($row->status) {
                        'COPY'         => ['ACTIVE', $row->studentPk, $row->employeePk, 'COPY'],
                        'NOT_ENROLLED' => isset($picked[$row->pk]) ? ['ACTIVE', $picked[$row->pk], null, 'MANUAL'] : ['VACANT', null, null, 'COPY'],
                        default        => ['VACANT', null, null, 'COPY'],
                    };

                    DB::table('office_bearer_assignment')->insert([
                        'course_master_pk'           => $targetPk,
                        'election_responsibility_pk' => $resp,
                        'person_type'                => $row->type,
                        'student_pk'                 => $status === 'ACTIVE' ? $student : null,
                        'employee_pk'                => $status === 'ACTIVE' ? $employee : null,
                        'start_date'                 => $start,
                        'appointed_via'              => $via,
                        'draw_rank'                  => $rank,
                        'source_assignment_pk'       => $row->pk,
                        'status'                     => $status,
                        'created_by'                 => $userPk,
                    ]);
                    $status === 'ACTIVE' ? $copied++ : $vacant++;
                }

                $changePk = (int) DB::table('office_bearer_change')->insertGetId([
                    'course_master_pk' => $targetPk,
                    'change_type'      => 'COPY',
                    'source_course_pk' => $sourcePk,
                    'remarks'          => mb_substr("Copied from {$review->source->short}: {$copied} office bearers, {$vacant} seats vacant.", 0, 500),
                    'effective_date'   => $start,
                    'changed_by'       => $userPk,
                    'changed_at'       => NominationService::now(),
                    'in_revised_order' => 0,
                ], 'pk');

                $order = null;
                if ($header) {
                    $order = self::publishOrder($targetPk, $header, $userPk, $written);
                    DB::table('office_bearer_change')->where('pk', $changePk)->update(['appointment_order_pk' => (int) $order->pk]);
                }

                return (object) ['copied' => $copied, 'vacant' => $vacant, 'changePk' => $changePk, 'order' => $order, 'createdRules' => $review->createsRules];
            });
        } catch (\Throwable $e) {
            if ($written) {
                Storage::disk(AppointmentOrderService::DISK)->delete($written);
            }
            throw $e;
        }
    }

    /**
     * C-09: courses whose office bearers were copied rather than elected, for the Election
     * Drives list (Schedule Status "Not Needed", Randomisation Status "Copied from ...").
     *
     * @return Collection<int, object{coursePk:int, course:string, source:string, date:string}>
     */
    public static function copiedCourses(string $status = 'active', $coursePk = null): Collection
    {
        if (! Schema::hasTable('office_bearer_change') || ! Schema::hasColumn('office_bearer_change', 'source_course_pk')) {
            return collect();
        }

        $query = DB::table('office_bearer_change as ch')
            ->join('course_master as c', 'c.pk', '=', 'ch.course_master_pk')
            ->leftJoin('course_master as s', 's.pk', '=', 'ch.source_course_pk')
            ->where('ch.change_type', 'COPY')
            ->where('c.active_inactive', $status === 'archive' ? 0 : 1)
            ->orderByDesc('ch.pk');
        if (filled($coursePk) && is_scalar($coursePk) && ctype_digit((string) $coursePk)) {
            $query->where('ch.course_master_pk', (int) $coursePk);
        }

        return $query->get([
            'ch.course_master_pk', 'ch.effective_date',
            DB::raw("COALESCE(NULLIF(c.couse_short_name, ''), c.course_name) as course_label"),
            DB::raw("COALESCE(NULLIF(s.couse_short_name, ''), s.course_name) as source_label"),
        ])->unique('course_master_pk')->values()->map(fn ($r) => (object) [
            'coursePk' => (int) $r->course_master_pk,
            'course'   => (string) $r->course_label,
            'source'   => (string) ($r->source_label ?? '—'),
            'date'     => substr((string) $r->effective_date, 0, 10),
        ]);
    }

    /** student pk => service short name (IAS, IPS, ...), when the service tables are there. */
    private static function services(array $studentPks): array
    {
        if (! $studentPks || ! Schema::hasColumn('student_master', 'service_master_pk') || ! Schema::hasTable('service_master')) {
            return [];
        }

        return DB::table('student_master as s')
            ->join('service_master as v', 'v.pk', '=', 's.service_master_pk')
            ->whereIn('s.pk', $studentPks)
            ->get(['s.pk', 'v.service_short_name', 'v.service_name'])
            ->mapWithKeys(fn ($r) => [(int) $r->pk => trim((string) ($r->service_short_name ?: $r->service_name)) ?: null])
            ->filter()->all();
    }

    // ------------------------------------------------------------------ helpers

    /** The default opening paragraph of an order issued with the copy. */
    public static function intro(object $review): string
    {
        return "The office bearers of the {$review->source->name} are continued for the {$review->target->name}, as listed below.";
    }

    /** @return array<int, int> source assignment pk => chosen student pk */
    private static function checkChoices(object $review, array $choices): array
    {
        $allowed = $review->options->pluck('pk')->map(fn ($p) => (int) $p)->all();
        $picked = [];

        foreach ($review->rows->where('status', 'NOT_ENROLLED') as $row) {
            $choice = $choices[$row->pk] ?? 'VACANT';
            if ($choice === 'VACANT' || $choice === '' || $choice === null) {
                continue;
            }
            if (! is_numeric($choice) || ! in_array((int) $choice, $allowed, true)) {
                self::fail("choice.{$row->pk}", "{$row->body}, {$row->responsibility}: choose an OT enrolled in {$review->target->short}, or leave the seat vacant.");
            }
            if (in_array((int) $choice, $picked, true)) {
                self::fail("choice.{$row->pk}", "{$row->body}, {$row->responsibility}: that OT is already chosen for another seat.");
            }
            $picked[$row->pk] = (int) $choice;
        }

        return $picked;
    }

    /**
     * Source responsibility pk => target responsibility pk, or null for every seat when
     * the target has no Election Rules yet (they are created by copying).
     *
     * @return array<int, int|null>|null
     */
    private static function mapping(int $sourcePk, int $targetPk): ?array
    {
        if (! ElectionSetupService::rule($targetPk)) {
            return null;
        }

        $targetBodies = ElectionSetupService::bodies($targetPk)->keyBy(fn ($b) => $b->kind . '|' . self::norm($b->name));
        $targetResps  = ElectionSetupService::responsibilities($targetPk);
        $map = [];

        foreach (ElectionSetupService::bodies($sourcePk) as $body) {
            $tBody = $targetBodies->get($body->kind . '|' . self::norm($body->name));
            $tResps = $tBody ? collect($targetResps->get($tBody->pk, []))->keyBy(fn ($r) => self::norm($r->title)) : collect();
            foreach (ElectionSetupService::responsibilities($sourcePk)->get($body->pk, []) as $r) {
                $t = $tResps->get(self::norm($r->title));
                $map[(int) $r->pk] = $t && $t->person_type === $r->person_type ? (int) $t->pk : null;
            }
        }

        return $map;
    }

    /** The target's Election Rules: the existing ones, or a copy of the source's. */
    private static function ensureStructure(int $sourcePk, int $targetPk, ?int $userPk): array
    {
        $existing = self::mapping($sourcePk, $targetPk);
        if ($existing !== null) {
            return $existing;
        }

        $rule = ElectionSetupService::rule($sourcePk);
        DB::table('election_rule')->insert(array_merge(
            collect((array) $rule)->only(self::RULE_COLUMNS)->all(),
            ['course_master_pk' => $targetPk, 'copied_from_course_pk' => $sourcePk, 'updated_by' => $userPk]
        ));

        $houses = ElectionSetupService::houseGroups($targetPk)->keyBy(fn ($h) => self::norm($h->group_name));
        $resps  = ElectionSetupService::responsibilities($sourcePk);
        $bodyMap = $map = [];

        foreach (ElectionSetupService::bodies($sourcePk) as $body) {
            $newBody = (int) DB::table('election_body')->insertGetId([
                'course_master_pk'      => $targetPk,
                'kind'                  => $body->kind,
                'name'                  => $body->name,
                'house_group_pk'        => $body->kind === 'HOUSE' ? ($houses->get(self::norm($body->name))->pk ?? null) : null,
                'club_society_master_pk' => $body->club_society_master_pk,
                'display_order'         => $body->display_order,
                'meeting_venue'         => $body->meeting_venue,
            ], 'pk');
            $bodyMap[(int) $body->pk] = $newBody;

            foreach ($resps->get($body->pk, []) as $r) {
                $map[(int) $r->pk] = (int) DB::table('election_responsibility')->insertGetId([
                    'election_body_pk' => $newBody,
                    'title'            => $r->title,
                    'person_type'      => $r->person_type,
                    'seats'            => $r->seats,
                    'rank_order'       => $r->rank_order,
                ], 'pk');
            }
        }

        foreach (ElectionSetupService::posts($sourcePk) as $post) {
            DB::table('election_post')->insert([
                'course_master_pk' => $targetPk,
                'title'            => $post->title,
                'seats_per_house'  => $post->seats_per_house,
                'feeds_body_pk'    => $post->feeds_body_pk ? ($bodyMap[(int) $post->feeds_body_pk] ?? null) : null,
                'gender_rule'      => $post->gender_rule,
                'display_order'    => $post->display_order,
            ]);
        }

        return $map;
    }

    /** C-03: the target's own appointment order, built from the copied list. */
    private static function publishOrder(int $targetPk, array $header, ?int $userPk, ?string &$written): object
    {
        $now = NominationService::now();
        $draft = AppointmentOrderService::original($targetPk);
        $values = array_merge($header, ['type' => 'ORIGINAL', 'corr_no' => 0, 'status' => 'DRAFT', 'created_by' => $userPk]);
        if ($draft) {
            DB::table('appointment_order')->where('pk', $draft->pk)->update($values);
            $orderPk = (int) $draft->pk;
        } else {
            $orderPk = (int) DB::table('appointment_order')->insertGetId(array_merge($values, ['course_master_pk' => $targetPk]), 'pk');
        }

        $order = DB::table('appointment_order')->where('pk', $orderPk)->first();
        $order->status = 'PUBLISHED';
        $built = AppointmentOrderService::fromAssignments($targetPk);

        $path = 'notice_docs/appointment-order-' . $targetPk . '-' . $orderPk . '.pdf';
        Storage::disk(AppointmentOrderService::DISK)->put($path, AppointmentOrderService::pdf($targetPk, $order, $built));
        $written = $path;

        $course = AppointmentOrderService::course($targetPk);
        $notice = NoticeNotification::create([
            'notice_title'    => mb_substr("Appointment order: office bearers, {$course->short} ({$order->order_no})", 0, 255),
            'description'     => '<p>' . e("The appointment order {$order->order_no} dated " . Carbon::parse($order->order_date)->format('d/m/Y')
                . " for the office bearers of the {$course->name} is attached.") . '</p>',
            'notice_type'     => 'Office order',
            'display_date'    => $now->format('Y-m-d'),
            'document'        => $path,
            'target_audience' => 'All',
            'audience_mode'   => NoticeNotification::MODE_ALL,
            'created_by'      => (int) $userPk,
            'active_inactive' => 1,
        ]);

        DB::table('appointment_order')->where('pk', $orderPk)->update([
            'status' => 'PUBLISHED', 'pdf_path' => $path, 'published_at' => $now, 'published_by' => $userPk, 'notice_pk' => (int) $notice->pk,
        ]);

        return DB::table('appointment_order')->where('pk', $orderPk)->first();
    }

    private static function norm(?string $s): string
    {
        return trim(preg_replace('/\s+/', ' ', mb_strtolower(str_replace(['’', '‘'], "'", (string) $s))));
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
