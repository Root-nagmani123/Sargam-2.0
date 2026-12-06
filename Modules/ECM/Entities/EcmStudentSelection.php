<?php

namespace Modules\ECM\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The ECM a student chose for one course. */
class EcmStudentSelection extends Model
{
    protected $table = 'ecm_student_selections';

    protected $fillable = [
        'student_master_pk',
        'course_master_pk',
        'group_map_pk',
        'ecm_master_id',
        'updated_by',
    ];

    public function ecmMaster(): BelongsTo
    {
        return $this->belongsTo(EcmMaster::class);
    }
}
