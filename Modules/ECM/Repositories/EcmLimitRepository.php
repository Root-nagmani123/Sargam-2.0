<?php

namespace Modules\ECM\Repositories;

use App\Models\CourseMaster;
use App\Models\GroupTypeMasterCourseMasterMap;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\ECM\Entities\EcmLimit;
use Modules\ECM\Entities\EcmMaster;

/**
 * All database access for ECM limits (one row per course group + ECM).
 * Note: group_type_master_course_master_map.course_name holds course_master.pk
 * and .type_name holds course_group_type_master.pk.
 */
class EcmLimitRepository
{
    private const ACTIVE = 1;

    /** @return Collection<int, string> pk => course_name: the module's courses (Activity Courses page) */
    public function activeCourseOptions(): Collection
    {
        return app(EcmCourseRepository::class)->options();
    }

    /**
     * Active group types that have at least one active ECM in ECM Master:
     * only those can have ECM limits.
     *
     * @return Collection<int, string> pk => type_name
     */
    public function groupTypeOptions(): Collection
    {
        return DB::table('course_group_type_master as t')
            ->where('t.active_inactive', self::ACTIVE)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))
                ->from('ecm_masters as e')
                ->whereColumn('e.group_type_pk', 't.pk')
                ->where('e.status', EcmMaster::STATUS_ACTIVE))
            ->orderBy('t.type_name')
            ->pluck('t.type_name', 't.pk');
    }

    /**
     * Active groups of one group type in one active course
     * (group_type_master_course_master_map.course_name = course_master.pk), by name.
     *
     * @return Collection<int, array{id: int, label: string, course: string}>
     */
    public function activeGroupOptions(int $coursePk, int $groupTypePk): Collection
    {
        return $this->activeGroupQuery()
            ->where('course_name', $coursePk)
            ->where('type_name', $groupTypePk)
            ->with('courseGroup:pk,course_name')
            ->get(['pk', 'group_name', 'course_name'])
            ->map(fn (GroupTypeMasterCourseMasterMap $group) => [
                'id' => $group->pk,
                'label' => (string) $group->group_name,
                'course' => (string) ($group->courseGroup?->course_name ?? ''),
            ])
            ->sortBy([['course', 'asc'], ['label', 'asc']])
            ->values();
    }

    /**
     * The active groups (of active courses) among these pks. Missing or inactive ones are left out.
     *
     * @param  array<int, int>  $groupPks
     * @return Collection<int, GroupTypeMasterCourseMasterMap>
     */
    public function findActiveGroups(array $groupPks): Collection
    {
        return $this->activeGroupQuery()
            ->with(['courseGroup:pk,course_name', 'courseGroupType:pk,type_name'])
            ->whereIn('pk', $groupPks)
            ->orderBy('group_name')
            ->get();
    }

    /**
     * Active ECMs of one group type: a group is only offered ECMs of its own type.
     *
     * @return Collection<int, EcmMaster>
     */
    public function activeEcms(int $groupTypePk): Collection
    {
        return EcmMaster::active()
            ->forGroupType($groupTypePk)
            ->orderBy('ecm_name')
            ->get(['id', 'ecm_name']);
    }

    /**
     * Saved limits of these groups.
     *
     * @param  array<int, int>  $groupPks
     * @return array<int, array<int, int>> ecm_master_id => [group_map_pk => limit_value]
     */
    public function limitsFor(array $groupPks): array
    {
        $limits = [];

        EcmLimit::query()
            ->whereIn('group_map_pk', $groupPks)
            ->get(['group_map_pk', 'ecm_master_id', 'limit_value'])
            ->each(function (EcmLimit $row) use (&$limits) {
                $limits[(int) $row->ecm_master_id][(int) $row->group_map_pk] = (int) $row->limit_value;
            });

        return $limits;
    }

    /**
     * Save the same limits for every given group, under the chosen course
     * (ecm_limits.course_master_pk = $coursePk, whatever course the group sits in).
     * A number inserts or updates that ECM's row (never a duplicate: the upsert
     * keys on the unique group + ECM index); a blank removes it (unlimited). ECMs
     * not in $limits are left as they are in each group.
     *
     * @param  Collection<int, GroupTypeMasterCourseMasterMap>  $groups
     * @param  array<int, int|null>  $limits  ecm_master_id => limit_value
     */
    public function saveLimits(Collection $groups, array $limits, int $coursePk): void
    {
        $now = now();
        $rows = [];
        $clearedEcmIds = [];

        foreach ($limits as $ecmId => $value) {
            if ($value === null || $value === '') {
                $clearedEcmIds[] = (int) $ecmId;
                continue;
            }

            foreach ($groups as $group) {
                $rows[] = [
                    'course_master_pk' => $coursePk,
                    'group_map_pk' => $group->pk,
                    'ecm_master_id' => (int) $ecmId,
                    'limit_value' => (int) $value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::transaction(function () use ($groups, $rows, $clearedEcmIds) {
            foreach (array_chunk($rows, 500) as $chunk) {
                EcmLimit::upsert($chunk, ['group_map_pk', 'ecm_master_id'], ['course_master_pk', 'limit_value', 'updated_at']);
            }

            if ($clearedEcmIds !== []) {
                EcmLimit::query()
                    ->whereIn('group_map_pk', $groups->modelKeys())
                    ->whereIn('ecm_master_id', $clearedEcmIds)
                    ->delete();
            }
        });
    }

    /** Active group rows whose course is also active. */
    private function activeGroupQuery()
    {
        return GroupTypeMasterCourseMasterMap::query()
            ->where('active_inactive', self::ACTIVE)
            ->whereHas('courseGroup', fn ($q) => $q->where('active_inactive', self::ACTIVE));
    }
}
