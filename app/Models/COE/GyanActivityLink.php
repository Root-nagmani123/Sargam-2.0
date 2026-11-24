<?php

namespace App\Models\COE;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One Gyan assignment or quiz selected for a component. */
class GyanActivityLink extends Model
{
    protected $table = 'coe_gyan_activity_links';

    public const TYPES = ['assign' => 'Assignment', 'quiz' => 'Quiz'];

    protected $fillable = [
        'gyan_component_link_id', 'activity_type', 'moodle_instance_id', 'moodle_cmid', 'name', 'grade_max', 'missing_since',
    ];

    protected $casts = ['moodle_instance_id' => 'integer', 'moodle_cmid' => 'integer', 'grade_max' => 'float', 'missing_since' => 'datetime'];

    public function link(): BelongsTo
    {
        return $this->belongsTo(GyanComponentLink::class, 'gyan_component_link_id');
    }

    public function marks(): HasMany
    {
        return $this->hasMany(GyanFetchedMark::class, 'gyan_activity_link_id');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->activity_type] ?? $this->activity_type;
    }
}
