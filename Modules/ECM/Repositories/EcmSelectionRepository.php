<?php

namespace Modules\ECM\Repositories;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\ECM\Entities\EcmLimit;
use Modules\ECM\Entities\EcmMaster;
use Modules\ECM\Entities\EcmStudentSelection;

/**
 * All database access for students' ECM selections.
 */
class EcmSelectionRepository
{
    private const ACTIVE = 1;

    public const STUDENT_NAME_SQL = "COALESCE(NULLIF(TRIM(st.display_name), ''), TRIM(CONCAT_WS(' ', st.first_name, st.middle_name, st.last_name)))";

    /**
     * The link for a slug only when it is open (link and group type active), else null.
     * See linkBySlug() for the fields.
     *
     * @return object|null
     */
    public function groupTypeBySlug(string $slug): ?object
    {
        $link = $this->linkBySlug($slug);

        return $link && $link->is_open ? $link : null;
    }

    /**
     * The choice link for a slug whatever its status, or null when no such slug.
     * `pk` / `type_name` are the group type; `is_open` is true only when both the link
     * and its group type are active. Also carries the page texts (title, subtitle, icon).
     *
     * @return object{id:int, pk:int, type_name:string, course_pk:?int, can_update:int, selection_mode:string, title:?string, subtitle:?string, icon:?string, is_open:bool}|null
     */
    public function linkBySlug(string $slug): ?object
    {
        $link = DB::table('ecm_choice_links as link')
            ->leftJoin('course_group_type_master as t', 't.pk', '=', 'link.group_type_pk')
            ->where('link.slug', $slug)
            ->select([
                'link.id',
                'link.group_type_pk as pk',
                't.type_name',
                'link.course_pk',
                'link.can_update',
                'link.selection_mode',
                'link.allow_repeat',
                'link.title',
                'link.subtitle',
                'link.icon',
                'link.status',
                't.active_inactive as type_status',
            ])
            ->first();

        if ($link) {
            $link->is_open = (int) $link->status === self::ACTIVE && (int) $link->type_status === self::ACTIVE;
        }

        return $link;
    }

    /**
     * The student's active groups of one group type, in active courses.
     *
     * @return Collection<int, object{course_pk:int, course_name:string, group_pk:int, group_name:string}>
     */
    public function studentGroups(int $studentPk, int $groupTypePk): Collection
    {
        return DB::table('student_course_group_map as s')
            ->join('group_type_master_course_master_map as g', 'g.pk', '=', 's.group_type_master_course_master_map_pk')
            ->join('course_master as c', 'c.pk', '=', 'g.course_name')
            ->where('s.student_master_pk', $studentPk)
            ->where('g.type_name', $groupTypePk) // holds course_group_type_master.pk
            ->where('s.active_inactive', self::ACTIVE)
            ->where('g.active_inactive', self::ACTIVE)
            ->where('c.active_inactive', self::ACTIVE)
            ->select(['c.pk as course_pk', 'c.course_name', 'g.pk as group_pk', 'g.group_name'])
            ->orderBy('c.course_name')
            ->get();
    }

    /**
     * Active ECMs of one group type (every ECM belongs to a group type).
     *
     * @return Collection<int, EcmMaster>
     */
    public function activeEcms(?int $groupTypePk): Collection
    {
        if (! $groupTypePk) {
            return collect();
        }

        return EcmMaster::active()->forGroupType($groupTypePk)->orderBy('ecm_name')->get(['id', 'ecm_name']);
    }

    /** True when the ECM is active and belongs to this group type. */
    public function isActiveEcm(int $ecmId, ?int $groupTypePk): bool
    {
        return $groupTypePk !== null
            && EcmMaster::active()->forGroupType($groupTypePk)->whereKey($ecmId)->exists();
    }

    /** The group type (course_group_type_master.pk) of a course group, or null. */
    public function groupTypeOfGroup(?int $groupPk): ?int
    {
        if (! $groupPk) {
            return null;
        }

        $type = DB::table('group_type_master_course_master_map')->where('pk', $groupPk)->value('type_name');

        return $type ? (int) $type : null;
    }

    /** @return array<int, int> ecm_master_id => limit_value */
    public function limitsForGroup(int $groupPk): array
    {
        return EcmLimit::query()->where('group_map_pk', $groupPk)->pluck('limit_value', 'ecm_master_id')->all();
    }

    /**
     * Seats are counted per drive: only selections made through the same choice link
     * (null = rows saved before links were recorded) take a seat.
     *
     * @param  array<int, int>  $exceptSelectionIds  selections whose seats count as free (the student's own)
     * @return array<int, int> ecm_master_id => students already selected in this group
     */
    public function takenCountsForGroup(int $groupPk, ?int $linkId, array $exceptSelectionIds = []): array
    {
        return $this->whereLink(EcmStudentSelection::query(), $linkId)
            ->where('group_map_pk', $groupPk)
            ->when($exceptSelectionIds, fn ($q) => $q->whereKeyNot($exceptSelectionIds))
            ->selectRaw('ecm_master_id, COUNT(*) as taken')
            ->groupBy('ecm_master_id')
            ->pluck('taken', 'ecm_master_id')
            ->map(fn ($taken) => (int) $taken)
            ->all();
    }

    /**
     * The limit for one ECM in one group, locking that limit row until the
     * transaction ends so two students can't both take the last seat.
     * Null when no limit is set (unlimited).
     */
    public function lockLimit(int $groupPk, int $ecmId): ?int
    {
        return EcmLimit::query()
            ->where('group_map_pk', $groupPk)
            ->where('ecm_master_id', $ecmId)
            ->lockForUpdate()
            ->value('limit_value');
    }

    /** Seats taken by one ECM in one group in one drive. @param array<int, int> $exceptSelectionIds */
    public function countTaken(int $groupPk, int $ecmId, ?int $linkId, array $exceptSelectionIds = []): int
    {
        return $this->whereLink(EcmStudentSelection::query(), $linkId)
            ->where('group_map_pk', $groupPk)
            ->where('ecm_master_id', $ecmId)
            ->when($exceptSelectionIds, fn ($q) => $q->whereKeyNot($exceptSelectionIds))
            ->count();
    }

    /**
     * The student's selections made through one choice link, grouped by course_master_pk.
     *
     * @return Collection<int, Collection<int, EcmStudentSelection>>
     */
    public function selectionsFor(int $studentPk, ?int $linkId): Collection
    {
        return $this->whereLink(EcmStudentSelection::query(), $linkId)
            ->with('ecmMaster:id,ecm_name')
            ->where('student_master_pk', $studentPk)
            ->orderBy('id')
            ->get()
            ->groupBy('course_master_pk');
    }

    /**
     * Activities the student chose in this course through OTHER links (earlier drives)
     * of the same group type. A link with allow_repeat off blocks these.
     *
     * @return array<int, int> ecm_master_id values
     */
    public function previousEcmIds(int $studentPk, int $coursePk, ?int $groupTypePk, ?int $linkId): array
    {
        if (! $groupTypePk) {
            return [];
        }

        return DB::table('ecm_student_selections as sel')
            ->join('ecm_masters as e', 'e.id', '=', 'sel.ecm_master_id')
            ->where('sel.student_master_pk', $studentPk)
            ->where('sel.course_master_pk', $coursePk)
            ->where('e.group_type_pk', $groupTypePk)
            ->where(fn ($q) => $linkId
                ? $q->where('sel.choice_link_id', '!=', $linkId)->orWhereNull('sel.choice_link_id')
                : $q->whereNotNull('sel.choice_link_id'))
            ->distinct()
            ->pluck('sel.ecm_master_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * The student's selections in one course through one link, locked until the
     * transaction ends. The lock also covers the empty range on the (student, course, …)
     * key, so two submits for the same course run one after the other.
     *
     * @return Collection<int, EcmStudentSelection>
     */
    public function lockStudentCourse(int $studentPk, int $coursePk, ?int $linkId): Collection
    {
        return $this->whereLink(EcmStudentSelection::query(), $linkId)
            ->where('student_master_pk', $studentPk)
            ->where('course_master_pk', $coursePk)
            ->lockForUpdate()
            ->get();
    }

    /**
     * A student's selections in one course through one link (with activity names), oldest first.
     *
     * @return Collection<int, EcmStudentSelection>
     */
    public function selectionsInCourse(int $studentPk, int $coursePk, ?int $linkId): Collection
    {
        return $this->whereLink(EcmStudentSelection::query(), $linkId)
            ->with('ecmMaster:id,ecm_name')
            ->where('student_master_pk', $studentPk)
            ->where('course_master_pk', $coursePk)
            ->orderBy('id')
            ->get();
    }

    /** Marks a student's selections in a course through one link as changed by this admin, now. */
    public function touchCourse(int $studentPk, int $coursePk, ?int $linkId, ?int $updatedBy): void
    {
        $this->whereLink(EcmStudentSelection::query(), $linkId)
            ->where('student_master_pk', $studentPk)
            ->where('course_master_pk', $coursePk)
            ->update(['updated_by' => $updatedBy, 'updated_at' => now()]);
    }

    /**
     * A choice link by id, in the shape linkBySlug() gives (null when there is none).
     *
     * @return object|null
     */
    public function linkById(int $id): ?object
    {
        $slug = DB::table('ecm_choice_links')->where('id', $id)->value('slug');

        return $slug === null ? null : $this->linkBySlug($slug);
    }

    /**
     * For the admin's Assign Activities: active students in an active group of the
     * link's type in this course who have chosen nothing through this link yet.
     *
     * @return Collection<int, object{student_pk:int, student_name:string, ot_code:?string, group_name:string}>
     */
    public function assignCandidates(int $linkId, int $groupTypePk, int $coursePk): Collection
    {
        $query = DB::table('student_course_group_map as s')
            ->join('group_type_master_course_master_map as g', 'g.pk', '=', 's.group_type_master_course_master_map_pk')
            ->join('student_master as st', 'st.pk', '=', 's.student_master_pk')
            ->where('s.active_inactive', self::ACTIVE)
            ->where('g.active_inactive', self::ACTIVE)
            ->where('g.type_name', $groupTypePk)
            ->where('g.course_name', $coursePk)
            ->whereNotExists(fn ($x) => $x->selectRaw('1')
                ->from('ecm_student_selections as ps')
                ->whereColumn('ps.student_master_pk', 's.student_master_pk')
                ->where('ps.course_master_pk', $coursePk)
                ->where('ps.choice_link_id', $linkId))
            ->groupBy('s.student_master_pk')
            ->orderByRaw('MAX(' . self::STUDENT_NAME_SQL . ')')
            ->select([
                's.student_master_pk as student_pk',
                DB::raw('MAX(' . self::STUDENT_NAME_SQL . ') as student_name'),
                DB::raw('MAX(st.generated_OT_code) as ot_code'),
                DB::raw("GROUP_CONCAT(DISTINCT g.group_name ORDER BY g.group_name SEPARATOR ', ') as group_name"),
            ]);

        return $this->whereActiveStudent($query, 's.student_master_pk')->get();
    }

    /** Scopes a selections query to one choice link; null = rows saved before links were recorded. */
    private function whereLink($query, ?int $linkId)
    {
        return $linkId ? $query->where('choice_link_id', $linkId) : $query->whereNull('choice_link_id');
    }

    /** The selection mode (single / multiple) of a choice link, or null when unknown. */
    public function linkMode(?int $choiceLinkId): ?string
    {
        return $choiceLinkId
            ? DB::table('ecm_choice_links')->where('id', $choiceLinkId)->value('selection_mode')
            : null;
    }

    public function create(array $data): EcmStudentSelection
    {
        return EcmStudentSelection::create($data);
    }

    /** @param array<int, int> $ids */
    public function deleteSelections(array $ids): void
    {
        if ($ids) {
            EcmStudentSelection::query()->whereKey($ids)->delete();
        }
    }

    /**
     * The list filters from request input: positive ids, or null when not set.
     *
     * @return array{group_type:?int, course:?int, choice_link:?int}
     */
    public static function filtersFrom(array $input): array
    {
        $id = fn (string $key) => ($v = (int) ($input[$key] ?? 0)) > 0 ? $v : null;

        return ['group_type' => $id('group_type'), 'course' => $id('course'), 'choice_link' => $id('choice_link')];
    }

    /** The admin-facing name of a choice link: its name, else its slug (links made before names). */
    public const LINK_NAME_SQL = "COALESCE(NULLIF(TRIM(link.name), ''), link.slug)";

    /**
     * The admin list: one row per student + course + choice link, with all the activities chosen
     * through that link. MySQL runs with ONLY_FULL_GROUP_BY, so every column that is
     * not grouped on is aggregated.
     *
     * @param  array{group_type?:?int, course?:?int, choice_link?:?int}  $filters
     */
    public function listQuery(array $filters = []): QueryBuilder
    {
        $query = DB::table('ecm_student_selections as sel')
            ->join('ecm_masters as e', 'e.id', '=', 'sel.ecm_master_id')
            ->leftJoin('student_master as st', 'st.pk', '=', 'sel.student_master_pk')
            ->leftJoin('course_master as c', 'c.pk', '=', 'sel.course_master_pk')
            ->leftJoin('group_type_master_course_master_map as g', 'g.pk', '=', 'sel.group_map_pk')
            ->leftJoin('course_group_type_master as gt', 'gt.pk', '=', 'g.type_name')
            ->leftJoin('ecm_choice_links as link', 'link.id', '=', 'sel.choice_link_id')
            ->groupBy('sel.student_master_pk', 'sel.course_master_pk', 'sel.choice_link_id')
            ->select([
                'sel.student_master_pk',
                'sel.course_master_pk',
                'sel.choice_link_id',
                DB::raw('MAX(' . self::STUDENT_NAME_SQL . ') as student_name'),
                DB::raw('MAX(st.generated_OT_code) as ot_code'),
                DB::raw('MAX(st.enrollment_no) as enrollment_no'),
                DB::raw('MAX(st.email) as email'),
                DB::raw('MAX(st.contact_no) as contact_no'),
                DB::raw('MAX(c.course_name) as course_name'),
                DB::raw('MAX(gt.type_name) as group_type_name'),
                DB::raw('MAX(g.group_name) as group_name'),
                DB::raw("GROUP_CONCAT(e.ecm_name ORDER BY e.ecm_name SEPARATOR '||') as ecm_names"),
                DB::raw('COUNT(*) as ecm_count'),
                DB::raw('MAX(' . self::LINK_NAME_SQL . ') as link_name'),
                DB::raw('MAX(link.selection_mode) as selection_mode'),
                DB::raw('MAX(sel.updated_at) as updated_at'),
            ]);

        return $this->applySelectionFilters($query, $filters);
    }

    /**
     * Rows for the export / print: the filtered list, narrowed by the grid's search
     * text (any of name, OT code, email, contact, course, group or activity), by name.
     *
     * @param  array{group_type?:?int, course?:?int, choice_link?:?int}  $filters
     */
    public function exportRows(array $filters, string $search = ''): Collection
    {
        $query = $this->listQuery($filters);

        if ($search !== '') {
            $like = "%{$search}%";
            $query->where(fn ($q) => $q
                ->whereRaw(self::STUDENT_NAME_SQL . ' LIKE ?', [$like])
                ->orWhere('st.generated_OT_code', 'like', $like)
                ->orWhere('st.email', 'like', $like)
                ->orWhere('st.contact_no', 'like', $like)
                ->orWhere('c.course_name', 'like', $like)
                ->orWhere('g.group_name', 'like', $like)
                // A student + course matches when any of its activities does.
                ->orWhereExists(fn ($x) => $x->selectRaw('1')
                    ->from('ecm_student_selections as s2')
                    ->join('ecm_masters as e2', 'e2.id', '=', 's2.ecm_master_id')
                    ->whereColumn('s2.student_master_pk', 'sel.student_master_pk')
                    ->whereColumn('s2.course_master_pk', 'sel.course_master_pk')
                    ->whereRaw('s2.choice_link_id <=> sel.choice_link_id')
                    ->where('e2.ecm_name', 'like', $like)));
        }

        return $query
            ->orderByRaw('MAX(c.course_name)')
            ->orderByRaw('MAX(' . self::STUDENT_NAME_SQL . ')')
            ->get();
    }

    /**
     * Counts for the cards above the list, under the same filters:
     *  - activities: each activity with the number of students (student + course) who chose it;
     *    active activities of the filtered group type show even at 0
     *  - chosen:   students (student + course) with at least one activity
     *  - eligible: students in an active group of a type that has activities (or of the
     *              filtered type / the link's type and course) in an active course
     *  - pending:  eligible students with no activity of their group's type in that course
     *
     * @param  array{group_type?:?int, course?:?int, choice_link?:?int}  $filters
     * @return array{activities: array<int, array{id:int, name:string, students:int}>, chosen:int, eligible:int, pending:int}
     */
    public function summary(array $filters): array
    {
        $counts = $this->applySelectionFilters(
            DB::table('ecm_student_selections as sel')
                ->join('ecm_masters as e', 'e.id', '=', 'sel.ecm_master_id')
                ->leftJoin('group_type_master_course_master_map as g', 'g.pk', '=', 'sel.group_map_pk'),
            $filters
        )
            ->groupBy('e.id', 'e.ecm_name')
            ->select(['e.id', 'e.ecm_name', DB::raw('COUNT(DISTINCT sel.student_master_pk, sel.course_master_pk) as students')])
            ->get()
            ->keyBy('id');

        $chosen = (int) $this->applySelectionFilters(
            DB::table('ecm_student_selections as sel')
                ->leftJoin('group_type_master_course_master_map as g', 'g.pk', '=', 'sel.group_map_pk'),
            $filters
        )->selectRaw('COUNT(DISTINCT sel.student_master_pk, sel.course_master_pk) as n')->value('n');

        // The group type the cards are about: the filter's, else the link's.
        $scope = $this->eligibleScope($filters);

        // Active activities of that type are listed even when nobody chose them yet.
        $activities = EcmMaster::active()
            ->when($scope['group_type'], fn ($q, $type) => $q->forGroupType($type))
            ->get(['id', 'ecm_name'])
            ->keyBy('id')
            ->map(fn ($e) => ['id' => (int) $e->id, 'name' => $e->ecm_name, 'students' => 0]);

        foreach ($counts as $id => $row) {
            $activities[(int) $id] = ['id' => (int) $id, 'name' => $row->ecm_name, 'students' => (int) $row->students];
        }

        $eligible = $scope['empty'] ? null : $this->eligibleQuery($scope);

        return [
            'activities' => $activities->sortBy([['students', 'desc'], ['name', 'asc']])->values()->all(),
            'chosen' => $chosen,
            'eligible' => $eligible ? (int) (clone $eligible)->selectRaw(self::ELIGIBLE_COUNT_SQL . ' as n')->value('n') : 0,
            'pending' => $eligible
                ? (int) $this->wherePending($eligible, $filters)->selectRaw(self::ELIGIBLE_COUNT_SQL . ' as n')->value('n')
                : 0,
        ];
    }

    /**
     * The students behind the Pending card, for its export: one row per student, course
     * and group type, with their details, ordered by course and name.
     *
     * @param  array{group_type?:?int, course?:?int, choice_link?:?int}  $filters
     */
    public function pendingRows(array $filters): Collection
    {
        $scope = $this->eligibleScope($filters);
        if ($scope['empty']) {
            return collect();
        }

        return $this->wherePending($this->eligibleQuery($scope), $filters)
            ->join('student_master as st', 'st.pk', '=', 's.student_master_pk')
            ->leftJoin('course_group_type_master as gt', 'gt.pk', '=', 'g.type_name')
            ->groupBy('s.student_master_pk', 'c.pk', 'g.type_name')
            ->select([
                DB::raw('MAX(' . self::STUDENT_NAME_SQL . ') as student_name'),
                DB::raw('MAX(st.generated_OT_code) as ot_code'),
                DB::raw('MAX(st.email) as email'),
                DB::raw('MAX(st.contact_no) as contact_no'),
                DB::raw('MAX(c.course_name) as course_name'),
                DB::raw('MAX(gt.type_name) as group_type_name'),
                DB::raw("GROUP_CONCAT(DISTINCT g.group_name ORDER BY g.group_name SEPARATOR ', ') as group_name"),
            ])
            ->orderByRaw('MAX(c.course_name)')
            ->orderByRaw('MAX(' . self::STUDENT_NAME_SQL . ')')
            ->get();
    }

    /**
     * Narrows eligibleQuery() to students with no activity of their group's type in the
     * course; with a link filter, to those with nothing chosen through that link.
     */
    private function wherePending(QueryBuilder $eligible, array $filters): QueryBuilder
    {
        return $eligible->whereNotExists(fn ($x) => $x->selectRaw('1')
            ->from('ecm_student_selections as ps')
            ->join('ecm_masters as pe', 'pe.id', '=', 'ps.ecm_master_id')
            ->whereColumn('ps.student_master_pk', 's.student_master_pk')
            ->whereColumn('ps.course_master_pk', 'c.pk')
            ->whereColumn('pe.group_type_pk', 'g.type_name')
            ->when($filters['choice_link'] ?? null, fn ($q, $link) => $q->where('ps.choice_link_id', $link)));
    }

    /** @param array<int, int> $ids @return array<int, string> ecm_masters.id => ecm_name */
    public function ecmNames(array $ids): array
    {
        return $ids === [] ? [] : EcmMaster::query()->whereKey(array_unique($ids))->pluck('ecm_name', 'id')->all();
    }

    /** One ecm_selection_logs row (see EcmSelectionService::replaceSet()). */
    public function writeLog(array $row): void
    {
        DB::table('ecm_selection_logs')->insert($row + ['created_at' => now()]);
    }

    /**
     * The log of one student + course + link, newest first, with who did each change
     * (user_credentials name, else user name).
     *
     * @return Collection<int, object{action:string, activities_before:?string, activities_after:?string, done_by_name:?string, created_at:string}>
     */
    public function logsFor(int $studentPk, int $coursePk, ?int $linkId): Collection
    {
        return DB::table('ecm_selection_logs as l')
            ->leftJoin('user_credentials as u', 'u.pk', '=', 'l.done_by')
            ->where('l.student_master_pk', $studentPk)
            ->where('l.course_master_pk', $coursePk)
            ->where(fn ($q) => $linkId ? $q->where('l.choice_link_id', $linkId) : $q->whereNull('l.choice_link_id'))
            ->orderByDesc('l.id')
            ->get([
                'l.action',
                'l.activities_before',
                'l.activities_after',
                'l.created_at',
                DB::raw("COALESCE(NULLIF(TRIM(CONCAT_WS(' ', u.first_name, u.last_name)), ''), u.user_name) as done_by_name"),
                'u.user_category as done_by_category',
            ]);
    }

    /** One count per student, course and group type. */
    private const ELIGIBLE_COUNT_SQL = 'COUNT(DISTINCT s.student_master_pk, c.pk, g.type_name)';

    /**
     * The group type and course the pending count covers. A choice link narrows to its
     * group type and, if it has one, its course; a link that contradicts the other
     * filters leaves nothing (empty).
     *
     * @param  array{group_type?:?int, course?:?int, choice_link?:?int}  $filters
     * @return array{group_type:?int, course:?int, empty:bool}
     */
    private function eligibleScope(array $filters): array
    {
        $type = $filters['group_type'] ?? null;
        $course = $filters['course'] ?? null;

        if (! empty($filters['choice_link'])) {
            $link = DB::table('ecm_choice_links')->where('id', $filters['choice_link'])->first(['group_type_pk', 'course_pk']);
            if (! $link
                || ($type && (int) $type !== (int) $link->group_type_pk)
                || ($course && $link->course_pk && (int) $course !== (int) $link->course_pk)) {
                return ['group_type' => $type, 'course' => $course, 'empty' => true];
            }
            $type = (int) $link->group_type_pk;
            $course = $course ?: ($link->course_pk ? (int) $link->course_pk : null);
        }

        return ['group_type' => $type ? (int) $type : null, 'course' => $course ? (int) $course : null, 'empty' => false];
    }

    /**
     * Active students in an active group, in an active course, of the scoped group type —
     * or, with no type, of any type that has an active activity.
     *
     * @param  array{group_type:?int, course:?int}  $scope
     */
    private function eligibleQuery(array $scope): QueryBuilder
    {
        return $this->whereActiveStudent(DB::table('student_course_group_map as s'), 's.student_master_pk')
            ->join('group_type_master_course_master_map as g', 'g.pk', '=', 's.group_type_master_course_master_map_pk')
            ->join('course_master as c', 'c.pk', '=', 'g.course_name')
            ->where('s.active_inactive', self::ACTIVE)
            ->where('g.active_inactive', self::ACTIVE)
            ->where('c.active_inactive', self::ACTIVE)
            ->when($scope['course'], fn ($q, $course) => $q->where('c.pk', $course))
            ->when(
                $scope['group_type'],
                fn ($q, $type) => $q->where('g.type_name', $type),
                fn ($q) => $q->whereIn('g.type_name', EcmMaster::active()->whereNotNull('group_type_pk')->select('group_type_pk'))
            );
    }

    /**
     * Group type (of the selection's group), course and choice link filters on a
     * query over ecm_student_selections as sel joined to its group as g.
     *
     * @param  array{group_type?:?int, course?:?int, choice_link?:?int}  $filters
     */
    private function applySelectionFilters(QueryBuilder $query, array $filters): QueryBuilder
    {
        return $this->whereActiveStudent($query, 'sel.student_master_pk')
            ->when($filters['group_type'] ?? null, fn ($q, $type) => $q->where('g.type_name', $type))
            ->when($filters['course'] ?? null, fn ($q, $course) => $q->where('sel.course_master_pk', $course))
            ->when($filters['choice_link'] ?? null, fn ($q, $link) => $q->where('sel.choice_link_id', $link));
    }

    /**
     * Only active students: a student (user_credentials.user_category = 'S') whose
     * login row is active (Active_inactive = 1); user_credentials.user_id is student_master.pk.
     */
    private function whereActiveStudent(QueryBuilder $query, string $studentColumn): QueryBuilder
    {
        return $query->whereExists(fn ($x) => $x->selectRaw('1')
            ->from('user_credentials as uc')
            ->whereColumn('uc.user_id', $studentColumn)
            ->where('uc.user_category', 'S')
            ->where('uc.Active_inactive', self::ACTIVE));
    }

    /** @return Collection<int, string> pk => type_name: group types that have an activity in ECM Master */
    public function filterGroupTypes(): Collection
    {
        return DB::table('course_group_type_master as t')
            ->whereIn('t.pk', EcmMaster::query()->whereNotNull('group_type_pk')->select('group_type_pk'))
            ->orderBy('t.type_name')
            ->pluck('t.type_name', 't.pk');
    }

    /** @return Collection<int, string> pk => course_name: the module's courses (Activity Courses page) */
    public function filterCourses(): Collection
    {
        return app(EcmCourseRepository::class)->options();
    }

    /**
     * Every choice link, newest first, for the filter.
     *
     * @return Collection<int, object{id:int, label:string, group_type_pk:int, course_pk:?int}>
     */
    public function filterChoiceLinks(): Collection
    {
        return DB::table('ecm_choice_links as link')
            ->leftJoin('course_master as c', 'c.pk', '=', 'link.course_pk')
            ->orderByDesc('link.id')
            ->get(['link.id', DB::raw(self::LINK_NAME_SQL . ' as label'), 'link.group_type_pk', 'link.course_pk', 'c.course_name', 'link.status', 'link.selection_mode']);
    }
}
