<?php

namespace App\Http\Controllers\Admin\COE;

use App\Http\Controllers\Admin\COE\Concerns\CachesIndexPage;
use App\Http\Controllers\Controller;
use App\Models\COE\VenueSeatLayout;
use App\Services\COE\SeatLayout;
use App\Models\VenueMaster;
use App\Services\COE\ExamRooms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * COE → Master Data → Laptop & Scriber Seats Master.
 *
 * One row per examination room (a Room Master room, see ExamRooms) that has a seat
 * layout in coe_venue_seat_layouts. The admin picks the laptop desks and the scriber
 * desks on a seat map; seat numbers run 1..the Room Master capacity and use the
 * numbering of public/js/coe-seat-map.js.
 *
 * Every save keeps venue_master.laptop_capacity equal to the number of laptop
 * seats; deleting a layout sets it back to NULL.
 */
class LaptopScriberSeatsController extends Controller
{
    use CachesIndexPage;

    /** Its writes change what Venue Allocation lists: mark that cached list stale. */
    public function __construct()
    {
        $this->bumpIndexCacheOnWrite(['venue_allocation']);
    }

    public function index()
    {
        $layouts = VenueSeatLayout::with(['venue.building', 'venue.floor'])->get()
            ->filter(fn (VenueSeatLayout $l) => $l->venue !== null);

        $placements = $this->placements($layouts->pluck('venue_id')->all());

        $rows = $layouts->map(function (VenueSeatLayout $l) use ($placements) {
            $venue = $l->venue;
            $placed = $placements->get((int) $venue->venue_id);
            $laptop = $l->laptopSeatNumbers();
            $scriber = $l->scriberSeatNumbers();

            // A layout saved before Room Master keeps its old Venue Master building and floor.
            return [
                'venue_id'      => (int) $venue->venue_id,
                'room'          => (string) $venue->venue_name,
                'building'      => (string) ($placed->building_name ?? optional($venue->building)->building_name),
                'floor'         => (string) ($placed->floor_name ?? optional($venue->floor)->floor_name),
                'capacity'      => (int) ($placed->room_capacity ?? $venue->capacity),
                'laptop'        => $laptop,
                'scriber'       => $scriber,
                'laptop_seats'  => count($laptop),
                'scriber_seats' => count($scriber),
            ];
        })->sortBy([['building', 'asc'], ['room', 'asc']])->values();

        $rooms = $this->examRooms($placements);

        return view('admin.coe.laptop_scriber_seats.index', [
            'rows'            => $rows,
            'rooms'           => $rooms,
            'buildingFilters' => $rows->pluck('building')->filter()->unique()->sort()->values(),
            'floorFilters'    => $rows->pluck('floor')->filter()->unique()->sort()->values(),
        ]);
    }

    /**
     * Create or replace the seat layout of one room (keyed by venue_id).
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'venue_id'        => ['required', 'integer'],
            'laptop_seats'    => ['required', 'array', 'min:1'],
            'laptop_seats.*'  => ['required', 'integer', 'distinct'],
            'scriber_seats'   => ['nullable', 'array'],
            'scriber_seats.*' => ['required', 'integer', 'distinct'],
        ], [
            'laptop_seats.required' => 'Select at least one laptop seat.',
            'laptop_seats.min'      => 'Select at least one laptop seat.',
        ]);

        $venueId = (int) $data['venue_id'];
        // Range is checked on the submitted ints; normalise() would silently drop 0 / negatives.
        $laptop = array_values(array_unique(array_map('intval', $data['laptop_seats'])));
        $scriber = array_values(array_unique(array_map('intval', $data['scriber_seats'] ?? [])));

        $created = DB::transaction(function () use ($venueId, $laptop, $scriber) {
            // Lock the room so two saves for the same venue cannot race on the
            // unique venue_id row or on laptop_capacity.
            $venue = VenueMaster::whereKey($venueId)->lockForUpdate()->first();
            $layout = VenueSeatLayout::where('venue_id', $venueId)->first();

            $this->assertSeatsFit($venue, $layout, $laptop, $scriber);
            $laptop = VenueSeatLayout::normalise($laptop);
            $scriber = VenueSeatLayout::normalise($scriber);

            $userId = auth()->id();
            if ($layout) {
                $layout->fill([
                    'laptop_seats'  => $laptop,
                    'scriber_seats' => $scriber,
                    'modified_by'   => $userId,
                    'modified_date' => now(),
                ])->save();
            } else {
                $layout = VenueSeatLayout::create([
                    'venue_id'      => $venueId,
                    'laptop_seats'  => $laptop,
                    'scriber_seats' => $scriber,
                    'created_by'    => $userId,
                    'created_date'  => now(),
                ]);
            }

            $venue->laptop_capacity = count($laptop);
            $venue->save();

            return $layout->wasRecentlyCreated;
        });

        return response()->json([
            'success' => true,
            'message' => $created ? 'Laptop & scriber seats added.' : 'Laptop & scriber seats updated.',
        ]);
    }

    /**
     * Remove the seat layout of one room (venue = venue_master.venue_id).
     */
    public function destroy(int $venue): JsonResponse
    {
        $deleted = DB::transaction(function () use ($venue) {
            $room = VenueMaster::whereKey($venue)->lockForUpdate()->first();
            // A room with its own desk layout (Room Master) keeps the row: only its marked desks go.
            $count = VenueSeatLayout::where('venue_id', $venue)->whereNotNull('layout_grid')
                ->update(['laptop_seats' => json_encode([]), 'scriber_seats' => json_encode([]),
                    'modified_by' => auth()->id(), 'modified_date' => now()]);
            $count += VenueSeatLayout::where('venue_id', $venue)->whereNull('layout_grid')->delete();

            if ($count && $room) {
                $room->laptop_capacity = null;
                $room->save();
            }

            return $count > 0;
        });

        if (!$deleted) {
            return response()->json(['success' => false, 'message' => 'Seat layout not found.'], 404);
        }

        return response()->json(['success' => true, 'message' => 'Laptop & scriber seats deleted.']);
    }

    /**
     * @param  list<int>  $laptop
     * @param  list<int>  $scriber
     */
    private function assertSeatsFit(?VenueMaster $venue, ?VenueSeatLayout $layout, array $laptop, array $scriber): void
    {
        $placed = $venue ? $this->placements([(int) $venue->venue_id])->first() : null;
        if (!$placed || (int) $placed->room_capacity <= 0) {
            throw ValidationException::withMessages([
                'venue_id' => 'Select an examination room (a Room Master room with a capacity).',
            ]);
        }
        // A new layout only for an active room; an existing one stays editable.
        if (!$layout && !$placed->is_active) {
            throw ValidationException::withMessages(['venue_id' => 'This room is inactive.']);
        }

        $capacity = (int) $placed->room_capacity;
        $errors = [];

        $outside = fn (array $seats) => array_values(array_filter($seats, fn (int $n) => $n < 1 || $n > $capacity));
        if ($bad = $outside($laptop)) {
            $errors['laptop_seats'] = 'Laptop seat(s) ' . implode(', ', $bad) . " are outside this room (1-{$capacity}).";
        }
        if ($bad = $outside($scriber)) {
            $errors['scriber_seats'] = 'Scriber seat(s) ' . implode(', ', $bad) . " are outside this room (1-{$capacity}).";
        }
        if ($both = array_values(array_intersect($laptop, $scriber))) {
            $errors['scriber_seats'] = 'Seat(s) ' . implode(', ', $both) . ' cannot be both a laptop and a scriber seat.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Room Master building, floor and capacity of the given venues, keyed by venue_id.
     *
     * @param  list<int>  $venueIds
     */
    private function placements(array $venueIds): Collection
    {
        if ($venueIds === []) {
            return collect();
        }

        return DB::query()->fromSub(ExamRooms::placements(), 'rp')
            ->whereIn('rp.venue_id', $venueIds)
            ->get()
            ->keyBy('venue_id');
    }

    /**
     * Rooms the Add / Edit modal can offer: every active Room Master room with a
     * capacity, plus any room that already has a layout (so it can still be edited
     * after the room was deactivated).
     *
     * @param  Collection<int, object>  $withLayout  placements() of the rooms that have a layout
     * @return Collection<int, array{id:int, name:string, building_pk:int, building:string,
     *     floor_pk:int, floor:string, floor_order:int, capacity:int}>
     */
    private function examRooms(Collection $withLayout): Collection
    {
        $rooms = ExamRooms::active()->get()->keyBy('venue_id')
            ->union($withLayout->filter(fn ($p) => (int) $p->room_capacity > 0));
        $names = VenueMaster::whereIn('venue_id', $rooms->keys()->all())->pluck('venue_name', 'venue_id');
        // A room's own desk layout (Room Master upload), drawn instead of the fixed hall.
        $grids = VenueSeatLayout::whereIn('venue_id', $rooms->keys()->all())->whereNotNull('layout_grid')
            ->pluck('layout_grid', 'venue_id')->map(fn ($g) => SeatLayout::decode($g))->filter();

        return $rooms->values()
            ->filter(fn ($r) => $names->has($r->venue_id))
            ->map(fn ($r) => [
                'layout'      => isset($grids[$r->venue_id]) ? SeatLayout::build((int) $r->room_capacity, $grids[$r->venue_id], SeatLayout::marksOf((int) $r->venue_id)) : null,
                'id'          => (int) $r->venue_id,
                'name'        => (string) $names[$r->venue_id],
                'building_pk' => (int) $r->building_pk,
                'building'    => (string) $r->building_name,
                'floor_pk'    => (int) $r->floor_pk,
                'floor'       => (string) $r->floor_name,
                // floor_master has no display order; floors sort by name.
                'floor_order' => 0,
                'capacity'    => (int) $r->room_capacity,
            ])
            ->sortBy([['building', 'asc'], ['floor', 'asc'], ['name', 'asc']])
            ->values();
    }
}
