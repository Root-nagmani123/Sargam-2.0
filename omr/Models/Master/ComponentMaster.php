<?php

namespace Omr\Models\Master;

class ComponentMaster extends MasterModel
{
    protected $table = 'component_master';
    protected $primaryKey = 'pk';

    public function scopeActive($q)
    {
        return $q->where('active_inactive', 1);
    }

    public function name(): string
    {
        return self::clean($this->component_name);
    }
}
