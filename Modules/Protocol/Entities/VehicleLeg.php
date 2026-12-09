<?php

namespace Modules\Protocol\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleLeg extends Model
{
    protected $table = 'protocol_vehicle_legs';

    /** Pickup/drop points offered in the request form's dropdowns. */
    public const STANDARD_POINTS = ['ISBT Dehradun', 'Dehradun Airport', 'Dehradun Railway Station', 'LBSNAA'];

    /** Older point names, still accepted so existing requests can be re-saved. */
    public const LEGACY_POINTS = ['ISBT', 'Airport', 'Railway Station'];

    public static function knownPoints(): array
    {
        return array_merge(self::STANDARD_POINTS, self::LEGACY_POINTS);
    }

    protected $fillable = [
        'vehicle_pass_id',
        'date_time_from',
        'date_time_to',
        'pickup_type',
        'pickup_value',
        'pickup_time',
        'drop_type',
        'drop_value',
        'drop_time',
        'no_of_persons',
        'remarks',
        'sort_order',
    ];

    protected $casts = [
        'date_time_from' => 'datetime',
        'date_time_to' => 'datetime',
    ];

    public function vehiclePass(): BelongsTo
    {
        return $this->belongsTo(VehiclePassRequest::class, 'vehicle_pass_id');
    }

    public function pickupLabel(): string
    {
        return $this->pointLabel($this->pickup_type, $this->pickup_value);
    }

    public function dropLabel(): string
    {
        return $this->pointLabel($this->drop_type, $this->drop_value);
    }

    private function pointLabel(?string $type, ?string $value): string
    {
        if (in_array($type, self::knownPoints(), true)) {
            return $type;
        }

        if ($type === 'Other') {
            return $value ?? '';
        }

        return $type === 'reference'
            ? "{$value} (Train/Flight/Guest House)"
            : ($value ?? '');
    }
}
