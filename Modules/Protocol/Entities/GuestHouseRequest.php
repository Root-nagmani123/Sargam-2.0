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
        'caretaker_id',
    ];

    protected $casts = [
        'date_from' => 'datetime',
        'date_to' => 'datetime',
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

    public function caretaker(): BelongsTo
    {
        return $this->belongsTo(ProtocolCaretakerMaster::class, 'caretaker_id')->withTrashed();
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
     * Room pks already assigned to another guest house request whose stay
     * overlaps this request's date_from..date_to (both ends inclusive).
     * Rejected and deleted requests do not hold their rooms.
     *
     * @return array<int, int>
     */
    public function bookedRoomIds(): array
    {
        if ($this->date_from === null || $this->date_to === null) {
            return [];
        }

        $query = self::query()->whereKeyNot($this->getKey());
        $fromIsMidnight = $this->date_from->format('H:i:s') === '00:00:00';
        $toIsMidnight = $this->date_to->format('H:i:s') === '00:00:00';

        // Date-only stays migrate to midnight; preserve their full-day room holds.
        if ($fromIsMidnight && $toIsMidnight) {
            $query->whereDate('date_from', '<=', $this->date_to->toDateString())
                ->whereDate('date_to', '>=', $this->date_from->toDateString());
        } else {
            $query->where(function ($overlap) {
                $overlap->where(function ($legacy) {
                    $legacy->whereTime('date_from', '00:00:00')
                        ->whereTime('date_to', '00:00:00')
                        ->whereDate('date_from', '<=', $this->date_to->toDateString())
                        ->whereDate('date_to', '>=', $this->date_from->toDateString());
                })->orWhere(function ($timed) {
                    $timed->where(function ($hasTime) {
                        $hasTime->whereTime('date_from', '!=', '00:00:00')
                            ->orWhereTime('date_to', '!=', '00:00:00');
                    })
                        ->where('date_from', '<=', $this->date_to)
                        ->where('date_to', '>=', $this->date_from);
                });
            });
        }

        return $query
            ->whereHas('protocolRequest', fn ($query) => $query
                ->where('status', '!=', ProtocolRequest::STATUS_REJECTED))
            ->join(
                'protocol_guest_house_request_rooms',
                'protocol_guest_house_request_rooms.guest_house_request_id',
                '=',
                'protocol_guest_houses.id'
            )
            ->distinct()
            ->pluck('protocol_guest_house_request_rooms.building_floor_room_mapping_pk')
            ->map(fn ($pk) => (int) $pk)
            ->all();
    }

    /**
     * @return Collection<int, string>
     */
    public function assignedRoomLabels(): Collection
    {
        return $this->assignedRooms->map(fn (BuildingFloorRoomMapping $room) => self::roomLabel($room))->values();
    }
}
