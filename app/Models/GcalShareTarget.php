<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * An address that receives one person's timetable sessions.
 */
class GcalShareTarget extends Model
{
    public const PERSON_STUDENT = 'student';
    public const PERSON_FACULTY = 'faculty';

    public const SOURCE_AUTO = 'auto';
    public const SOURCE_MANUAL = 'manual';

    protected $table = 'gcal_share_targets';

    protected $fillable = [
        'person_type',
        'person_pk',
        'user_id',
        'email',
        'source',
        'active',
        'created_by',
        'revoked_at',
        'revoked_by',
    ];

    protected $casts = [
        'person_pk' => 'integer',
        'user_id' => 'integer',
        'active' => 'boolean',
        'revoked_at' => 'datetime',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }
}
