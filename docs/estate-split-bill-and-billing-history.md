# Estate — Split Bill for Shared Rooms & Billing History after Room Change

Date: 2026-11-28 · Module: Estate (Admin role) · Chains: **Others** (split bill), **Others + LBSNAA** (history)

Requirement:
- **A.** Rooms shared by 2–3 "Others" employees (Himachal Avas, Cozy Cot, …) get a separate monthly bill
  per occupant, with the room's Licence Fee, Water and Electricity divided among them.
- **B.** An employee's previous bills must survive a room change, a return or a reassignment, and keep
  their original room number.

---

## 1. Decisions (agreed with the Estate section)

| Question | Decision |
| --- | --- |
| How is a room's bill divided? | **Equally** among the occupants in the room at the end of the bill month. |
| Electricity slab | Slab is applied to the **room's total units**, then the amount is divided. (Pricing each person's share of units would put everyone in a lower slab and under-recover.) |
| Which rooms can be shared, and by how many? | A per-room capacity on **Define House**: `estate_house_master.max_occupants`. Column is DBA-owned (see §2). |
| Part B scope | Both chains: Others and LBSNAA. |
| Paise left over after dividing | Go to the first occupant (lowest possession pk), so the shares add up to the room total exactly. |

---

## 2. Schema — migration `2026_11_28_000001_add_estate_shared_room_columns`

**Status:** run on local (sargam17) 2026-11-28. **On the server, run it at deploy:**

```bash
php artisan migrate --path=database/migrations/2026_11_28_000001_add_estate_shared_room_columns.php
```

(Run with `--path` because other migrations are pending on some machines. The migration is idempotent:
it skips a column that already exists. `down()` drops both columns.)

No existing column could hold a room's capacity or a bill's share count. A sweep of all
`estate_*` tables was done first; `estate_contractual_employee_utility` (0 rows) and
`estate_house_other_request` (0 rows) were checked and do not fit.

Equivalent DDL:

```sql
ALTER TABLE estate_house_master
  ADD COLUMN max_occupants TINYINT UNSIGNED NOT NULL DEFAULT 1
  COMMENT 'Others chain: occupants who can share this room; 1 = not shared'
  AFTER used_home_status;

ALTER TABLE estate_month_reading_details_other
  ADD COLUMN sharing_count TINYINT UNSIGNED NOT NULL DEFAULT 1
  COMMENT 'Occupants this bill row''s charges were divided among; 1 = not shared'
  AFTER meter_two;
```

- Code checks both columns with `Schema::hasColumn`. **Until they exist, every room has capacity 1 and
  the split code does nothing.** Part B (history) works without any schema change.
- Column names live in one place: `EstateSharedRoomService::CAPACITY_COLUMN` / `SHARE_COLUMN`.

---

## 3. Setup (after the migration has run)

1. **Estate → Define House →** edit each shared room (e.g. `HA-01`, `CZ-03`). Set **Max Occupants (shared room)** to 2 or 3.
   - The field appears only after the column exists.
   - Capacity cannot be set lower than the number of people already in the room.
2. Nothing else. No menu or permission changes. Existing single-occupant rooms stay at 1.

---

## 4. Flow — Split Bill (Others chain)

```
Define House (max_occupants = 3)
      │
      ▼
Possession for Others → Add          ← one possession row PER occupant, same room
  • House dropdown shows "HA-01 (shared: 1/3 occupied)"
  • room stays in the list until full; refused when full or held by an LBSNAA employee
  • on save: that month's bills of everyone in the room are re-split
      │
      ▼
Update Meter Reading of Other        ← the room shows as ONE row: "A, B (shared room)"
  • enter the reading once
  • server copies it to every room-mate's bill row (expandSharedRoomReadingsOther)
  • after saving: resplitMonth() prices the room and divides it
      │
      ▼
Generate Estate Bill for Other / My Estate Bill / Print
  • one bill per occupant, house shows "HA-01 (shared room, 1/3 share)"
  • Verify / Draft / Print work per occupant exactly as before
```

### How a month is priced — `EstateSharedRoomService::resplitMonth()`

For room *R* and bill month *M*:

1. **Occupants** are the possessions on *R* with possession date ≤ last day of *M*, and either still active or returned **after** *M*. Call the count *n*.
2. **Room units** for each meter = the largest units on any occupant's row for *M*. Someone who moved in mid-month starts from their possession reading, so the longest window is the room's.
3. **Electricity** = slab(room units) for each meter, divided into *n* equal shares.
4. **Licence fee and water** = the current Define House amounts, divided into *n* shares. A row that is already **verified** (`notify_employee_status = 1`) keeps its licence and water amounts. This is the same rule `EstateBillCharges` applies to single bills.
5. `sharing_count = n` on each row, once that column exists.

The function always recomputes from readings, so running it twice gives the same result. It runs after:
an allotment into the room, a room change, a return (Return House or Mark Return), and every
meter-reading save that touches the room.

Example: HA-01 has licence 11760, water 20 and 300 units in November, and A and B live there all month.
Each pays 5880 + 10 + slab(300)/2.

---

## 5. Flow — Billing History (Part B)

### Why bills disappeared (measured on sargam17, 2026-11-28)

| Cause | Effect found in data |
| --- | --- |
| Bill / history screens filtered `return_home_status = 0`, so bills of a returned possession were hidden. | **101** LBSNAA bills (71 already notified) and **80** Others bills hidden |
| Others room change edited the possession **in place**: the house changed on the same row, and the last bill's `house_no` and readings were overwritten. | Earlier bills showed the new room |
| Others possession delete had no bill check, which left the bills orphaned. | **3** Others bills orphaned (possession row gone; they cannot be restored automatically) |
| LBSNAA: Add Possession after an approved change request overwrote the latest bill row (old room) with the new house and readings. | 4 LBSNAA bill rows carry a `house_no` different from the current house |

### What happens now

- **Room change, Others** (Possession for Others → Edit → pick a new room):
  - If billing has started on the possession (more than the initial row, or any verified bill), the old possession is **closed**. That means `return_home_status = 1` and the move date goes into `current_meter_reading_date`. A **new possession** is then created for the new room. Old bills stay on the old possession with the old room.
  - If no bill exists yet (one unverified initial row), the edit is treated as a correction and updates in place, as before.
  - *Operational rule:* save the old room's final meter reading **before** changing the room.
- **Room change, LBSNAA** (change request → Allot → Add Possession): the old room's last bill row is no longer overwritten. The new room gets its own reading row. When a reading is saved, it is never moved onto the other room's row for the same month.
- **Delete possession (Others):** refused once bills exist (same as LBSNAA). A possession with only the unverified initial row can still be deleted, and that row is deleted with it.
- **Re-allotment:** a requester whose possession was returned can be allotted again. Only an **active** possession blocks a new one.
- **History screens** now include returned and room-changed possessions:
  - My Estate Bill (Others part)
  - Generate Estate Bill for Other
  - List Meter Reading (both chains)
  - Bill Report Grid (both chains)
- **Unchanged:** operational screens still show active possessions only. These are Update Meter Reading, Pending Meter Reading and House Status. Readings cannot be entered for a returned possession.

---

## 6. Code map

| File | What |
| --- | --- |
| `app/Support/EstateSharedBillSplit.php` | Pure money rules: equal split to the paisa, room units, row units |
| `app/Services/Estate/EstateSharedRoomService.php` | Capacity, occupants, allotment check, `resplitMonth()` |
| `app/Http/Controllers/Admin/EstateController.php` | `storePossession` (capacity check, room change → new possession, re-split), `possessionView` (requester filter), `getPossessionHouses` (`for_other=1`), `refreshHouseUsedStatusFromPossession` (shared room is used while anyone is in it), `destroyPossession*` (guard), `markReturnHouse` (return date), `storeMeterReadingsOther` + `expandSharedRoomReadingsOther` + `computeMeterReadingListOtherPayload` (one row per shared room), `upsertMonthReadingOnPossession` (LBSNAA guard), retarget queries (same room only), the seven history queries, Define House capacity field |
| `resources/views/admin/estate/estate_possession_view.blade.php` | Occupancy label, room-change note |
| `resources/views/admin/estate/define_house.blade.php` | Max Occupants field (shown when the column exists) |
| `tests/Unit/EstateSharedBillSplitTest.php`, `tests/Feature/EstateSharedRoomBillingTest.php` | Tests. Feature tests run on the app DB inside a rolled-back transaction, and swap in a capacity so they run before the DDL |

---

## 7. Known limits / follow-ups

- The 3 orphaned Others bills (`estate_month_reading_details_other` rows whose possession was deleted) need a manual decision. They can only be re-linked if Estate knows whose they were.
- Equal split is by head count, not by days. Someone who joins on the 25th pays a full equal share for that month. This is the agreed rule.
- An occupant who returns **without a final reading** is not billed for the part-month. Their room-mates' shares for that month are split among the people still there.
- `estate_month_reading_details_other` has no consume-unit columns, so a shared bill shows the room's readings. The amount on each bill is the occupant's share.
