<?php

namespace Modules\ECM\Entities;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\ECM\Entities\Concerns\HasStatus;

/**
 * An ECM (activity) students can choose. Every ECM belongs to one group type
 * (course_group_type_master.pk): only groups of that type are offered it.
 */
class EcmMaster extends Model
{
    use HasStatus;

    protected $table = 'ecm_masters';

    protected $fillable = [
        'ecm_name',
        'group_type_pk',
        'status',
    ];

    protected $casts = [
        'group_type_pk' => 'integer',
    ];

    public function scopeForGroupType(Builder $query, int $groupTypePk): Builder
    {
        return $query->where($this->qualifyColumn('group_type_pk'), $groupTypePk);
    }
}
