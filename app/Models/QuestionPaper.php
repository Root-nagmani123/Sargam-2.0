<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One question paper per component of a subject on an examination drive (COE), keyed on
 * examination_drive_component_map_id (since 2026-12-07; was one per drive + subject).
 * Created when the subject's faculty first adds the paper; until then the component shows
 * as Pending at Faculty. paper_name stays the subject's name; the component is the
 * relation. A paper made before 2026-12-07 belongs to its subject's first component, or to
 * none (NULL) when the subject had no component left.
 */
class QuestionPaper extends Model
{
    use SoftDeletes;

    // The lifecycle. Each screen maps these onto its own badge keys (QuestionPaperService,
    // RajbhashaPaperService), since those keys are also the views' CSS classes.
    public const STATUS_PENDING_FACULTY = 'pending-faculty';     // nothing uploaded yet (no row)

    public const STATUS_PENDING_RAJBHASHA = 'pending-rajbhasha'; // faculty uploaded it, with the translator

    public const STATUS_TRANSLATED = 'translated';               // translation uploaded, not yet sent

    public const STATUS_SENT_FOR_APPROVAL = 'sent-for-approval'; // back with the faculty to verify

    public const STATUS_PUBLISHED = 'published';                 // faculty verified and froze it

    // Question Paper Approval (CC, 2026-12-21): `cc_status` of a frozen paper whose faculty ticked
    // who may see it (needsCc()). Only after CC_APPROVED do the ticked users see the paper and key.
    public const CC_PENDING = 'pending';

    public const CC_APPROVED = 'approved';

    public const CC_REJECTED = 'rejected';

    /** Papers live on this private disk and are only ever served through a controller. */
    public const DISK = 'local';

    public const CREATED_AT = 'created_date';

    public const UPDATED_AT = 'modified_date';

    protected $table = 'question_papers';

    protected $guarded = [];

    protected $casts = [
        'deadline' => 'date',
        'original_uploaded_at' => 'datetime',
        'frozen_at' => 'datetime',
        'unfrozen_at' => 'datetime',
        'translated_at' => 'datetime',
        'sent_for_approval_at' => 'datetime',
        // Sets A, B, C … (App\Support\COE\PaperSets); null = a single paper.
        'paper_sets' => 'array',
        // An objective paper's answer key (App\Support\COE\AnswerKey); null = none.
        'answer_key' => 'array',
        // Who besides the faculty sees the key (App\Support\COE\AnswerKeyAccess); null = saved before the choice.
        'answer_key_viewers' => 'array',
        'cc_decided_at' => 'datetime',
    ];

    /** The paper's sets, or null for a single paper (see App\Support\COE\PaperSets). */
    public function sets(): ?array
    {
        return is_array($this->paper_sets) && ! empty($this->paper_sets['mode']) ? $this->paper_sets : null;
    }

    /** The answer key (set letter => options A–D, question by question), or null (App\Support\COE\AnswerKey). */
    public function answerKey(): ?array
    {
        return is_array($this->answer_key) && $this->answer_key !== [] ? $this->answer_key : null;
    }

    /**
     * "Who can see your answer Key": the ticked groups (AnswerKeyAccess::VIEWERS keys, may be
     * none), or null for a paper saved before the choice (2026-12-17).
     *
     * @return list<string>|null
     */
    public function keyViewers(): ?array
    {
        return is_array($this->answer_key_viewers) ? array_values($this->answer_key_viewers) : null;
    }

    /**
     * An objective paper whose faculty made the "Who can see your answer Key" choice (2026-12-21):
     * its paper and key reach others only as AnswerKeyAccess allows (Freeze + CC approval, ticked).
     * A descriptive paper, or one saved before the choice, is not gated (as before).
     */
    public function isGated(): bool
    {
        return $this->answerKey() !== null && $this->keyViewers() !== null;
    }

    /** Gated with someone ticked: on Freeze it goes to the Course Coordinator for approval. */
    public function needsCc(): bool
    {
        return $this->isGated() && $this->keyViewers() !== [];
    }

    /** Where the CC approval stands for a frozen paper that needs one (pending / approved / rejected), else null. */
    public function ccState(): ?string
    {
        if ($this->status !== self::STATUS_PUBLISHED || ! $this->needsCc()) {
            return null;
        }

        return in_array($this->cc_status, [self::CC_APPROVED, self::CC_REJECTED], true) ? $this->cc_status : self::CC_PENDING;
    }

    /** Frozen and approved by the CC: the ticked users may now see the paper and its key. */
    public function ccApproved(): bool
    {
        return $this->ccState() === self::CC_APPROVED;
    }

    /** "CC approval pending" / "Approved by CC" / "Rejected by CC: …" for the lists, or null. */
    public function ccNote(): ?string
    {
        return match ($this->ccState()) {
            self::CC_PENDING => 'CC approval pending',
            self::CC_APPROVED => 'Approved by CC',
            self::CC_REJECTED => 'Rejected by CC'.(trim((string) $this->cc_remarks) !== '' ? ': '.trim((string) $this->cc_remarks) : ''),
            default => null,
        };
    }

    /**
     * Create & Self-Translate (2026-12-29): the faculty wrote the paper and translates it themselves,
     * so it never went to Rajbhasha. Marked by `sent_for_approval_by` (the faculty) without
     * `sent_for_approval_at`: Rajbhasha's Send for Approval always sets both, and a paper sent to
     * Rajbhasha later has both cleared, so it is in the usual flow again.
     */
    public function isSelfTranslated(): bool
    {
        return $this->sent_for_approval_by !== null
            && $this->sent_for_approval_at === null
            && in_array($this->status, [self::STATUS_SENT_FOR_APPROVAL, self::STATUS_PUBLISHED], true);
    }

    /** Self-translated, and the faculty has not written the translation yet (it cannot be frozen). */
    public function awaitsSelfTranslation(): bool
    {
        return $this->isSelfTranslated()
            && $this->status === self::STATUS_SENT_FOR_APPROVAL
            && ! $this->translated_file_path;
    }

    public function drive(): BelongsTo
    {
        return $this->belongsTo(ExaminationDrive::class, 'examination_drive_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(SubjectMaster::class, 'subject_master_pk', 'pk');
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(FacultyMaster::class, 'faculty_master_pk', 'pk');
    }

    public function translator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'translated_by', 'pk');
    }

    /** The drive's component row (subject + component) the paper is for; null on an older paper without one. */
    public function component(): BelongsTo
    {
        return $this->belongsTo(ExaminationDriveComponentMap::class, 'examination_drive_component_map_id');
    }

    /** "Written", or null when the paper has no component (or it was removed from the drive). */
    public function componentName(): ?string
    {
        $name = trim((string) ($this->component?->component?->component_name ?? ''));

        return $name !== '' ? $name : null;
    }

    /** "Agriculture — Written": the subject, and the component when there is one (bells, logs). */
    public function displayName(): string
    {
        $component = $this->componentName();

        return trim((string) $this->paper_name).($component !== null ? ' — '.$component : '');
    }

    /**
     * The COE's Unfreeze remarks while the reopened paper waits on the faculty (Pending
     * Verification after a reopen), else null. Freeze, Send to Rajbhasha and Edit Original
     * Paper clear `unfrozen_at`, so the remarks stop showing once the faculty has acted.
     */
    public function reopenRemarks(): ?string
    {
        $remarks = trim((string) $this->unfreeze_remarks);

        return $this->unfrozen_at && $this->status === self::STATUS_SENT_FOR_APPROVAL && $remarks !== '' ? $remarks : null;
    }
}
