<?php

namespace Omr\Models\Master;

class CourseMaster extends MasterModel
{
    protected $table = 'course_master';
    protected $primaryKey = 'pk';

    protected $casts = ['start_year' => 'date', 'end_date' => 'date'];

    public function scopeActive($q)
    {
        return $q->where('active_inactive', 1);
    }

    /** Sargam's active course (Course Master's Active tab): enabled and not ended yet, as App\Models\CourseMaster::activeRunning. */
    public function scopeActiveRunning($q)
    {
        return $q->where('active_inactive', 1)->where('end_date', '>=', now()->toDateString());
    }

    public function label(): string
    {
        $short = self::clean($this->couse_short_name);

        return self::clean($this->course_name).($short !== '' ? ' ('.$short.')' : '');
    }

    public function shortName(): string
    {
        return self::clean($this->couse_short_name) ?: self::clean($this->course_name);
    }
}
