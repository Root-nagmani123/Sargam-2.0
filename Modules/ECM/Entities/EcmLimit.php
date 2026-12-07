<?php

namespace Modules\ECM\Entities;

use App\Models\CourseMaster;
use App\Models\GroupTypeMasterCourseMasterMap;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The limit for one ECM within one course group. */
class EcmLimit extends Model
{
    protected $table = 'ecm_limits';

    protected $fillable = [
        'course_master_pk',
        'group_map_pk',
        'ecm_master_id',
        'limit_value',
    ];

    protected $casts = [
        'limit_value' => 'integer',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(CourseMaster::class, 'course_master_pk', 'pk');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(GroupTypeMasterCourseMasterMap::class, 'group_map_pk', 'pk');
    }

    public function ecmMaster(): BelongsTo
    {
        return $this->belongsTo(EcmMaster::class);
    }
}
