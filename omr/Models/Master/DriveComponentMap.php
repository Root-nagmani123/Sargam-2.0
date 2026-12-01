<?php

namespace Omr\Models\Master;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One component of an examination drive: subject + component with marks, dates, mode and type. */
class DriveComponentMap extends MasterModel
{
    protected $table = 'examination_drive_component_maps';
    protected $primaryKey = 'id';

    protected $casts = [
            'exam_date' => 'date',
            'exam_end_date' => 'date',
            'max_marks' => 'float',
            'passing_marks' => 'float',
            'weightage' => 'float',
        ];

    public function subject(): BelongsTo
    {
        return $this->belongsTo(SubjectMaster::class, 'subject_master_pk', 'pk');
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(ComponentMaster::class, 'component_master_pk', 'pk');
    }

    /** OMR sheets suit offline objective papers. */
    public function isOmrSuitable(): bool
    {
        return stripos((string) $this->exam_type, 'objective') !== false
            && stripos((string) $this->exam_type, 'offline') !== false;
    }

    public function label(): string
    {
        $dates = $this->exam_date ? $this->exam_date->format('d/m/Y').($this->exam_end_date && ! $this->exam_end_date->equalTo($this->exam_date) ? '–'.$this->exam_end_date->format('d/m/Y') : '') : 'no date';

        return 'Drive '.$this->examination_drive_id.' · '.($this->subject?->name() ?? 'Subject '.$this->subject_master_pk)
            .' · '.($this->component?->name() ?? 'Component '.$this->component_master_pk)
            .' · '.$dates.' · '.($this->exam_type ?: $this->exam_mode ?: '—')
            .' · max '.rtrim(rtrim(number_format($this->max_marks, 2), '0'), '.');
    }
}
