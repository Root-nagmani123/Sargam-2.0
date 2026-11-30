<?php

namespace Modules\Protocol\Entities;

use App\Models\BuildingFloorRoomMapping;
use App\Models\BuildingMaster;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Collection;

class GuestHouseRequest extends Model
{
    protected $table = 'protocol_guest_houses';

    protected $fillable = [
        'date_from',
        'date_to',
        'no_of_guests',
        'no_of_rooms',
        'remarks',
        'payment_done_by',
        'assigned_guest_house',
    ];

    protected $casts = [
        'date_from' => 'date',
        'date_to' => 'date',
    ];

    public function protocolRequest(): MorphOne
    {
        return $this->morphOne(ProtocolRequest::class, 'requestable');
    }

    /**
     * The guest house is a building_master row; its rooms live in building_floor_room_mapping.
     */
    public function assignedGuestHouse(): BelongsTo
    {
        return $this->belongsTo(BuildingMaster::class, 'assigned_guest_house', 'pk');
    }

    public function assignedRooms(): BelongsToMany
    {
        return $this->belongsToMany(
            BuildingFloorRoomMapping::class,
            'protocol_guest_house_request_rooms',
            'guest_house_request_id',
            'building_floor_room_mapping_pk',
            'id',
            'pk'
        )->with('floor')->orderBy('building_floor_room_mapping.room_name');
    }

    /**
     * Display label for one room, e.g. "SILV-101 (Floor 1)". Used by the
     * assignment dropdown, request detail, bill modal and PDFs alike.
     */
    public static function roomLabel(BuildingFloorRoomMapping $room): string
    {
        $floor = $room->floor?->floor_name;

        return $floor !== null && $floor !== ''
            ? "{$room->room_name} (Floor {$floor})"
            : (string) $room->room_name;
    }

    /**
     * @return Collection<int, string>
     */
    public function assignedRoomLabels(): Collection
    {
        return $this->assignedRooms->map(fn (BuildingFloorRoomMapping $room) => self::roomLabel($room))->values();
    }
}
