<?php

namespace App\Services\COE;

use App\Models\ExaminationDriveComponentMap;
use App\Models\ExaminationDriveFacultyMap;
use App\Models\QuestionPaper;
use App\Models\User;
use App\Support\COE\AnswerKeyAccess;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * COE question papers from the administrator's side (Question Paper screen):
 * every paper owed on every drive, where it stands, its files, unfreezing a
 * published paper, and deleting it.
 *
 * The administrator sees the original once the faculty has uploaded it, and
 * the translation only once Rajbhasha has sent it - never Rajbhasha's draft.
 */
class AdminPaperService
{
    /** Status → the admin view's badge key (also its CSS class). */
    private const VIEW = [
        QuestionPaper::STATUS_PENDING_RAJBHASHA => 'pending-rajbhasha',
        QuestionPaper::STATUS_TRANSLATED => 'pending-rajbhasha',
        QuestionPaper::STATUS_SENT_FOR_APPROVAL => 'pending-faculty',   // back with the faculty to verify
        QuestionPaper::STATUS_PUBLISHED => 'published',
    ];

    private const SHOWS_ORIGINAL = [
        QuestionPaper::STATUS_PENDING_RAJBHASHA,
        QuestionPaper::STATUS_TRANSLATED,
        QuestionPaper::STATUS_SENT_FOR_APPROVAL,
        QuestionPaper::STATUS_PUBLISHED,
    ];

    private const SHOWS_TRANSLATION = [
        QuestionPaper::STATUS_SENT_FOR_APPROVAL,
        QuestionPaper::STATUS_PUBLISHED,
    ];

    /** The drive's columns a list row reads (toRow: name, batch, deadline fallbacks). */
    private const DRIVE_COLUMNS = ['id', 'drive_name', 'academic_session', 'start_date', 'created_date'];

    /** Who papers() is listing for (null = no one in particular: every file). */
    private ?User $viewer = null;

    public function __construct(private QuestionPaperStorage $files)
    {
    }

    /**
     * One row per component of each subject mapped on a drive (one paper per component,
     * since 2026-12-07), with its paper if added; a mapped subject without any component
     * yet is one row. Plus any paper whose component or subject has since left its drive,
     * or that has no component (made before 2026-12-07 for a subject without one).
     *
     * @return Collection<int, array{id:int, paper_id:?int, version:int, code:string, name:string, component:string, drive:string,
     *     faculty:string, batch:string, deadline:Carbon, original_file:?string, translated_file:?string, translated_by:?string, status:string}>
     *
     * $viewer (Question Paper Approval (CC), 2026-12-21): a gated paper's files are left out
     * (no View / Print) for whom AnswerKeyAccess::paperOnCoeList() refuses; `locked` says why.
     * Null: every file is listed (as before).
     */
    public function papers(?User $viewer = null): Collection
    {
        $this->viewer = $viewer;

        // Only the columns a row shows (toRow, the code, the subject): the list spans every drive.
        $maps = ExaminationDriveFacultyMap::with([
            'drive:'.implode(',', self::DRIVE_COLUMNS),
            'faculty:pk,full_name',
            'subject:pk,subject_name',
        ])->get(['id', 'examination_drive_id', 'faculty_master_pk', 'subject_master_pk']);
        $components = QuestionPaperService::paperComponents($maps->pluck('examination_drive_id')->unique()->values());
        // A paper's own drive and component are read only for the orphans below (the
        // others take them from their map / component row), so they load only there.
        $all = QuestionPaper::with(['faculty:pk,full_name', 'translator:pk,first_name,last_name'])->get();
        $papers = $all->whereNotNull('examination_drive_component_map_id')
            ->keyBy(fn (QuestionPaper $p) => (int) $p->examination_drive_component_map_id);

        $rows = $maps->flatMap(function (ExaminationDriveFacultyMap $map) use ($components, $papers) {
            $subject = trim($map->subject->subject_name ?? '-');
            $own = $components->get($this->key($map->examination_drive_id, $map->subject_master_pk), collect());
            if ($own->isEmpty()) {
                return [$this->toRow(
                    null, $map->drive, $map->faculty->full_name ?? '-',
                    QuestionPaperService::paperCode((int) $map->examination_drive_id, (int) $map->subject_master_pk, null),
                    $subject, '-', '', $map->drive?->start_date
                )];
            }

            return $own->map(function (ExaminationDriveComponentMap $c) use ($map, $papers, $subject) {
                $paper = $papers->pull((int) $c->id);

                return $this->toRow(
                    $paper,
                    $map->drive,
                    $paper->faculty->full_name ?? $map->faculty->full_name ?? '-',
                    $paper->paper_code ?? QuestionPaperService::paperCode(
                        (int) $map->examination_drive_id, (int) $map->subject_master_pk, (int) $c->component_master_pk
                    ),
                    $subject,
                    QuestionPaperService::componentLabel($c),
                    trim((string) $c->topic),
                    $c->slotStart() ?? $c->exam_date ?? $map->drive?->start_date
                );
            })->all();
        });

        // What is left: papers whose component / subject is no longer on the drive, and
        // papers without a component. Still shown.
        $orphans = (new EloquentCollection($papers->values()->concat($all->whereNull('examination_drive_component_map_id')->values())))
            ->load(['drive:'.implode(',', self::DRIVE_COLUMNS), 'component.component'])
            ->map(fn (QuestionPaper $p) => $this->toRow(
                $p, $p->drive, $p->faculty->full_name ?? '-', $p->paper_code, $p->paper_name,
                $p->componentName() ?? '-', trim((string) $p->component?->topic), null
            ));

        return $rows->concat($orphans)
            ->sortBy(fn (array $r) => $r['deadline']->timestamp)
            ->values()
            ->map(fn (array $r, int $i) => ['id' => $i + 1] + $r);
    }

    /** @throws ModelNotFoundException when the paper has no original the admin may see */
    public function originalFor(int $paperId): QuestionPaper
    {
        return QuestionPaper::whereIn('status', self::SHOWS_ORIGINAL)->whereNotNull('original_file_path')->findOrFail($paperId);
    }

    /** @throws ModelNotFoundException when the paper has no translation the admin may see */
    public function translationFor(int $paperId): QuestionPaper
    {
        return QuestionPaper::whereIn('status', self::SHOWS_TRANSLATION)->whereNotNull('translated_file_path')->findOrFail($paperId);
    }

    /**
     * Unfreeze (Published only): the paper goes back to the faculty's Pending
     * Verification - they can freeze it again (OTP), edit the translation
     * themselves, or edit the original, which sends it back to Rajbhasha.
     * Logged, as the release is undone. $remarks (why, required) is kept on the
     * paper as unfreeze_remarks.
     *
     * @throws ModelNotFoundException
     * @throws ValidationException when it is not published
     */
    public function unfreeze(int $paperId, string $remarks): QuestionPaper
    {
        return DB::transaction(function () use ($paperId, $remarks) {
            $paper = QuestionPaper::lockForUpdate()->findOrFail($paperId);
            if ($paper->status !== QuestionPaper::STATUS_PUBLISHED) {
                throw ValidationException::withMessages(['paper' => 'Only a published question paper can be unfrozen.']);
            }

            Log::info('COE question paper unfrozen', [
                'paper_id' => $paper->id,
                'paper_code' => $paper->paper_code,
                'frozen_at' => $paper->frozen_at?->toDateTimeString(),
                'frozen_by' => $paper->frozen_by,
                'unfrozen_by' => auth()->id(),
                'remarks' => $remarks,
            ]);

            $paper->update([
                'status' => QuestionPaper::STATUS_SENT_FOR_APPROVAL,
                'frozen_at' => null,
                'frozen_by' => null,
                // The faculty may now also edit the translation (QuestionPaperService).
                'unfrozen_at' => now(),
                'unfreeze_remarks' => $remarks,
                // The CC's approval was for the frozen paper; the next freeze asks again.
                'cc_status' => null,
                'cc_remarks' => null,
                'cc_decided_by' => null,
                'cc_decided_at' => null,
            ]);

            return $paper;
        });
    }

    /**
     * Delete: the paper and its files go; the record stays soft-deleted (who
     * owed it, its code and dates). The subject is Pending at Faculty again.
     *
     * @throws ModelNotFoundException
     */
    public function delete(int $paperId): void
    {
        $paths = DB::transaction(function () use ($paperId) {
            $paper = QuestionPaper::lockForUpdate()->findOrFail($paperId);
            $paths = [$paper->original_file_path, $paper->translated_file_path];

            $paper->update(['original_file_path' => null, 'translated_file_path' => null]);
            $paper->delete();

            return $paths;
        });

        foreach ($paths as $path) {
            $this->files->delete($path);
        }
    }

    /** $examDate: the component's exam (else the drive's start), when the paper has no deadline of its own. */
    private function toRow(?QuestionPaper $paper, $drive, string $faculty, string $code, string $name, string $component, string $topic, $examDate): array
    {
        $status = $paper->status ?? null;
        $showsOriginal = $paper && $paper->original_file_path && in_array($status, self::SHOWS_ORIGINAL, true);
        $showsTranslation = $paper && $paper->translated_file_path && in_array($status, self::SHOWS_TRANSLATION, true);
        $hasTranslation = $showsTranslation;
        // Question Paper Approval (CC): a gated paper is shown only to a ticked role, after Freeze + CC approval.
        $locked = null;
        if ($paper && $this->viewer && ! AnswerKeyAccess::paperOnCoeList($paper, $this->viewer)) {
            $locked = match ($paper->ccState()) {
                QuestionPaper::CC_APPROVED => 'Not selected by the faculty for you',
                QuestionPaper::CC_REJECTED => 'Rejected by CC',
                QuestionPaper::CC_PENDING => 'CC approval pending',
                default => 'Visible after Freeze and CC approval',
            };
            $showsOriginal = $showsTranslation = false;
        }

        return [
            'paper_id' => $paper?->id,
            'version' => $paper->version ?? 1,
            'code' => $code,
            'name' => $name,
            'component' => $component,
            'topic' => $topic,
            'drive' => $drive->drive_name ?? '-',
            'faculty' => trim($faculty),
            'batch' => (string) ($drive->academic_session ?? '-'),
            'deadline' => $paper?->deadline ?? $examDate ?? $drive?->start_date ?? Carbon::parse($paper?->created_date ?? $drive?->created_date),
            'original_file' => $showsOriginal ? $paper->original_file_name : null,
            'translated_file' => $showsTranslation ? $paper->translated_file_name : null,
            'translated_by' => $showsTranslation && $paper->translator
                ? trim($paper->translator->first_name.' '.$paper->translator->last_name)
                : null,
            'status' => $status ? self::VIEW[$status] : 'pending-faculty',
            // Unfreeze remarks while the reopened paper is back with the faculty.
            'reopen_remarks' => $paper?->reopenRemarks(),
            // Question Paper Approval (CC): where it stands ("CC approval pending" …), and why this viewer sees no file.
            'cc_note' => $paper?->ccNote(),
            'locked' => $locked,
            // The Translated tab lists it even when this viewer may not open it.
            'has_translation' => $hasTranslation,
        ];
    }

    private function key(int $driveId, int $subjectPk): string
    {
        return $driveId.'-'.$subjectPk;
    }
}
