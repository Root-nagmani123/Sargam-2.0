<?php

namespace Modules\Protocol\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Protocol\Entities\Vehicle;

class VehiclePassRequest extends Model
{
    protected $table = 'protocol_vehicle_passes';

    protected $fillable = [
        'vehicle_type',
        'vehicle_type_id',
        'one_way_booking',
        'is_daily_booking',
        'payment_will_be_done_by',
    ];

    protected $casts = [
        'one_way_booking' => 'boolean',
        'is_daily_booking' => 'boolean',
    ];

    public function protocolRequest(): MorphOne
    {
        return $this->morphOne(ProtocolRequest::class, 'requestable');
    }

    /** The repeatable Date/Pickup/Drop rows under this vehicle pass. */
    public function legs(): HasMany
    {
        return $this->hasMany(VehicleLeg::class, 'vehicle_pass_id')->orderBy('sort_order');
    }

    /** Legacy relation for vehicle requests that were created before vehicle types were managed separately. */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_type');
    }

    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class, 'vehicle_type_id');
    }
}
