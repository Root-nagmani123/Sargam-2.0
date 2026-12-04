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
 */
class EcmLimitRepository
{
    private const ACTIVE = 1;

    /** @return Collection<int, string> pk => course_name */
    public function activeCourseOptions(): Collection
    {
        return CourseMaster::query()
            ->where('active_inactive', self::ACTIVE)
            ->orderBy('course_name')
            ->pluck('course_name', 'pk');
    }

    /**
     * Active groups mapped to an active course, labelled "Group (Type)".
     *
     * @return Collection<int, array{id: int, label: string}>
     */
    public function activeGroupOptions(int $coursePk): Collection
    {
        return $this->activeGroupQuery()
            ->where('course_name', $coursePk)
            ->with('courseGroupType:pk,type_name')
            ->orderBy('group_name')
            ->get(['pk', 'group_name', 'type_name'])
            ->map(fn (GroupTypeMasterCourseMasterMap $group) => [
                'id' => $group->pk,
                'label' => $group->courseGroupType?->type_name
                    ? "{$group->group_name} ({$group->courseGroupType->type_name})"
                    : $group->group_name,
            ])
            ->values();
    }

    /** An active group of an active course, or 404. */
    public function findActiveGroup(int $groupPk): GroupTypeMasterCourseMasterMap
    {
        return $this->activeGroupQuery()->with('courseGroup:pk,course_name')->findOrFail($groupPk);
    }

    /** @return Collection<int, EcmMaster> */
    public function activeEcms(): Collection
    {
        return EcmMaster::active()->orderBy('ecm_name')->get(['id', 'ecm_name']);
    }

    /** @return array<int, int> ecm_master_id => limit_value already saved for this group */
    public function limitsFor(GroupTypeMasterCourseMasterMap $group): array
    {
        return EcmLimit::query()
            ->where('group_map_pk', $group->pk)
            ->pluck('limit_value', 'ecm_master_id')
            ->all();
    }

    /**
     * Save the limits entered for one group.
     * A number inserts or updates that ECM's row (never a duplicate: the upsert
     * keys on the unique group + ECM index); a blank removes it. ECMs not in
     * $limits are left as they are.
     *
     * @param array<int, int|null> $limits ecm_master_id => limit_value
     */
    public function saveLimits(GroupTypeMasterCourseMasterMap $group, array $limits): void
    {
        $now = now();
        $rows = [];
        $clearedEcmIds = [];

        foreach ($limits as $ecmId => $value) {
            if ($value === null || $value === '') {
                $clearedEcmIds[] = (int) $ecmId;
                continue;
            }

            $rows[] = [
                'course_master_pk' => (int) $group->course_name,
                'group_map_pk' => $group->pk,
                'ecm_master_id' => (int) $ecmId,
                'limit_value' => (int) $value,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($group, $rows, $clearedEcmIds) {
            if ($rows !== []) {
                EcmLimit::upsert($rows, ['group_map_pk', 'ecm_master_id'], ['course_master_pk', 'limit_value', 'updated_at']);
            }

            if ($clearedEcmIds !== []) {
                EcmLimit::query()
                    ->where('group_map_pk', $group->pk)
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
