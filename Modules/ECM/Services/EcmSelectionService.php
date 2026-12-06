<?php

namespace Modules\ECM\Services;

use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\ECM\Entities\EcmStudentSelection;
use Modules\ECM\Repositories\EcmSelectionRepository;

/**
 * Rules for choosing an ECM:
 *  - The group type comes from the entry link (ecm_choice_links); only the
 *    student's groups of that type are considered.
 *  - A student chooses once per course.
 *  - The limit that applies is the one set on the student's group of that type
 *    in the course. More than one such group is a setup error.
 *  - An ECM with no limit in that group is unlimited.
 *  - Seats are checked under a row lock, so the limit can't be exceeded.
 */
class EcmSelectionService
{
    public function __construct(protected EcmSelectionRepository $repository) {}

    /**
     * One entry per active course in which the student has a group of this type.
     *
     * @return Collection<int, array{course_pk:int, course_name:string, group_pk:?int, group_name:?string, error:?string, selection:?EcmStudentSelection, options:array}>
     */
    public function coursesFor(int $studentPk, int $groupTypePk): Collection
    {
        $selections = $this->repository->selectionsFor($studentPk);

        return $this->repository->studentGroups($studentPk, $groupTypePk)
            ->groupBy('course_pk')
            ->map(function (Collection $groups, $coursePk) use ($selections) {
                $group = $groups->count() === 1 ? $groups->first() : null;
                $selection = $selections->get($coursePk);

                return [
                    'course_pk' => (int) $coursePk,
                    'course_name' => $groups->first()->course_name,
                    'group_pk' => $group ? (int) $group->group_pk : null,
                    'group_name' => $group?->group_name,
                    'error' => $group === null
                        ? 'You are in more than one group of this type in this course ('
                            . $groups->pluck('group_name')->implode(', ')
                            . '). Please contact the administrator.'
                        : null,
                    'selection' => $selection,
                    'options' => ($selection || ! $group) ? [] : $this->options((int) $group->group_pk),
                ];
            })
            ->values();
    }

    /**
     * Active ECMs with seats left in a group.
     *
     * @return array<int, array{id:int, label:string, available:bool}>
     */
    public function options(?int $groupPk, ?int $exceptSelectionId = null): array
    {
        $limits = $groupPk ? $this->repository->limitsForGroup($groupPk) : [];
        $taken = $groupPk ? $this->repository->takenCountsForGroup($groupPk, $exceptSelectionId) : [];

        return $this->repository->activeEcms()->map(function ($ecm) use ($limits, $taken) {
            if (! array_key_exists($ecm->id, $limits)) {
                return ['id' => $ecm->id, 'label' => "{$ecm->ecm_name} (No limit)", 'available' => true];
            }

            $left = max(0, $limits[$ecm->id] - ($taken[$ecm->id] ?? 0));

            return [
                'id' => $ecm->id,
                'label' => $ecm->ecm_name . ($left > 0 ? " ({$left} left)" : ' (Full)'),
                'available' => $left > 0,
            ];
        })->values()->all();
    }

    /** A student chooses an ECM for one of their courses. */
    public function choose(int $studentPk, int $groupTypePk, int $coursePk, int $ecmId): EcmStudentSelection
    {
        $course = $this->coursesFor($studentPk, $groupTypePk)->firstWhere('course_pk', $coursePk)
            ?? throw new DomainException('You are not in an active group of this type in this course.');

        if ($course['error']) {
            throw new DomainException($course['error']);
        }
        if ($course['selection']) {
            throw new DomainException('You have already chosen an ECM for this course.');
        }

        try {
            return DB::transaction(function () use ($studentPk, $coursePk, $ecmId, $course) {
                $this->assertSeatAvailable($course['group_pk'], $ecmId);

                return $this->repository->create([
                    'student_master_pk' => $studentPk,
                    'course_master_pk' => $coursePk,
                    'group_map_pk' => $course['group_pk'],
                    'ecm_master_id' => $ecmId,
                ]);
            });
        } catch (QueryException $e) {
            // The unique (student, course) key caught a second submit racing the first
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw new DomainException('You have already chosen an ECM for this course.');
            }
            throw $e;
        }
    }

    /** Admin moves a student's selection to another ECM. */
    public function change(EcmStudentSelection $selection, int $ecmId, ?int $updatedBy): void
    {
        DB::transaction(function () use ($selection, $ecmId, $updatedBy) {
            $selection = $this->repository->lockSelection($selection->getKey());

            if ((int) $selection->ecm_master_id === $ecmId) {
                return;
            }

            $this->assertSeatAvailable($selection->group_map_pk, $ecmId, $selection->getKey());
            $this->repository->updateEcm($selection, $ecmId, $updatedBy);
        });
    }

    /** Must run inside a transaction: the limit row stays locked until commit. */
    private function assertSeatAvailable(?int $groupPk, int $ecmId, ?int $exceptSelectionId = null): void
    {
        if (! $this->repository->isActiveEcm($ecmId)) {
            throw new DomainException('Please select an active ECM.');
        }

        $limit = $groupPk ? $this->repository->lockLimit($groupPk, $ecmId) : null;
        if ($limit === null) {
            return; // no limit set: unlimited
        }

        if ($this->repository->countTaken($groupPk, $ecmId, $exceptSelectionId) >= $limit) {
            throw new DomainException('This ECM is full. Please choose another.');
        }
    }
}
