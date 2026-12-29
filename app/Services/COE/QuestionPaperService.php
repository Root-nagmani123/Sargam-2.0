<?php

namespace App\Services\COE;

use App\Models\ExaminationDrive;
use App\Models\ExaminationDriveComponentMap;
use App\Models\ExaminationDriveFacultyMap;
use App\Models\FacultyMaster;
use App\Models\QuestionPaper;
use App\Support\COE\AnswerKey;
use App\Support\COE\AnswerKeyAccess;
use App\Support\COE\PaperHtmlSanitizer;
use App\Support\COE\PaperSets;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * COE question papers from the faculty's side: which papers they owe, writing
 * the original paper in the editor (V1, straight to Rajbhasha - no freeze),
 * editing it (V2, V3...) while it waits on Rajbhasha, and - once the translation
 * is sent back - verifying it and freezing it with an OTP to publish, editing
 * the translation itself (it stays with them, to freeze), or editing the original
 * again, which sends it back to Rajbhasha to translate the change. The same holds
 * once COE unfreezes a published paper.
 *
 * A faculty owes one paper per COMPONENT of each subject mapped to them on an
 * examination drive (examination_drive_faculty_maps → that subject's
 * examination_drive_component_maps rows; since 2026-12-07, was one per subject). The
 * list id is the component row's id. The question_papers row only exists once they add
 * it; until then the component is Pending at Faculty. A mapped subject without any
 * component yet shows one row with no actions (id "s<faculty map id>", never a route).
 */
class QuestionPaperService
{
    /**
     * Status → the faculty view's badge key (also its CSS class). The faculty
     * does not see Rajbhasha's own draft; a translation sent back to them uses
     * the blue "your move" badge.
     */
    private const FACULTY_VIEW = [
        QuestionPaper::STATUS_PENDING_RAJBHASHA => 'pending-rajbhasha',
        QuestionPaper::STATUS_TRANSLATED => 'pending-rajbhasha',
        QuestionPaper::STATUS_SENT_FOR_APPROVAL => 'translated',
        QuestionPaper::STATUS_PUBLISHED => 'published',
    ];

    /** Not added yet, and the drive still waits on the Course Coordinator's approval. */
    public const STATUS_PENDING_CC = 'pending-cc';

    /** Badge key → label, in the faculty view's order (also the Status filter). */
    public const FACULTY_STATUS_LABELS = [
        self::STATUS_PENDING_CC => 'Pending CC Approval',
        'pending-faculty' => 'Pending at Faculty',
        'pending-rajbhasha' => 'Pending at Rajbhasha',
        'translated' => 'Pending Verification',
        'published' => 'Published',
    ];

    /**
     * Freeze moves a paper on from these, with the OTP: status => status after.
     * Only a translation the faculty has verified - an upload needs no freeze.
     */
    private const FREEZE_TO = [
        QuestionPaper::STATUS_SENT_FOR_APPROVAL => QuestionPaper::STATUS_PUBLISHED,
    ];

    /**
     * "Edit Original Paper": while it waits on Rajbhasha, and while the faculty
     * verifies the translation (before the freeze) - an edit then sends it back
     * to Rajbhasha to translate again. Not while Rajbhasha is translating it,
     * nor once it is published.
     */
    private const EDITABLE = [
        QuestionPaper::STATUS_PENDING_RAJBHASHA,
        QuestionPaper::STATUS_SENT_FOR_APPROVAL,
    ];

    private const LOCKED_MESSAGE = 'Rajbhasha is translating this question paper. You can edit it again once the translation is sent to you for verification.';

    private const PUBLISHED_MESSAGE = 'This question paper is published, so it can no longer be changed.';

    public const TRANSLATION_LOCKED_MESSAGE = 'The translated paper can be edited only while it is Pending Verification with you.';

    public const SEND_BACK_LOCKED_MESSAGE = 'The paper can be sent to Rajbhasha only while it is Pending Verification with you.';

    public const ALREADY_ADDED_MESSAGE = 'This question paper has already been added.';

    public const TAKE_BACK_LOCKED_MESSAGE = 'You can translate this paper yourself only while it is Pending at Rajbhasha and Rajbhasha has not started the translation.';

    private const SELF_TRANSLATION_MISSING_MESSAGE = 'Translate the paper before freezing it.';

    private const DRIVE_NOT_APPROVED_MESSAGE = 'The Course Coordinator has not approved this examination drive yet. You can upload the question paper once it is approved.';

    private const NO_COMPONENT_MESSAGE = 'No component is set up for this subject yet. Question papers are written per component.';

    /** Source of the Director Assessment's system row (ExaminationDriveComponentMap::DIRECTOR_SOURCE): it takes no paper. */
    private const DIRECTOR_SOURCE = 'Training Section';

    public function __construct(
        private PaperHtmlSanitizer $sanitizer,
        private FreezeOtpService $otp,
        private QuestionPaperStorage $files,
        private RajbhashaPaperService $translations,
        private PaperSets $sets,
        private AnswerKey $keys,
        private QuestionPaperDrafts $drafts,
    ) {
    }

    /**
     * faculty_master.pk of the logged-in user, or null when they are not faculty.
     *
     * Question papers are confidential: get_auth_faculty_master_pk() also treats a
     * bare user_id as a faculty pk, which a non-faculty account can collide with.
     */
    public function currentFacultyPk(): ?int
    {
        return is_faculty_portal_user() ? get_auth_faculty_master_pk() : null;
    }

    /**
     * The faculty's papers, one per component of each subject mapped to them, shaped for
     * the My Question Paper views.
     *
     * Max marks and exam date are the component's; duration is not stored, so it shows "-".
     * `id` is the component row's id (kept when the components are saved again), or
     * "s<faculty map id>" for a subject with no component yet (no actions).
     *
     * @return Collection<int, array{id:int|string, code:string, name:string, component:string, drive:string, examination:string,
     *     course:string, course_short:string, term:string, batch:string, max_marks:string, duration:string, exam_date:Carbon,
     *     original_file:?string, translated_file:?string, translated_by:?string, comments:?string,
     *     version:int, status:string, drive_approved:bool, editable:bool, translation_editable:bool}>
     */
    public function papersForFaculty(int $facultyPk): Collection
    {
        return $this->facultyEntries($facultyPk)->pluck('row')->values();
    }

    /**
     * One of the faculty's papers by its list id (a component row id), with its QuestionPaper
     * (null until added): ['row' => papersForFaculty()'s row, 'paper' => ?QuestionPaper], or null
     * when it is not theirs. Built from the same list, so the rules are papersForFaculty()'s. Look
     * it up once per action and hand it to the methods below (their $found), so the list is not
     * built again for each.
     *
     * @return array{row: array, paper: ?QuestionPaper}|null
     */
    public function lookup(int $facultyPk, int $paperId): ?array
    {
        return $this->facultyEntries($facultyPk)->first(fn (array $entry) => $entry['row']['id'] === $paperId);
    }

    /**
     * papersForFaculty()'s rows, each with the QuestionPaper behind it.
     *
     * @return Collection<int, array{row: array, paper: ?QuestionPaper}>
     */
    private function facultyEntries(int $facultyPk): Collection
    {
        // TODO: list frozen drives only, once COE freeze is saved on the drive.
        // Only the columns toRow() reads; the drive keeps course_master_pk / term_master_pk,
        // or its course and term would load as null.
        $maps = ExaminationDriveFacultyMap::with([
            'drive:id,drive_name,cc_status,academic_session,start_date,created_date,course_master_pk,term_master_pk',
            'drive.course:pk,course_name,couse_short_name',
            'drive.term:pk,term_name',
            'subject:pk,subject_name',
        ])
            ->where('faculty_master_pk', $facultyPk)
            ->get();
        $driveIds = $maps->pluck('examination_drive_id')->unique()->values();
        $components = self::paperComponents($driveIds);

        $added = QuestionPaper::with('translator')
            ->whereIn('examination_drive_id', $driveIds)
            ->where('faculty_master_pk', $facultyPk)
            ->whereNotNull('examination_drive_component_map_id')
            ->get()
            ->keyBy(fn (QuestionPaper $qp) => (int) $qp->examination_drive_component_map_id);

        return $maps
            ->flatMap(function (ExaminationDriveFacultyMap $map) use ($components, $added) {
                $own = $components->get(self::key($map->examination_drive_id, $map->subject_master_pk), collect());

                return $own->isEmpty()
                    ? [['row' => $this->toRow($map, null, null), 'paper' => null]]
                    : $own->map(function (ExaminationDriveComponentMap $c) use ($map, $added) {
                        $paper = $added->get((int) $c->id);

                        return ['row' => $this->toRow($map, $c, $paper), 'paper' => $paper];
                    })->all();
            })
            ->values();
    }

    /**
     * The components of these drives that take a question paper (every component, not the
     * Director Assessment's system row), first saved first, grouped by drive + subject (key()).
     *
     * @return Collection<string, Collection<int, ExaminationDriveComponentMap>>
     */
    public static function paperComponents(Collection $driveIds): Collection
    {
        if ($driveIds->isEmpty()) {
            return collect();
        }

        return ExaminationDriveComponentMap::with('component')
            ->whereIn('examination_drive_id', $driveIds->all())
            // Old rows without a subject (seen on drive 3 of the dev data) belong to no subject's paper.
            ->whereNotNull('subject_master_pk')
            ->where(fn ($q) => $q->whereNull('source')->orWhere('source', '<>', self::DIRECTOR_SOURCE))
            ->orderBy('id')
            ->get()
            ->groupBy(fn (ExaminationDriveComponentMap $c) => self::key($c->examination_drive_id, $c->subject_master_pk));
    }

    /** "QP-55-023-04" for a component's paper (drive, subject, component master); "QP-55-023" for a subject without one. */
    public static function paperCode(int $driveId, int $subjectPk, ?int $componentPk): string
    {
        return $componentPk === null
            ? sprintf('QP-%d-%03d', $driveId, $subjectPk)
            : sprintf('QP-%d-%03d-%02d', $driveId, $subjectPk, $componentPk);
    }

    /** "Written" — the component's name, or "-". */
    public static function componentLabel(?ExaminationDriveComponentMap $component): string
    {
        $name = trim((string) ($component?->component?->component_name ?? ''));

        return $name !== '' ? $name : '-';
    }

    /** "50" / "12.5" — a component's max marks, or "-". */
    public static function marksLabel($marks): string
    {
        if ($marks === null || $marks === '') {
            return '-';
        }

        return rtrim(rtrim(number_format((float) $marks, 2, '.', ''), '0'), '.');
    }

    /** One of the faculty's papers by its list id (a component row id), or null when it is not theirs. */
    public function findForFaculty(int $facultyPk, int $paperId): ?array
    {
        return $this->lookup($facultyPk, $paperId)['row'] ?? null;
    }

    /**
     * The faculty's own added paper, for viewing its original file.
     *
     * @throws ModelNotFoundException when the paper is not theirs or has no file yet
     */
    public function originalPaperFor(int $facultyPk, int $paperId): QuestionPaper
    {
        $paper = $this->ownPaper($facultyPk, $paperId);
        if (! $paper->original_file_path) {
            throw (new ModelNotFoundException())->setModel(QuestionPaper::class, [$paper->id]);
        }

        return $paper;
    }

    /**
     * The faculty's own paper, for viewing its translation - only once
     * Rajbhasha has sent it to them (not while it is still Rajbhasha's draft).
     *
     * @throws ModelNotFoundException when the paper is not theirs or the translation is not theirs to see yet
     */
    public function translatedPaperFor(int $facultyPk, int $paperId): QuestionPaper
    {
        $paper = $this->ownPaper($facultyPk, $paperId);
        if (! $this->showsTranslation($paper)) {
            throw (new ModelNotFoundException())->setModel(QuestionPaper::class, [$paper->id]);
        }

        return $paper;
    }

    /** "+91 ******3274" — the number the freeze OTP goes to. */
    public function otpPhoneMasked(int $facultyPk): string
    {
        return FreezeOtpService::mask(FacultyMaster::where('pk', $facultyPk)->value('mobile_no'));
    }

    /**
     * Store the faculty's original paper - written in the editor (from a template
     * or from scratch), kept as an .html file. The first one is V1 and goes
     * straight to Rajbhasha (no freeze); "Edit Original Paper" while it is still
     * Pending at Rajbhasha replaces it as the next version.
     *
     * $sets / $setHtml: the paper's sets (PaperSets::normalize(); none = a single paper) and,
     * for different questions in each set, Sets B, C … ($html is Set A). $answerKey: the posted
     * answer key, required on an objective component (AnswerKey::normalize()), dropped otherwise.
     * $keyViewers: "Who can see your answer Key" (AnswerKeyAccess::VIEWERS keys), kept with the key.
     * $selfTranslate: Create & Self-Translate, a new paper only: V1 stays with the faculty, who
     * writes the translation next; Rajbhasha never gets it.
     *
     * @throws ModelNotFoundException when the paper is not this faculty's
     * @throws ValidationException when it cannot be edited now, the paper is blank, or the key is incomplete
     */
    public function saveOriginalPaper(int $facultyPk, int $paperId, string $html, ?array $sets = null, array $setHtml = [], ?array $answerKey = null, $keyViewers = null, bool $selfTranslate = false): QuestionPaper
    {
        $found = $this->lookup($facultyPk, $paperId);
        if ($found === null) {
            throw (new ModelNotFoundException())->setModel(ExaminationDriveComponentMap::class, [$paperId]);
        }
        $row = $found['row'];
        if (! $row['editable']) {
            throw ValidationException::withMessages(['paper' => $this->lockedMessage($row)]);
        }
        if ($selfTranslate && $row['status'] !== QuestionPaper::STATUS_PENDING_FACULTY) {
            throw ValidationException::withMessages(['paper' => self::ALREADY_ADDED_MESSAGE]);
        }

        [$clean, $sets] = $this->paperWithSets($html, $sets, $setHtml);
        $key = $row['objective'] ? $this->keys->normalize($answerKey, $clean, $sets) : null;
        // "Who can see your answer Key" (AnswerKeyAccess): the ticks, with the key only.
        $viewers = $key ? AnswerKeyAccess::normalize($keyViewers) : null;
        $contents = $this->sanitizer->toDocument($row['name'], $clean);

        return $row['status'] === QuestionPaper::STATUS_PENDING_FACULTY
            ? $this->addFirstVersion($facultyPk, $paperId, $row, $contents, $sets, $key, $viewers, $selfTranslate)
            : $this->addNextVersion($this->ownPaper($facultyPk, $paperId, $found), $contents, true, $sets, $key, $viewers);
    }

    /**
     * The paper to store, cleaned, and its sets: a single paper and a shuffled one store
     * $html (the master); different questions in each set store every set in one paper.
     *
     * @return array{0: string, 1: array|null}
     *
     * @throws ValidationException when the paper, or a set, is blank, or the sets do not fit it
     */
    private function paperWithSets(string $html, ?array $sets, array $setHtml): array
    {
        $clean = $this->sanitizer->clean($html);
        if ($this->sanitizer->isBlank($clean)) {
            throw ValidationException::withMessages(['paper_html' => $sets ? 'Write Set A before uploading the paper.' : 'Write the question paper before uploading it.']);
        }

        $sets = $this->sets->normalize($sets, $clean);
        if (($sets['mode'] ?? null) !== PaperSets::INDEPENDENT) {
            return [$clean, $sets];
        }

        $all = [$clean];
        for ($k = 1; $k < $sets['count']; $k++) {
            $set = $this->sanitizer->clean((string) ($setHtml[$k - 1] ?? ''));
            if ($this->sanitizer->isBlank($set)) {
                throw ValidationException::withMessages(['set_html' => 'Write Set '.PaperSets::letter($k).' before uploading the paper.']);
            }
            $all[] = $set;
        }

        return [$this->sets->combine($all), $sets];
    }

    /**
     * The paper's sets for the editor: the settings and, for different questions in each
     * set, each set's own paper (Set A first). Null for a single paper.
     *
     * @return array{sets: array, html: list<string>|null}|null
     */
    public function editorSetsFor(?QuestionPaper $paper, ?string $editorHtml): ?array
    {
        $sets = $paper?->sets();
        if ($sets === null || $editorHtml === null) {
            return null;
        }
        if ($sets['mode'] !== PaperSets::INDEPENDENT) {
            return ['sets' => $sets, 'html' => null];
        }
        $html = $this->sets->split($editorHtml);

        // A paper whose set bands were lost opens as one paper.
        return $html === null ? null : ['sets' => $sets, 'html' => $html];
    }

    /** Why a paper cannot be added or edited now, for one of papersForFaculty()'s rows. */
    public function lockedMessage(array $row): string
    {
        if (! $row['drive_approved']) {
            return self::DRIVE_NOT_APPROVED_MESSAGE;
        }
        if (! $row['has_component']) {
            return self::NO_COMPONENT_MESSAGE;
        }

        return $row['status'] === 'published' ? self::PUBLISHED_MESSAGE : self::LOCKED_MESSAGE;
    }

    /**
     * The paper written in the editor, cleaned again, to start "Edit Original
     * Paper" from - or null when it has none (not added yet, or an older .docx upload).
     */
    public function editorHtmlFor(int $facultyPk, int $paperId, ?array $found = null): ?string
    {
        $found ??= $this->lookup($facultyPk, $paperId);
        $row = $found['row'] ?? null;
        if ($row === null || in_array($row['status'], [QuestionPaper::STATUS_PENDING_FACULTY, self::STATUS_PENDING_CC], true)) {
            return null;
        }

        $paper = $this->ownPaper($facultyPk, $paperId, $found);
        if (! str_ends_with(strtolower((string) $paper->original_file_name), '.html')) {
            return null;
        }
        $document = $this->files->contents($paper->original_file_path);

        return $document === null ? null : $this->sanitizer->fromDocument($document);
    }

    /**
     * "Edit Translated Paper" on a paper Pending Verification: the translation, cleaned
     * again, to start the editor from. A self-translated paper not translated yet starts from
     * its original, as Rajbhasha's editor does.
     *
     * @throws ModelNotFoundException when the paper is not this faculty's
     * @throws ValidationException when its translation cannot be edited now
     */
    public function translationHtmlFor(int $facultyPk, int $paperId, ?array $found = null): string
    {
        $paper = $this->ownPaper($facultyPk, $paperId, $found);
        if (! $this->translationEditable($paper)) {
            throw ValidationException::withMessages(['paper' => self::TRANSLATION_LOCKED_MESSAGE]);
        }

        $document = $this->files->contents($paper->awaitsSelfTranslation() ? $paper->original_file_path : $paper->translated_file_path);
        if ($document === null) {
            throw (new ModelNotFoundException())->setModel(QuestionPaper::class, [$paper->id]);
        }

        return $this->sanitizer->fromDocument($document);
    }

    /**
     * Upload Paper on Edit Translated Paper: replaces the translation; the paper
     * stays Pending Verification for the faculty to freeze. Rajbhasha remains
     * the translator of record - the edit is in the logs. On a self-translated paper the
     * first translation makes the faculty its translator.
     *
     * @throws ModelNotFoundException when the paper is not this faculty's
     * @throws ValidationException when its translation cannot be edited now, or it is blank
     */
    public function saveTranslatedPaper(int $facultyPk, int $paperId, string $html, array $setHtml = []): QuestionPaper
    {
        $paper = $this->ownPaper($facultyPk, $paperId);
        if (! $this->translationEditable($paper)) {
            throw ValidationException::withMessages(['paper' => self::TRANSLATION_LOCKED_MESSAGE]);
        }

        return $this->translations->replaceTranslation($paper, $html,
            fn (QuestionPaper $p) => $this->translationEditable($p), self::TRANSLATION_LOCKED_MESSAGE,
            $paper->awaitsSelfTranslation() ? ['translated_by' => auth()->id(), 'translated_at' => now()] : [], $setHtml);
    }

    /**
     * "Edit & Self-Translate" on a paper Pending Verification (Rajbhasha's translation is back, or
     * COE unfroze it): the faculty edits the original themselves. It becomes the next version but
     * stays with the faculty (Pending Verification, translation kept, `translated_by` unchanged),
     * and Rajbhasha is not sent it or told: the faculty updates the translation themselves (Edit
     * Translated Paper) and freezes it. "Edit Original Paper" still sends it back to Rajbhasha.
     *
     * @throws ModelNotFoundException when the paper is not this faculty's
     * @throws ValidationException when it is not Pending Verification with an editor translation, or blank
     */
    public function saveOriginalSelf(int $facultyPk, int $paperId, string $html, ?array $sets = null, array $setHtml = [], ?array $answerKey = null, $keyViewers = null): QuestionPaper
    {
        $found = $this->lookup($facultyPk, $paperId);
        if ($found === null) {
            throw (new ModelNotFoundException())->setModel(ExaminationDriveComponentMap::class, [$paperId]);
        }
        $paper = $this->ownPaper($facultyPk, $paperId, $found);
        if (! $this->translationEditable($paper)) {
            throw ValidationException::withMessages(['paper' => self::TRANSLATION_LOCKED_MESSAGE]);
        }

        [$clean, $sets] = $this->paperWithSets($html, $sets, $setHtml);
        $key = $found['row']['objective'] ? $this->keys->normalize($answerKey, $clean, $sets) : null;
        $viewers = $key ? AnswerKeyAccess::normalize($keyViewers) : null;

        return $this->addNextVersion($paper, $this->sanitizer->toDocument($found['row']['name'], $clean), false, $sets, $key, $viewers);
    }

    /**
     * "Send to Rajbhasha" on a paper Pending Verification (Rajbhasha's translation is back, or COE
     * reopened it): the same version goes back to Rajbhasha to translate again, as often as the
     * faculty wants. Their translation stays on the paper (Rajbhasha's editor starts from it); the
     * faculty's remarks, if any, become the paper's comments. The caller rings Rajbhasha's bell.
     *
     * @throws ModelNotFoundException when the paper is not this faculty's
     * @throws ValidationException when it is not Pending Verification
     */
    public function sendBackToRajbhasha(int $facultyPk, int $paperId, ?string $remarks): QuestionPaper
    {
        $paper = $this->ownPaper($facultyPk, $paperId);
        $remarks = trim((string) $remarks);

        return DB::transaction(function () use ($paper, $remarks) {
            $locked = QuestionPaper::lockForUpdate()->findOrFail($paper->id);
            if ($locked->status !== QuestionPaper::STATUS_SENT_FOR_APPROVAL) {
                throw ValidationException::withMessages(['paper' => self::SEND_BACK_LOCKED_MESSAGE]);
            }
            $locked->update([
                'status' => QuestionPaper::STATUS_PENDING_RAJBHASHA,
                'sent_for_approval_at' => null,
                'sent_for_approval_by' => null,
                // Back in the usual flow (after a reopen): the translation is Rajbhasha's again.
                'unfrozen_at' => null,
                'comments' => $remarks === '' ? null : $remarks,
            ]);

            return $locked;
        });
    }

    /**
     * "Self-Translate" on a paper Pending at Rajbhasha (2026-12-29): the faculty takes it back to
     * translate it themselves. Same version, original, sets and answer key; from here it is a
     * self-translated paper (QuestionPaper::isSelfTranslated()), so it leaves Rajbhasha's list.
     *
     * @throws ModelNotFoundException when the paper is not this faculty's
     * @throws ValidationException when it is not with Rajbhasha, or they have started on it
     */
    public function takeBackToTranslate(int $facultyPk, int $paperId): QuestionPaper
    {
        $paper = $this->ownPaper($facultyPk, $paperId);

        return DB::transaction(function () use ($paper) {
            $locked = QuestionPaper::lockForUpdate()->findOrFail($paper->id);
            if (! $this->takeable($locked)) {
                throw ValidationException::withMessages(['paper' => self::TAKE_BACK_LOCKED_MESSAGE]);
            }
            $locked->update([
                'status' => QuestionPaper::STATUS_SENT_FOR_APPROVAL,
                // Without a date: the mark of a self-translated paper.
                'sent_for_approval_at' => null,
                'sent_for_approval_by' => auth()->id(),
                'comments' => null,   // remarks for Rajbhasha, if any
            ]);

            return $locked;
        });
    }

    /** Self-Translate: with Rajbhasha, who has neither a translation nor a draft of one, and written in the editor. */
    private function takeable(?QuestionPaper $paper): bool
    {
        return $paper !== null
            && $paper->status === QuestionPaper::STATUS_PENDING_RAJBHASHA
            && ! $paper->translated_file_path
            && str_ends_with(strtolower((string) $paper->original_file_name), '.html')
            && ! $this->drafts->hasTranslationDraft($paper);
    }

    /**
     * Update Access (Question Paper Approval (CC), 2026-12-21): on a published objective paper the
     * faculty changes "Who can see your answer Key" and it goes to the Course Coordinator again.
     * Until the CC approves, nobody ticked sees the paper or its key (cc_status pending). At least
     * one group must be ticked. The caller rings the CC's bell.
     *
     * @param  mixed  $viewers  the posted ticks (AnswerKeyAccess::normalize())
     *
     * @throws ModelNotFoundException when the paper is not this faculty's
     * @throws ValidationException when it is not a published paper with an answer key, or nobody is ticked
     */
    public function updateAccess(int $facultyPk, int $paperId, $viewers): QuestionPaper
    {
        $paper = $this->ownPaper($facultyPk, $paperId);
        $viewers = AnswerKeyAccess::normalize($viewers);
        if ($viewers === []) {
            throw ValidationException::withMessages(['key_viewers' => 'Tick at least one user who can see the question paper and answer key.']);
        }

        return DB::transaction(function () use ($paper, $viewers) {
            $locked = QuestionPaper::lockForUpdate()->findOrFail($paper->id);
            if ($locked->status !== QuestionPaper::STATUS_PUBLISHED || ! $locked->answerKey()) {
                throw ValidationException::withMessages(['paper' => 'Access can be updated only on a published question paper with an answer key.']);
            }
            $locked->update([
                'answer_key_viewers' => $viewers,
                'cc_status' => QuestionPaper::CC_PENDING,
                'cc_remarks' => null,
                'cc_decided_by' => null,
                'cc_decided_at' => null,
            ]);

            return $locked;
        });
    }

    /** Whether "Edit & Self-Translate" is open on the faculty's paper (as Edit Translated Paper). */
    public function selfEditable(int $facultyPk, int $paperId, ?array $found = null): bool
    {
        return $this->translationEditable($this->paperFor($facultyPk, $paperId, $found));
    }

    private function addFirstVersion(int $facultyPk, int $paperId, array $row, string $contents, ?array $sets = null, ?array $key = null, ?array $viewers = null, bool $selfTranslate = false): QuestionPaper
    {
        $component = ExaminationDriveComponentMap::findOrFail($paperId);
        $path = $this->files->store($component->examination_drive_id, $row['code'].'_v1', 'html', null, $contents);

        try {
            return DB::transaction(function () use ($component, $facultyPk, $row, $path, $sets, $key, $viewers, $selfTranslate) {
                // A row the admin soft-deleted is reused (one paper per component),
                // starting over: nothing of the deleted paper's progress carries across.
                $paper = QuestionPaper::withTrashed()->firstOrNew([
                    'examination_drive_component_map_id' => $component->id,
                ]);
                if ($paper->exists && ! $paper->trashed()) {
                    throw ValidationException::withMessages(['paper' => self::ALREADY_ADDED_MESSAGE]);
                }

                $paper->fill([
                    'examination_drive_id' => $component->examination_drive_id,
                    'subject_master_pk' => $component->subject_master_pk,
                    // The subject's faculty on the drive: the one writing it (findForFaculty()).
                    'faculty_master_pk' => $facultyPk,
                    'paper_code' => $row['code'],
                    'paper_name' => $row['name'],
                    'deadline' => $row['exam_date'],
                    'original_file_path' => $path,
                    'original_file_name' => $row['code'].'_v1.html',
                    'version' => 1,
                    'paper_sets' => $sets,
                    'answer_key' => $key,
                    'answer_key_viewers' => $viewers,
                    'original_uploaded_at' => now(),
                    // Create & Self-Translate: with the faculty, never sent (isSelfTranslated()).
                    'status' => $selfTranslate ? QuestionPaper::STATUS_SENT_FOR_APPROVAL : QuestionPaper::STATUS_PENDING_RAJBHASHA,
                    'comments' => null,
                    'frozen_at' => null,
                    'frozen_by' => null,
                    'unfrozen_at' => null,
                    'translated_file_path' => null,
                    'translated_file_name' => null,
                    'translated_by' => null,
                    'translated_at' => null,
                    'sent_for_approval_at' => null,
                    // Without a date: the mark of a self-translated paper (isSelfTranslated()).
                    'sent_for_approval_by' => $selfTranslate ? auth()->id() : null,
                    'created_by' => auth()->id(),
                    'deleted_at' => null,
                ])->save();

                return $paper;
            });
        } catch (\Throwable $e) {
            $this->files->delete($path);
            throw $e;
        }
    }

    /**
     * Edit: the new paper becomes the next version, still Pending at Rajbhasha.
     * With $toRajbhasha false (Edit & Self-Translate) it stays Pending Verification with
     * the faculty instead. The previous version's file is removed once the new one is recorded.
     */
    private function addNextVersion(QuestionPaper $paper, string $contents, bool $toRajbhasha = true, ?array $sets = null, ?array $key = null, ?array $viewers = null): QuestionPaper
    {
        // $paper is the faculty's own (ownPaper()); its state is checked again on the locked row below.
        $version = (int) $paper->version + 1;
        $path = $this->files->store($paper->examination_drive_id, $paper->paper_code.'_v'.$version, 'html', null, $contents);

        try {
            $oldPath = DB::transaction(function () use ($paper, $path, $version, $toRajbhasha, $sets, $key, $viewers) {
                $locked = QuestionPaper::lockForUpdate()->findOrFail($paper->id);
                if (! $toRajbhasha && ! $this->translationEditable($locked)) {
                    throw ValidationException::withMessages(['paper' => self::TRANSLATION_LOCKED_MESSAGE]);
                }
                if (! in_array($locked->status, self::EDITABLE, true)) {
                    throw ValidationException::withMessages(['paper' => $locked->status === QuestionPaper::STATUS_PUBLISHED
                        ? self::PUBLISHED_MESSAGE
                        : self::LOCKED_MESSAGE]);
                }
                if ((int) $locked->version + 1 !== $version) {
                    throw ValidationException::withMessages(['paper' => 'The paper changed meanwhile. Refresh the page and try again.']);
                }

                $oldPath = $locked->original_file_path;
                if (! $toRajbhasha) {
                    // Self-edit: the faculty keeps it (Pending Verification) and the translation stays.
                    $locked->update([
                        'original_file_path' => $path,
                        'original_file_name' => $locked->paper_code.'_v'.$version.'.html',
                        'version' => $version,
                        'paper_sets' => $sets,
                        'answer_key' => $key,
                        'answer_key_viewers' => $viewers,
                        'original_uploaded_at' => now(),
                    ]);

                    return $oldPath;
                }
                // Back to Rajbhasha. A translation sent for approval stays on the
                // paper, so Rajbhasha corrects it rather than starting again.
                $locked->update([
                    'original_file_path' => $path,
                    'original_file_name' => $locked->paper_code.'_v'.$version.'.html',
                    'version' => $version,
                    'paper_sets' => $sets,
                    'answer_key' => $key,
                    'answer_key_viewers' => $viewers,
                    'original_uploaded_at' => now(),
                    'status' => QuestionPaper::STATUS_PENDING_RAJBHASHA,
                    'sent_for_approval_at' => null,
                    'sent_for_approval_by' => null,
                    // Back in the usual flow: the translation is Rajbhasha's again.
                    'unfrozen_at' => null,
                ]);

                return $oldPath;
            });
        } catch (\Throwable $e) {
            $this->files->delete($path);
            throw $e;
        }

        $this->files->delete($oldPath);

        return $paper->refresh();
    }

    /**
     * Freeze, step 1: sends the OTP to the faculty's mobile number.
     *
     * @throws ModelNotFoundException when the paper is not this faculty's
     * @throws ValidationException when it cannot be frozen now, or the OTP cannot be sent
     */
    public function sendFreezeOtp(int $facultyPk, int $paperId): void
    {
        $paper = $this->ownPaper($facultyPk, $paperId);
        $this->requireFreezable($paper);

        $this->otp->send((int) auth()->id(), $paper->id, FacultyMaster::where('pk', $facultyPk)->value('mobile_no'));
    }

    /**
     * Freeze, step 2: with the right OTP, a translation the faculty has verified
     * is published.
     *
     * @throws ModelNotFoundException when the paper is not this faculty's
     * @throws ValidationException when it cannot be frozen now, or the OTP is wrong / expired
     */
    public function freeze(int $facultyPk, int $paperId, string $otp): QuestionPaper
    {
        $paper = $this->ownPaper($facultyPk, $paperId);
        $this->requireFreezable($paper);

        $this->otp->verify((int) auth()->id(), $paper->id, $otp);

        return DB::transaction(function () use ($paper) {
            $locked = QuestionPaper::lockForUpdate()->findOrFail($paper->id);
            $this->requireStatus($locked, $paper->status, 'The paper changed meanwhile. Refresh the page and try again.');

            $locked->update([
                'status' => self::FREEZE_TO[$locked->status],
                'frozen_at' => now(),
                'frozen_by' => auth()->id(),
                'unfrozen_at' => null,
                // Question Paper Approval (CC, 2026-12-21): a paper with ticked viewers waits on the
                // Course Coordinator; every freeze is a new request.
                'cc_status' => $locked->needsCc() ? QuestionPaper::CC_PENDING : null,
                'cc_remarks' => null,
                'cc_decided_by' => null,
                'cc_decided_at' => null,
            ]);

            return $locked;
        });
    }

    /** The faculty's paper once they have added it, or null (a new paper has no row yet). */
    public function paperFor(int $facultyPk, int $paperId, ?array $found = null): ?QuestionPaper
    {
        try {
            return $this->ownPaper($facultyPk, $paperId, $found);
        } catch (ModelNotFoundException) {
            return null;
        }
    }

    /**
     * The faculty's added paper behind a list id: the one papersForFaculty() loaded for that row
     * (this component's paper of this faculty), from $found when the caller already looked it up.
     *
     * @param  array{row: array, paper: ?QuestionPaper}|null  $found  lookup($facultyPk, $paperId), when already done
     *
     * @throws ModelNotFoundException when it is not theirs, or not added yet
     */
    private function ownPaper(int $facultyPk, int $paperId, ?array $found = null): QuestionPaper
    {
        $found ??= $this->lookup($facultyPk, $paperId);
        if ($found === null) {
            throw (new ModelNotFoundException())->setModel(ExaminationDriveComponentMap::class, [$paperId]);
        }

        return $found['paper'] ?? throw (new ModelNotFoundException())->setModel(QuestionPaper::class);
    }

    /** @throws ValidationException */
    private function requireStatus(QuestionPaper $paper, string $status, string $message): void
    {
        if ($paper->status !== $status) {
            throw ValidationException::withMessages(['paper' => $message]);
        }
    }

    /** @throws ValidationException */
    private function requireFreezable(QuestionPaper $paper): void
    {
        if (! isset(self::FREEZE_TO[$paper->status])) {
            throw ValidationException::withMessages(['paper' => 'This question paper cannot be frozen now.']);
        }
        if ($paper->awaitsSelfTranslation()) {
            throw ValidationException::withMessages(['paper' => self::SELF_TRANSLATION_MISSING_MESSAGE]);
        }
        // The answer key is published with the translation too: it must still fit it (an
        // Edit & Self-Translate may have changed the questions after the translation came back).
        if ($paper->answerKey() && str_ends_with(strtolower((string) $paper->translated_file_name), '.html')) {
            $document = $this->files->contents($paper->translated_file_path);
            if ($document !== null) {
                try {
                    $this->keys->checkTranslation($this->sanitizer->fromDocument($document), $paper->sets(), $paper->answerKey(), 'paper');
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['paper' => $e->getMessage().' Edit the translated paper before freezing it.']);
                }
            }
        }
    }

    /** The faculty sees the translation only once Rajbhasha has sent it to them. */
    private function showsTranslation(?QuestionPaper $paper): bool
    {
        return $paper !== null
            && $paper->translated_file_path
            && in_array($paper->status, [QuestionPaper::STATUS_SENT_FOR_APPROVAL, QuestionPaper::STATUS_PUBLISHED], true);
    }

    /**
     * Rajbhasha sent it back (or COE unfroze it) and it waits on the faculty's
     * verification: they may edit the translation themselves and then freeze it,
     * without sending it back to Rajbhasha - one written in the editor (an older
     * .docx cannot be). Also a self-translated paper whose translation is still to be written.
     */
    private function translationEditable(?QuestionPaper $paper): bool
    {
        return $paper !== null
            && $paper->status === QuestionPaper::STATUS_SENT_FOR_APPROVAL
            && ($paper->awaitsSelfTranslation()
                || ($paper->translated_file_path
                    && str_ends_with(strtolower((string) $paper->translated_file_name), '.html')));
    }

    /** A row of papersForFaculty(): the subject's $component (null: the subject has none yet). */
    private function toRow(ExaminationDriveFacultyMap $map, ?ExaminationDriveComponentMap $component, ?QuestionPaper $paper): array
    {
        $drive = $map->drive;
        $showsTranslation = $this->showsTranslation($paper);
        // The CC approves component by component (2026-12-18): a component's paper opens once that
        // component is approved, before the rest of the drive is.
        $driveApproved = $drive?->cc_status === ExaminationDrive::CC_APPROVED || $component?->cc_approved_at !== null;

        return [
            'id' => $component ? (int) $component->id : 's'.$map->id,
            'code' => $paper->paper_code ?? self::paperCode(
                (int) $map->examination_drive_id, (int) $map->subject_master_pk,
                $component ? (int) $component->component_master_pk : null
            ),
            'name' => trim($map->subject->subject_name ?? '-'),
            'component' => self::componentLabel($component),
            'topic' => trim((string) $component?->topic),
            'has_component' => $component !== null,
            'drive' => $drive->drive_name ?? '-',
            // "Mid Term Drive" is sat as the "Mid Term Examination".
            'examination' => preg_replace('/\s*Drive$/i', '', (string) $drive->drive_name).' Examination',
            'course' => $drive->course->course_name ?? '-',
            'course_short' => trim((string) ($drive->course->couse_short_name ?? '')),
            'term' => $drive->term->term_name ?? '-',
            'batch' => (string) $drive->academic_session,
            'max_marks' => self::marksLabel($component?->max_marks),
            // Online / Offline Objective: the paper is written with its answer key (AnswerKey).
            'objective' => AnswerKey::isObjective($component?->exam_type),
            'duration' => '-',
            // The component's exam (the CC's confirmed slot, else its Tentative Exam Range), else the drive's start.
            'exam_date' => $component?->slotStart() ?? $component?->exam_date ?? $drive->start_date ?? Carbon::parse($drive->created_date),
            'original_file' => $paper?->original_file_path ? $paper->original_file_name : null,
            'translated_file' => $showsTranslation ? $paper->translated_file_name : null,
            'translated_by' => $showsTranslation && $paper->translator
                ? trim($paper->translator->first_name.' '.$paper->translator->last_name)
                : null,
            // A reopened paper shows the COE's reason until the faculty acts on it.
            // A frozen paper with ticked viewers: where the Course Coordinator's approval stands.
            'comments' => ($reopen = $paper?->reopenRemarks()) !== null ? 'Reopened by COE: '.$reopen
                : (($cc = $paper?->ccNote()) !== null ? $cc
                : ($component === null ? 'No component set up yet'
                : ($paper?->awaitsSelfTranslation() ? 'Translation pending with you' : $paper?->comments))),
            'version' => $paper->version ?? 1,
            'status' => match (true) {
                $paper !== null => self::FACULTY_VIEW[$paper->status] ?? $paper->status,
                $driveApproved => QuestionPaper::STATUS_PENDING_FACULTY,
                default => self::STATUS_PENDING_CC,
            },
            // Nothing is uploaded until the Course Coordinator approved the drive, or this component of it.
            'drive_approved' => $driveApproved,
            // Add; Edit while it waits on Rajbhasha or on the faculty's verification. Never without a component.
            'editable' => $driveApproved && $component !== null && ($paper === null || in_array($paper->status, self::EDITABLE, true)),
            // Edit Translated Paper: while it is Pending Verification.
            'translation_editable' => $this->translationEditable($paper),
            // Create & Self-Translate: a paper not added yet; then its translation is still to be written.
            'self_creatable' => $driveApproved && $component !== null && $paper === null,
            'self_pending' => (bool) $paper?->awaitsSelfTranslation(),
            // Self-Translate: Pending at Rajbhasha, who has not started on it.
            'takeable' => $driveApproved && $component !== null && $this->takeable($paper),
            // Send to Rajbhasha (again): while it is Pending Verification with the faculty.
            'resendable' => $paper?->status === QuestionPaper::STATUS_SENT_FOR_APPROVAL,
            // Update Access (2026-12-21): a published paper with an answer key; its current ticks.
            'access_editable' => $paper?->status === QuestionPaper::STATUS_PUBLISHED && $paper->answerKey() !== null,
            'key_viewers' => $paper?->keyViewers() ?? [],
        ];
    }

    private static function key(int $driveId, int $subjectPk): string
    {
        return $driveId.'-'.$subjectPk;
    }
}
