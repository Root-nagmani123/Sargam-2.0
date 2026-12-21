<?php

namespace App\Services\COE;

use App\Models\QuestionPaper;
use App\Models\User;
use App\Support\COE\AnswerKeyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Question Paper Approval (CC), 2026-12-21. An objective paper whose faculty ticked "Who can see
 * your answer Key" goes, once frozen, to the Course Coordinator of its drive's course
 * (QuestionPaper::needsCc(), cc_status pending). The CC views the paper and its key and
 * approves (the ticked users then see both, AnswerKeyAccess) or rejects with remarks (they never
 * do, until COE unfreezes it and the faculty freezes it again, which asks the CC again).
 *
 * A CC sees only the papers of the courses they coordinate (CourseCoordinatorService); Super Admin
 * sees every one but only a CC decides.
 */
class CcPaperService
{
    public const STATE_LABELS = [
        QuestionPaper::CC_PENDING => 'Pending',
        QuestionPaper::CC_APPROVED => 'Approved',
        QuestionPaper::CC_REJECTED => 'Rejected',
    ];

    public function __construct(private CourseCoordinatorService $coordinators)
    {
    }

    /**
     * The frozen papers waiting on (or decided by) this user as CC, newest first.
     *
     * @return Collection<int, array>
     */
    public function rows(User $user): Collection
    {
        return $this->scope($user)
            ->with(['drive:id,drive_name,course_master_pk,academic_session', 'drive.course:pk,course_name', 'faculty:pk,full_name', 'component.component'])
            ->orderByDesc('frozen_at')
            ->get()
            ->filter(fn (QuestionPaper $p) => $p->needsCc())
            ->values()
            ->map(fn (QuestionPaper $p, int $i) => [
                'id' => $i + 1,
                'paper_id' => $p->id,
                'code' => $p->paper_code,
                'name' => $p->displayName(),
                'course' => trim((string) ($p->drive->course->course_name ?? '-')),
                'drive' => trim((string) ($p->drive->drive_name ?? '-')),
                'faculty' => trim((string) ($p->faculty->full_name ?? '-')),
                'viewers' => AnswerKeyAccess::labels($p),
                'frozen_at' => $p->frozen_at,
                'has_translation' => (bool) $p->translated_file_path,
                'state' => $p->ccState(),
                'remarks' => $p->cc_remarks,
                'decided_at' => $p->cc_decided_at,
                'can_decide' => $p->ccState() === QuestionPaper::CC_PENDING && $this->decides($user, $p),
            ]);
    }

    /**
     * One of this user's papers (as rows()).
     *
     * @throws ModelNotFoundException
     */
    public function find(User $user, int $paperId): QuestionPaper
    {
        $paper = $this->scope($user)->findOrFail($paperId);
        if (! $paper->needsCc()) {
            throw (new ModelNotFoundException())->setModel(QuestionPaper::class, [$paperId]);
        }

        return $paper;
    }

    /**
     * Approve (Pending only, by the course's CC): the ticked users may now see the paper and its key.
     *
     * @throws ModelNotFoundException
     * @throws ValidationException when it is not pending (any more)
     */
    public function approve(User $user, int $paperId): QuestionPaper
    {
        return $this->decide($user, $paperId, QuestionPaper::CC_APPROVED, null);
    }

    /**
     * Reject (Pending only, remarks required): the ticked users do not see it.
     *
     * @throws ModelNotFoundException
     * @throws ValidationException
     */
    public function reject(User $user, int $paperId, string $remarks): QuestionPaper
    {
        return $this->decide($user, $paperId, QuestionPaper::CC_REJECTED, $remarks);
    }

    /** Only the course's own Course Coordinator approves or rejects (not Super Admin). */
    public function decides(User $user, QuestionPaper $paper): bool
    {
        $coursePk = (int) ($paper->drive->course_master_pk ?? 0);

        return $coursePk > 0 && in_array($coursePk, $this->coordinators->coursePksFor($user), true);
    }

    private function decide(User $user, int $paperId, string $state, ?string $remarks): QuestionPaper
    {
        $paper = $this->find($user, $paperId);
        if (! $this->decides($user, $paper)) {
            throw ValidationException::withMessages(['paper' => 'Only the Course Coordinator of this course can approve or reject this paper.']);
        }

        return DB::transaction(function () use ($user, $paper, $state, $remarks) {
            $locked = QuestionPaper::lockForUpdate()->findOrFail($paper->id);
            if ($locked->ccState() !== QuestionPaper::CC_PENDING) {
                throw ValidationException::withMessages(['paper' => 'This question paper is no longer waiting for your approval. Refresh the page.']);
            }

            $locked->update([
                'cc_status' => $state,
                'cc_remarks' => $remarks,
                'cc_decided_by' => $user->getAuthIdentifier(),
                'cc_decided_at' => now(),
            ]);

            return $locked;
        });
    }

    /** Frozen objective papers with a choice of viewers, of the courses this user coordinates (Super Admin: all). */
    private function scope(User $user): Builder
    {
        $query = QuestionPaper::query()
            ->where('status', QuestionPaper::STATUS_PUBLISHED)
            ->whereNotNull('answer_key')
            ->whereNotNull('answer_key_viewers');

        if ($user->hasRole('Super Admin') || $user->hasRole('SuperAdmin')) {
            return $query;
        }
        $courses = $this->coordinators->coursePksFor($user);

        return $query->whereHas('drive', fn (Builder $q) => $q->whereIn('course_master_pk', $courses ?: [0]));
    }
}
