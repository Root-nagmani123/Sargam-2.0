<?php

namespace App\Services\COE;

use App\Models\QuestionPaper;
use App\Models\User;
use App\Support\COE\AnswerKeyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;

/**
 * COE → Question Paper Management → Question Paper / Answer Key View (2026-12-22, tester).
 *
 * The papers a person was ticked for in "Who can see your answer Key", by person, not role:
 * COE-Incharge / UDC / AAO = the Active Signature Master people, Rajbhasha = who holds Rajbhasha's
 * page (AnswerKeyAccess::ticksOf()). Only papers frozen and approved by the Course Coordinator.
 * Super Admin sees every such paper. Papers saved before the choice and descriptive papers are not
 * listed (nobody was ticked for them).
 */
class KeyViewPaperService
{
    /** @return Collection<int, array> */
    public function rows(User $user): Collection
    {
        return $this->scope()
            ->with(['drive:id,drive_name,course_master_pk,academic_session', 'drive.course:pk,course_name', 'faculty:pk,full_name', 'component.component'])
            ->orderByDesc('cc_decided_at')
            ->get()
            ->filter(fn (QuestionPaper $p) => AnswerKeyAccess::onKeyView($p, $user))
            ->values()
            ->map(fn (QuestionPaper $p) => [
                'paper_id' => $p->id,
                'code' => $p->paper_code,
                'name' => $p->displayName(),
                'course' => trim((string) ($p->drive->course->course_name ?? '-')),
                'drive' => trim((string) ($p->drive->drive_name ?? '-')),
                'faculty' => trim((string) ($p->faculty->full_name ?? '-')),
                'approved_at' => $p->cc_decided_at,
                'has_translation' => (bool) $p->translated_file_path,
            ]);
    }

    /**
     * One paper of this user's list.
     *
     * @throws ModelNotFoundException
     */
    public function find(User $user, int $paperId): QuestionPaper
    {
        $paper = $this->scope()->findOrFail($paperId);
        if (! AnswerKeyAccess::onKeyView($paper, $user)) {
            throw (new ModelNotFoundException())->setModel(QuestionPaper::class, [$paperId]);
        }

        return $paper;
    }

    /** Frozen objective papers with the faculty's choice, approved by the CC. */
    private function scope(): Builder
    {
        return QuestionPaper::query()
            ->where('status', QuestionPaper::STATUS_PUBLISHED)
            ->where('cc_status', QuestionPaper::CC_APPROVED)
            ->whereNotNull('answer_key')
            ->whereNotNull('answer_key_viewers');
    }
}
