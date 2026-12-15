<?php

namespace Modules\ECM\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One activity a student chose for one course. A student has one row per course
 * (single-choice link) or several (multiple-choice link); choice_link_id records
 * the link it was chosen through.
 */
class EcmStudentSelection extends Model
{
    protected $table = 'ecm_student_selections';

    protected $fillable = [
        'student_master_pk',
        'course_master_pk',
        'group_map_pk',
        'choice_link_id',
        'ecm_master_id',
        'updated_by',
    ];

    public function ecmMaster(): BelongsTo
    {
        return $this->belongsTo(EcmMaster::class);
    }

    public function choiceLink(): BelongsTo
    {
        return $this->belongsTo(EcmChoiceLink::class, 'choice_link_id');
    }
}
