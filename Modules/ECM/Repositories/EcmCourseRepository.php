<?php

namespace Modules\ECM\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The courses the ECM module works with (ecm_courses). Every course dropdown in the
 * module takes its list from options(): the chosen courses that are still active,
 * or every active course while none has been chosen.
 */
class EcmCourseRepository
{
    private const ACTIVE = 1;

    /** @return Collection<int, string> pk => course_name: every active course, for the picker */
    public function allActive(): Collection
    {
        return DB::table('course_master')
            ->where('active_inactive', self::ACTIVE)
            ->orderBy('course_name')
            ->pluck('course_name', 'pk');
    }

    /** @return array<int, int> the chosen course_master.pk values */
    public function selectedIds(): array
    {
        return DB::table('ecm_courses')->pluck('course_master_pk')->map(fn ($pk) => (int) $pk)->all();
    }

    /** @return Collection<int, string> pk => course_name: the courses the module's dropdowns offer */
    public function options(): Collection
    {
        $selected = $this->selectedIds();
        $active = $this->allActive();

        return $selected === [] ? $active : $active->only($selected);
    }

    /**
     * Replaces the chosen courses with $coursePks (an empty list = every active course).
     *
     * @param  array<int, int>  $coursePks
     */
    public function save(array $coursePks): void
    {
        $now = now();
        $rows = collect($coursePks)->map(fn ($pk) => (int) $pk)->unique()->values()
            ->map(fn ($pk) => ['course_master_pk' => $pk, 'created_at' => $now, 'updated_at' => $now])
            ->all();

        DB::transaction(function () use ($rows) {
            DB::table('ecm_courses')->delete();
            if ($rows !== []) {
                DB::table('ecm_courses')->insert($rows);
            }
        });
    }
}
