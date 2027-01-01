<?php

namespace Modules\Protocol\Entities;

use Illuminate\Database\Eloquent\Model;

class ProtocolAcademyFareMaster extends Model
{
    protected $table = 'protocol_academy_fare_masters';

    protected $fillable = ['place', 'distance', 'one_way_price'];

    protected $casts = [
        'distance' => 'decimal:2',
        'one_way_price' => 'decimal:2',
    ];
}
