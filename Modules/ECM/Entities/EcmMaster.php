<?php

namespace Modules\ECM\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ECM\Entities\Concerns\HasStatus;

class EcmMaster extends Model
{
    use HasStatus;

    protected $table = 'ecm_masters';

    protected $fillable = [
        'ecm_name',
        'status',
    ];
}
