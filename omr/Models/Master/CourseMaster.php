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
