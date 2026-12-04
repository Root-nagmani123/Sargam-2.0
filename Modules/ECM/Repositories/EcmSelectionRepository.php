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

    /**
     * The active group type an entry-link slug points to, or null.
     * (ecm_choice_links.slug -> course_group_type_master.pk)
     *
     * @return object{pk:int, type_name:string}|null
     */
    public function groupTypeBySlug(string $slug): ?object
    {
        return DB::table('ecm_choice_links as link')
            ->join('course_group_type_master as t', 't.pk', '=', 'link.group_type_pk')
            ->where('link.slug', $slug)
            ->where('link.status', self::ACTIVE)
            ->where('t.active_inactive', self::ACTIVE)
            ->select(['t.pk', 't.type_name'])
            ->first();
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

    /** @return Collection<int, EcmMaster> */
    public function activeEcms(): Collection
    {
        return EcmMaster::active()->orderBy('ecm_name')->get(['id', 'ecm_name']);
    }

    public function isActiveEcm(int $ecmId): bool
    {
        return EcmMaster::active()->whereKey($ecmId)->exists();
    }

    /** @return array<int, int> ecm_master_id => limit_value */
    public function limitsForGroup(int $groupPk): array
    {
        return EcmLimit::query()->where('group_map_pk', $groupPk)->pluck('limit_value', 'ecm_master_id')->all();
    }

    /** @return array<int, int> ecm_master_id => students already selected in this group */
    public function takenCountsForGroup(int $groupPk, ?int $exceptSelectionId = null): array
    {
        return EcmStudentSelection::query()
            ->where('group_map_pk', $groupPk)
            ->when($exceptSelectionId, fn ($q) => $q->whereKeyNot($exceptSelectionId))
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

    public function countTaken(int $groupPk, int $ecmId, ?int $exceptSelectionId = null): int
    {
        return EcmStudentSelection::query()
            ->where('group_map_pk', $groupPk)
            ->where('ecm_master_id', $ecmId)
            ->when($exceptSelectionId, fn ($q) => $q->whereKeyNot($exceptSelectionId))
            ->count();
    }

    /** @return Collection<int, EcmStudentSelection> keyed by course_master_pk */
    public function selectionsFor(int $studentPk): Collection
    {
        return EcmStudentSelection::query()
            ->with('ecmMaster:id,ecm_name')
            ->where('student_master_pk', $studentPk)
            ->get()
            ->keyBy('course_master_pk');
    }

    public function create(array $data): EcmStudentSelection
    {
        return EcmStudentSelection::create($data);
    }

    public function lockSelection(int $selectionId): EcmStudentSelection
    {
        return EcmStudentSelection::query()->lockForUpdate()->findOrFail($selectionId);
    }

    public function updateEcm(EcmStudentSelection $selection, int $ecmId, ?int $updatedBy): void
    {
        $selection->update(['ecm_master_id' => $ecmId, 'updated_by' => $updatedBy]);
    }

    /** Selections with student, course, group and ECM details, for the admin list. */
    public function listQuery(): QueryBuilder
    {
        return DB::table('ecm_student_selections as sel')
            ->join('ecm_masters as e', 'e.id', '=', 'sel.ecm_master_id')
            ->leftJoin('student_master as st', 'st.pk', '=', 'sel.student_master_pk')
            ->leftJoin('course_master as c', 'c.pk', '=', 'sel.course_master_pk')
            ->leftJoin('group_type_master_course_master_map as g', 'g.pk', '=', 'sel.group_map_pk')
            ->select([
                'sel.id',
                'sel.group_map_pk',
                'sel.ecm_master_id',
                'sel.created_at',
                'sel.updated_at',
                DB::raw("COALESCE(NULLIF(TRIM(st.display_name), ''), TRIM(CONCAT_WS(' ', st.first_name, st.middle_name, st.last_name))) as student_name"),
                'st.enrollment_no',
                'st.email',
                'st.contact_no',
                'c.course_name',
                'g.group_name',
                'e.ecm_name',
            ]);
    }
}
