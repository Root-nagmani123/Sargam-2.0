<?php

namespace Modules\ECM\Services;

use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\ECM\Entities\EcmChoiceLink;
use Modules\ECM\Entities\EcmStudentSelection;
use Modules\ECM\Repositories\EcmSelectionRepository;

/**
 * Rules for choosing ECMs:
 *  - The group type comes from the entry link (ecm_choice_links); only the
 *    student's groups of that type are considered, and only ECMs of that type offered.
 *  - Choices belong to the link (drive) they were made through: several links may run
 *    for the same group type and course, each with its own choices and seat counts.
 *  - The link decides how many ECMs a student picks per course (selection_mode:
 *    single = exactly one, multiple = one or more), whether they may change
 *    their choice while the link is active (can_update; otherwise they choose once),
 *    and whether activities chosen through an earlier link of the same group type
 *    and course may be chosen again (allow_repeat; off = those are blocked).
 *  - The limit that applies is the one set on the student's group of that type
 *    in the course, counted within the link. More than one such group is a setup error.
 *  - An ECM with no limit in that group is unlimited.
 *  - Seats are checked under a row lock, so a student can't exceed the limit.
 *    The administrator is not bound by limits or allow_repeat: they may assign any active ECM.
 */
class EcmSelectionService
{
    /** Log actions (ecm_selection_logs.action): a student's own, then an administrator's. */
    public const LOG_CHOSEN = 'chosen';

    public const LOG_UPDATED = 'updated';

    public const LOG_ASSIGNED = 'assigned';

    public const LOG_CHANGED = 'changed';

    public const LOG_ACTIONS = [
        self::LOG_CHOSEN => 'Chosen by OT',
        self::LOG_UPDATED => 'Updated by OT',
        self::LOG_ASSIGNED => 'Assigned by admin',
        self::LOG_CHANGED => 'Changed by admin',
    ];

    public function __construct(protected EcmSelectionRepository $repository) {}

    /**
     * One entry per active course in which the student has a group of this type, with
     * their choices through this link. Options are worked out while the student can
     * still choose: before the first choice, or at any time when $canUpdate. The
     * student's own seats count as free. Without $allowRepeat, activities they chose
     * through another link of this group type in the course are not available.
     *
     * @return Collection<int, array{course_pk:int, course_name:string, group_pk:?int, group_name:?string, error:?string, selections:Collection<int, EcmStudentSelection>, options:array}>
     */
    public function coursesFor(int $studentPk, int $groupTypePk, ?int $linkId, bool $canUpdate = false, bool $allowRepeat = true): Collection
    {
        $selectionsByCourse = $this->repository->selectionsFor($studentPk, $linkId);

        return $this->repository->studentGroups($studentPk, $groupTypePk)
            ->groupBy('course_pk')
            ->map(function (Collection $groups, $coursePk) use ($studentPk, $groupTypePk, $linkId, $selectionsByCourse, $canUpdate, $allowRepeat) {
                $group = $groups->count() === 1 ? $groups->first() : null;
                $selections = $selectionsByCourse->get($coursePk, collect());
                $canChoose = $group && ($selections->isEmpty() || $canUpdate);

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
                    'selections' => $selections,
                    'options' => $canChoose
                        ? $this->options(
                            (int) $group->group_pk,
                            $linkId,
                            $selections->pluck('id')->all(),
                            blockedIds: $allowRepeat ? [] : $this->repository->previousEcmIds($studentPk, (int) $coursePk, $groupTypePk, $linkId),
                        )
                        : [],
                ];
            })
            ->values();
    }

    /**
     * Active ECMs of the group's type, with seats left in the group in this drive.
     *
     * @param  array<int, int>  $exceptSelectionIds  selections whose seats count as free
     * @param  bool  $ignoreLimits  every option is available (admin); labels still show seats left
     * @param  array<int, int>  $blockedIds  chosen through an earlier link: left out of the options
     * @param  array<int, int>  $previousIds  chosen through an earlier link: only marked (admin)
     * @return array<int, array{id:int, label:string, available:bool}>
     */
    public function options(?int $groupPk, ?int $linkId, array $exceptSelectionIds = [], bool $ignoreLimits = false, array $blockedIds = [], array $previousIds = []): array
    {
        $limits = $groupPk ? $this->repository->limitsForGroup($groupPk) : [];
        $taken = $groupPk ? $this->repository->takenCountsForGroup($groupPk, $linkId, $exceptSelectionIds) : [];

        // Only the ECMs of this group's type are offered.
        $groupTypePk = $this->repository->groupTypeOfGroup($groupPk);

        return $this->repository->activeEcms($groupTypePk)
            // Chosen through an earlier link and the link does not allow it again: not offered at all.
            ->reject(fn ($ecm) => in_array((int) $ecm->id, $blockedIds, true))
            ->map(function ($ecm) use ($limits, $taken, $ignoreLimits, $previousIds) {
            $id = (int) $ecm->id;

            $before = in_array($id, $previousIds, true) ? ', chosen before' : '';

            if (! array_key_exists($id, $limits)) {
                return ['id' => $id, 'label' => "{$ecm->ecm_name} (No limit{$before})", 'available' => true];
            }

            $left = max(0, $limits[$id] - ($taken[$id] ?? 0));

            return [
                'id' => $id,
                'label' => $ecm->ecm_name . ' (' . ($left > 0 ? "{$left} left" : 'Full') . $before . ')',
                'available' => $ignoreLimits || $left > 0,
            ];
        })->values()->all();
    }

    /**
     * A student saves their activities for one course under a link's rules ($link: the
     * linkBySlug row: id, pk, can_update, selection_mode, allow_repeat). With can_update
     * the saved set replaces the old one: activities kept keep their seat, dropped ones
     * free theirs.
     *
     * @param  array<int, int>  $ecmIds
     * @param  ?int  $doneBy  user_credentials.pk of the student's login, for the log
     */
    public function save(int $studentPk, object $link, int $coursePk, array $ecmIds, ?int $doneBy = null): void
    {
        $linkId = (int) $link->id;
        $canUpdate = (bool) $link->can_update;
        $ecmIds = $this->normaliseIds($ecmIds, (string) $link->selection_mode, 'You can select only one activity.');

        $course = $this->coursesFor($studentPk, (int) $link->pk, $linkId)->firstWhere('course_pk', $coursePk)
            ?? throw new DomainException('You are not in an active group of this type in this course.');

        if ($course['error']) {
            throw new DomainException($course['error']);
        }

        if (! $this->allowsRepeat($link)
            && array_intersect($ecmIds, $this->repository->previousEcmIds($studentPk, $coursePk, (int) $link->pk, $linkId))) {
            throw new DomainException('You chose this activity before. Please choose another.');
        }

        $this->guardDuplicate(function () use ($studentPk, $coursePk, $ecmIds, $course, $canUpdate, $linkId, $doneBy) {
            DB::transaction(function () use ($studentPk, $coursePk, $ecmIds, $course, $canUpdate, $linkId, $doneBy) {
                $existing = $this->repository->lockStudentCourse($studentPk, $coursePk, $linkId);

                if ($existing->isNotEmpty() && ! $canUpdate) {
                    throw new DomainException('You have already chosen your activity for this course.');
                }

                $this->replaceSet($existing, $ecmIds, [
                    'student_master_pk' => $studentPk,
                    'course_master_pk' => $coursePk,
                    'group_map_pk' => $course['group_pk'],
                    'choice_link_id' => $linkId,
                ], log: [
                    'action' => $existing->isEmpty() ? self::LOG_CHOSEN : self::LOG_UPDATED,
                    'done_by' => $doneBy,
                ]);
            });
        });
    }

    /**
     * What the admin's Change Activities popup needs for one student + course + link:
     * mode (single / multiple), the activities chosen now, and the options with
     * seats left in the student's group (their own seats count as free). Every option
     * can be picked, full ones too: the administrator is not bound by limits.
     * Null when the student has no selection there.
     *
     * @return array{mode:string, current:array<int,int>, options:array}|null
     */
    public function adminState(int $studentPk, int $coursePk, ?int $linkId): ?array
    {
        $selections = $this->repository->selectionsInCourse($studentPk, $coursePk, $linkId);
        if ($selections->isEmpty()) {
            return null;
        }

        $groupPk = $selections->first()->group_map_pk;

        return [
            'mode' => $this->modeOf($selections, $linkId),
            'current' => $selections->pluck('ecm_master_id')->map(fn ($id) => (int) $id)->values()->all(),
            'options' => $this->options(
                $groupPk,
                $linkId,
                $selections->pluck('id')->all(),
                ignoreLimits: true,
                previousIds: $this->repository->previousEcmIds($studentPk, $coursePk, $this->repository->groupTypeOfGroup($groupPk), $linkId),
            ),
        ];
    }

    /**
     * Admin replaces a student's activities in one course through one link. Follows the
     * link's mode (single: exactly one); the drive's can_update and allow_repeat rules do
     * not bind the administrator, and neither do seat limits: an activity can be
     * assigned even when it is full. It must still be an active ECM of the group's type.
     *
     * @param  array<int, int>  $ecmIds
     */
    public function adminSet(int $studentPk, int $coursePk, ?int $linkId, array $ecmIds, ?int $updatedBy): void
    {
        $this->guardDuplicate(function () use ($studentPk, $coursePk, $linkId, $ecmIds, $updatedBy) {
            DB::transaction(function () use ($studentPk, $coursePk, $linkId, $ecmIds, $updatedBy) {
                $existing = $this->repository->lockStudentCourse($studentPk, $coursePk, $linkId);
                if ($existing->isEmpty()) {
                    throw new DomainException('This OT has no activity saved for this course.');
                }

                $ids = $this->normaliseIds($ecmIds, $this->modeOf($existing, $linkId), 'This OT can have only one activity for this course.');

                $this->replaceSet($existing, $ids, [
                    'student_master_pk' => $studentPk,
                    'course_master_pk' => $coursePk,
                    'group_map_pk' => $existing->sortBy('id')->first()->group_map_pk,
                    'choice_link_id' => $linkId,
                    'updated_by' => $updatedBy,
                ], $updatedBy, checkLimits: false, log: ['action' => self::LOG_CHANGED, 'done_by' => $updatedBy]);
            });
        });
    }

    /**
     * Admin's Assign Activities, students step: who in this course can still be given
     * activities through this link (active, in a group of the link's type, nothing chosen
     * through the link yet).
     *
     * @return Collection<int, object{student_pk:int, student_name:string, ot_code:?string, group_name:string}>
     */
    public function assignCandidates(object $link, int $coursePk): Collection
    {
        $this->assertLinkCourse($link, $coursePk);

        return $this->repository->assignCandidates((int) $link->id, (int) $link->pk, $coursePk);
    }

    /**
     * Admin's Assign Activities, activities step for one student: the link's mode and
     * every active activity of the student's group (limits shown, not enforced;
     * activities chosen through an earlier link are marked).
     *
     * @return array{mode:string, group_name:string, options:array}
     */
    public function assignState(object $link, int $coursePk, int $studentPk): array
    {
        $group = $this->assignableGroup($link, $coursePk, $studentPk);

        return [
            'mode' => (string) $link->selection_mode,
            'group_name' => (string) $group['group_name'],
            'options' => $this->options(
                $group['group_pk'],
                (int) $link->id,
                ignoreLimits: true,
                previousIds: $this->repository->previousEcmIds($studentPk, $coursePk, (int) $link->pk, (int) $link->id),
            ),
        ];
    }

    /**
     * Admin gives activities to a student who has none through this link in this course.
     * Same as a student's own choice, except that limits, can_update and allow_repeat do
     * not apply; the link's mode (single / multiple) does.
     *
     * @param  array<int, int>  $ecmIds
     */
    public function adminAssign(object $link, int $coursePk, int $studentPk, array $ecmIds, ?int $createdBy): void
    {
        $linkId = (int) $link->id;
        $ids = $this->normaliseIds($ecmIds, (string) $link->selection_mode, 'This link allows only one activity per course.');
        $group = $this->assignableGroup($link, $coursePk, $studentPk);

        $this->guardDuplicate(function () use ($studentPk, $coursePk, $linkId, $ids, $group, $createdBy) {
            DB::transaction(function () use ($studentPk, $coursePk, $linkId, $ids, $group, $createdBy) {
                if ($this->repository->lockStudentCourse($studentPk, $coursePk, $linkId)->isNotEmpty()) {
                    throw new DomainException('This OT already has activities through this link. Use Change on the list instead.');
                }

                $this->replaceSet(collect(), $ids, [
                    'student_master_pk' => $studentPk,
                    'course_master_pk' => $coursePk,
                    'group_map_pk' => $group['group_pk'],
                    'choice_link_id' => $linkId,
                    // Marks the rows as the administrator's (no created_by column).
                    'updated_by' => $createdBy,
                ], checkLimits: false, log: ['action' => self::LOG_ASSIGNED, 'done_by' => $createdBy]);
            });
        });
    }

    /**
     * The student's one group of the link's type in this course, for the admin's assign.
     *
     * @return array{group_pk:int, group_name:string}
     */
    private function assignableGroup(object $link, int $coursePk, int $studentPk): array
    {
        $this->assertLinkCourse($link, $coursePk);

        $candidate = $this->repository->assignCandidates((int) $link->id, (int) $link->pk, $coursePk)
            ->firstWhere('student_pk', $studentPk);
        if (! $candidate) {
            throw new DomainException('This OT is not an active OT of this course without activities through this link.');
        }

        $groups = $this->repository->studentGroups($studentPk, (int) $link->pk)->where('course_pk', $coursePk);
        if ($groups->count() !== 1) {
            throw new DomainException('This OT is in more than one group of this type in this course ('
                . $groups->pluck('group_name')->implode(', ') . '). Fix the groups first.');
        }

        return ['group_pk' => (int) $groups->first()->group_pk, 'group_name' => (string) $groups->first()->group_name];
    }

    /** A link set to one course works for that course only. */
    private function assertLinkCourse(object $link, int $coursePk): void
    {
        if ($link->course_pk && (int) $link->course_pk !== $coursePk) {
            throw new DomainException('This choice link is for another course.');
        }
    }

    /** allow_repeat: missing (old rows) counts as on. */
    private function allowsRepeat(object $link): bool
    {
        return ! isset($link->allow_repeat) || (bool) $link->allow_repeat;
    }

    /**
     * Single or multiple for a student's selections: the mode of the link they chose
     * through; for rows saved before links were recorded, multiple only when they
     * already hold more than one.
     */
    private function modeOf(Collection $selections, ?int $linkId): string
    {
        $mode = $this->repository->linkMode($linkId);

        return $mode ?: ($selections->count() > 1 ? EcmChoiceLink::MODE_MULTIPLE : EcmChoiceLink::MODE_SINGLE);
    }

    /**
     * Distinct ids, sorted (limit rows are then locked in one order, so two saves can't
     * deadlock), at least one, and only one in single mode.
     *
     * @param  array<int, int|string>  $ids
     * @return array<int, int>
     */
    private function normaliseIds(array $ids, string $mode, string $singleMessage): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        sort($ids);

        if ($ids === []) {
            throw new DomainException('Please select an activity.');
        }
        if ($mode !== EcmChoiceLink::MODE_MULTIPLE && count($ids) > 1) {
            throw new DomainException($singleMessage);
        }

        return $ids;
    }

    /**
     * Inside a transaction, with $existing locked: makes the student's activities in the
     * course (through $row's link) exactly $ecmIds. Kept rows are untouched (they keep
     * their seat), dropped rows are deleted, new ones are checked (active ECM of the
     * group's type and, when $checkLimits, a seat left) and created from $row.
     * A real change is written to ecm_selection_logs ($log: action, done_by), in the
     * same transaction, so the log and the selections can't disagree.
     *
     * @param  array<int, int>  $ecmIds
     * @param  array{action:string, done_by:?int}|null  $log
     */
    private function replaceSet(Collection $existing, array $ecmIds, array $row, ?int $updatedBy = null, bool $checkLimits = true, ?array $log = null): void
    {
        $current = $existing->pluck('ecm_master_id')->map(fn ($id) => (int) $id)->all();
        $toAdd = array_values(array_diff($ecmIds, $current));
        $toRemove = $existing->reject(fn ($s) => in_array((int) $s->ecm_master_id, $ecmIds, true));

        if ($toAdd === [] && $toRemove->isEmpty()) {
            return; // nothing changed
        }

        foreach ($toAdd as $ecmId) {
            $this->assertSeatAvailable($row['group_map_pk'], $ecmId, $row['choice_link_id'], checkLimit: $checkLimits);
        }

        $this->repository->deleteSelections($toRemove->pluck('id')->all());

        foreach ($toAdd as $ecmId) {
            $this->repository->create($row + ['ecm_master_id' => $ecmId]);
        }

        // The admin's change is recorded on every row of the set.
        if ($updatedBy !== null) {
            $this->repository->touchCourse($row['student_master_pk'], $row['course_master_pk'], $row['choice_link_id'], $updatedBy);
        }

        if ($log !== null) {
            $names = $this->repository->ecmNames(array_merge($current, $ecmIds));
            $list = fn (array $ids) => collect($ids)->map(fn ($id) => $names[$id] ?? "#{$id}")->sort()->implode(', ') ?: null;

            $this->repository->writeLog([
                'student_master_pk' => $row['student_master_pk'],
                'course_master_pk' => $row['course_master_pk'],
                'choice_link_id' => $row['choice_link_id'],
                'action' => $log['action'],
                'activities_before' => $list($current),
                'activities_after' => $list($ecmIds),
                'done_by' => $log['done_by'],
            ]);
        }
    }

    /** Runs $save; a second submit racing the first hits the unique (student, course, activity, link) key. */
    private function guardDuplicate(callable $save): void
    {
        try {
            $save();
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw new DomainException('This choice was already saved. Please reload the page.');
            }
            throw $e;
        }
    }

    /**
     * Must run inside a transaction: the limit row stays locked until commit.
     * With $checkLimit false only the ECM itself is checked (active, of the group's type).
     */
    private function assertSeatAvailable(?int $groupPk, int $ecmId, ?int $linkId, bool $checkLimit = true): void
    {
        if (! $this->repository->isActiveEcm($ecmId, $this->repository->groupTypeOfGroup($groupPk))) {
            throw new DomainException('Please select an active activity.');
        }

        if (! $checkLimit) {
            return; // the administrator is not bound by limits
        }

        $limit = $groupPk ? $this->repository->lockLimit($groupPk, $ecmId) : null;
        if ($limit === null) {
            return; // no limit set: unlimited
        }

        if ($this->repository->countTaken($groupPk, $ecmId, $linkId) >= $limit) {
            throw new DomainException('This activity is full. Please choose another.');
        }
    }
}
