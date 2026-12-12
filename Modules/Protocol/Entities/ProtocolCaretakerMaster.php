<?php

namespace Modules\Protocol\Entities;

use App\Models\BuildingMaster;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProtocolCaretakerMaster extends Model
{
    use SoftDeletes;

    protected $table = 'protocol_caretaker_masters';

    protected $fillable = [
        'name',
        'mobile',
        'guest_house_id',
    ];

    public function guestHouse(): BelongsTo
    {
        return $this->belongsTo(BuildingMaster::class, 'guest_house_id', 'pk');
    }
}
