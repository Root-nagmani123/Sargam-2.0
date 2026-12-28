# COE: a room's own seating layout (Room Master upload)

Since 2026-12-24 an examination room can have its own desk layout instead of the
standard hall (three blocks of 4 | 13 | 6 desks per row, as many rows as the capacity
needs). It is uploaded on **COE → Master Data → Room Master**, in Add / Edit Room, as an
**Excel only** ("Seating Layout (Excel)", `layout_file`). An image upload was tried and
dropped (decided 2026-12-24: turning a photo of a hall plan into the layout would need OCR /
an AI service; the user fills the Excel template instead).

## Storage

`coe_venue_seat_layouts` (one row per room, keyed by `venue_id`, the same row that
holds the laptop / scriber desks), three columns added by migration
`2026_12_24_000001_add_layout_columns_to_coe_venue_seat_layouts_table`:

| Column | What |
|---|---|
| `layout_grid` | JSON `{"at": upload time, "rows": [...], "entrance": "top"/"bottom", "podium": "top"/"bottom"}`; rows = strings as drawn in the sheet, bottom = row A; `D` = desk, `.` = no desk |
| `layout_file` | the uploaded Excel, private `local` disk, `coe/room-layouts/{venue_id}/layout-<time>.xlsx` |
| `layout_image` | unused (from the dropped image upload); cleared when a layout is uploaded or removed |

A Room Master room (`building_floor_room_mapping`) reaches its venue by
`room_name = venue_master.venue_short_name` (an active venue first), as everywhere else.
`building_floor_room_mapping` itself is shared with other modules and is not changed.

## The Excel

First sheet only (the template has a second sheet with the instructions):
`GET admin/coe/room/layout-template` (`RoomController::layoutTemplate`).

- The template is **Vivekanand Hall** as on the LBSNAA hall plan the client sent (101st FC,
  188 desks: rows A (front, 15 desks) … H, Left | Centre | Right blocks, each desk carrying
  its label, ENTRANCE on top, SPEAKER at the bottom, a blank line between rows).
  `SeatLayout::TEMPLATE_HALL` holds its desks per row.
- Drawn as the plan is: entrance / back on top, speaker / podium at the bottom; the bottom
  row of desks is row A.
- **ENTRANCE / SPEAKER (PODIUM, DAIS, STAGE)** above or below the desks say at which end of the
  hall each is drawn (since 2026-12-28; e.g. Ambedkar Hall has its speaker on top, by row H).
  Not in the sheet, or beside the desks: entrance on top, podium at the bottom, as the fixed
  hall. The row letters do not move: the bottom row is always row A. Read through
  `SeatLayout::marksOf($venueId)`; a layout uploaded before that date gets them from its saved
  Excel (cached). Drawn by `partials/hall_marks` (View / Edit / My Exam Seat), the Print sheet
  and the Laptop & Scriber Seats picker.
- A desk = `D` or its label (`A01`); laptop desk = `L` or the label with L (`A01 L`,
  `A01-L`); scriber desk = `S` / `A01 S`; empty = no desk. Words (ENTRANCE, SPEAKER, a
  title, anything with a space) are notes and skipped; any other value is refused, naming
  the cells. Labels typed in the sheet are not read (see labels below).
- A column empty in every row is an aisle and splits the blocks. Blank lines are dropped.
- At most 60 rows of desks × 60 columns. Read by `SeatLayout::readExcel()`.

Rules on save (`RoomController::layoutPlan()`, all 422 on `layout_files` unless noted):

- desks (D + L + S) = Total Capacity; L ≤ Laptop Count; S ≤ Scriber Count;
- the sheet's L / S become the room's laptop / scriber desks (`laptop_seats` /
  `scriber_seats`, `venue_master.laptop_capacity` follows); a sheet with no L or S keeps
  the desks already marked on Laptop & Scriber Seats (those past the capacity dropped);
- Edit with a saved layout: the capacity must stay equal to its desks (`capacity`);
- seated OTs never block an upload: **a layout is used only by the seating plans the room
  joins after the upload; plans made before keep the hall they were made on** (decided
  2026-12-24, "new venues follow it, leave the old ones"). `SeatLayout::forPlan($plan,
  $venue)`: the room's `coe_seat_plan_venues.created_date` ≥ the layout's `at` → the
  layout, else the fixed hall. Room Master's current capacity is still the one drawn;
- "Remove the seating layout" (Edit) clears the three columns and deletes the file;
  the room is drawn with the standard hall again.

Download: `GET admin/coe/room/{id}/layout` (`layoutFile`; `{id}` = the encrypted room pk).
Room Master's grid has a **Seating Layout** column (the Excel's link, else "Standard");
exports write Uploaded / Standard. File names carry a random suffix, so two saves in one
second never clash.

## Numbering and labels

`App\Services\COE\SeatLayout` is the one place that knows the hall:

- `build($capacity, $grid)` → `{rows, blocks: [{letter, label, cols, seats: {row: [desk|null]}}]}`,
  the shape `CoeSeatMap.layout()` returns; the fixed hall when `$grid` is null
  (`FIXED_BLOCKS`, same as `public/js/coe-seat-map.js`).
- A room's own layout, as the hall plans: rows lettered from the front (A, B …), desks of
  a row numbered **across the whole row from the right**, label = row + number (`A01`,
  `F29`), so a sheet drawn like the template gets the hall's own labels. Seat numbers
  (1..capacity, what `coe_seat_allocations.seat_number` stores) run the same way: front row
  first, right to left, seat 1 = A01. Blocks are named Left / Centre / Right (Hall for one,
  Left / Right for two, Block 1 … for more). The allocator, Change Room and swaps only use
  the numbers, so they need no change.
- The fixed hall keeps block-row+desk (`B-A05`: block B, front row A, 5th desk of that
  block, numbered left to right).
- Every drawing / label of a plan goes through `SeatLayout::forPlan()` (via
  `VenueAllocationController::planGrid()` / `seatLabel($n, $venue, $plan)`): View / Edit /
  Print, export, swaps, the seat bells, My Exam Seat.
- `SeatLayout::describe($n, $grid)` → `{label, desk, block}`: the seat lists (View / Edit /
  Print / export, `roomSeats()`) and My Exam Seat show `desk` and `block` from it.
  `VenueAllocationController::seatLabel($n, $venueId)` uses the room's grid
  (`SeatLayout::gridOf()`, cached per request) and the fixed hall without one.

Drawn from it: Venue Allocation View / Edit Seating Plan (`allocationDetail()['layout']`,
`CoeSeatMap.render()` takes `room.layout`), the Print sheet, My Exam Seat, and the
Laptop & Scriber Seats picker (`examRooms()['layout']`). Laptop & Scriber Seats' Delete
on a room with a layout clears only its marked desks and keeps the layout.

Tests: `CoeRoomSeatLayoutTest`.
