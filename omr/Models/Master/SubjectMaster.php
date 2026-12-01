<?php

namespace Omr\Models\Master;

class SubjectMaster extends MasterModel
{
    protected $table = 'subject_master';
    protected $primaryKey = 'pk';

    public function scopeActive($q)
    {
        return $q->where('active_inactive', 1);
    }

    public function name(): string
    {
        return self::clean($this->subject_name);
    }

    public function label(): string
    {
        $short = self::clean($this->sub_short_name);

        return $this->name().($short !== '' && $short !== $this->name() ? ' ('.$short.')' : '');
    }
}
