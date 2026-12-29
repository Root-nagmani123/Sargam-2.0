# Estate — Split Bill for Shared Rooms & Billing History after Room Change

Date: 2026-11-28 · Module: Estate (Admin role) · Chains: **Others** (split bill), **Others + LBSNAA** (history)

Requirement:
- **A.** Rooms shared by 2–3 "Others" employees (Himachal Avas, Cozy Cot, …) get a separate monthly bill
  per occupant, with the room's Electricity divided among them; Licence Fee is whole for one occupant and half each for two or more, Water is per occupant.
- **B.** An employee's previous bills must survive a room change, a return or a reassignment, and keep
  their original room number.

---

## 1. Decisions (agreed with the Estate section)

| Question | Decision |
| --- | --- |
| How is a room's bill divided? | Electricity: **equally** among the occupants in the room at the end of the bill month. **Licence fee is not divided** (decided 2026-12-17): one occupant pays the whole fee; with 2 or more, **each pays half** (10000 → 5000 each, whether 2, 3 or 4 live there). **Water is not divided** (decided 2026-12-15, see §4.1). |
| Electricity slab | Slab is applied to the **room's total units**, then the amount is divided. (Pricing each person's share of units would put everyone in a lower slab and under-recover.) |
| Which rooms can be shared, and by how many? | A per-room capacity on **Define House**: `estate_house_master.max_occupants`. Column is DBA-owned (see §2). |
| Part B scope | Both chains: Others and LBSNAA. |
| Who pays for a month? | **Everyone who lived in the room on any day of it**, in equal shares (decided 2026-12-28). Someone who leaves on the 3rd pays a full share for that month, whether they leave before or after its reading is saved. From the next month the people who stay carry the room. |
| A bill is already **verified** and a room-mate joins, leaves, or a reading is saved again | The verified bill is **locked: nothing on it changes** (decided 2026-12-28). The room's electricity less what verified bills already carry is split among the unverified bills. To change a verified bill, save it as draft first. |
| An earlier month is split again after its water or licence amount changed | The earlier month **keeps the amounts already on its bills** (decided 2026-12-28). Only the room's latest billed month follows Define House. A month is "earlier" once a **later month has a saved reading**; a new occupant's joining entry does not count. A water charge of 0 is an amount and is kept. |
| A change would leave part of a month billed to nobody | The change is **refused** and nothing is saved (added in code review, 2026-12-29; **not yet confirmed by Estate**). If a room-mate's bill for that month is verified, save it as draft first. |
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
  • after saving: resplitMonth() prices the room and divides it (water is not divided)
      │
      ▼
Generate Estate Bill for Other / My Estate Bill / Print
  • one bill per occupant, house shows "HA-01 (shared room, 3 occupants)"
  • Verify / Draft / Print work per occupant exactly as before
  • Water Charge is an input on shared-room rows (§4.1)
```

### How a month is priced — `EstateSharedRoomService::resplitMonth()`

For room *R* and bill month *M*:

1. **Occupants** are the possessions on *R* with possession date ≤ last day of *M* that are still active or returned on or after the first day of *M*. Call the count *n*. The same people are used for electricity, licence fee and `sharing_count`. Once the reading of *M* is saved, an occupant without a bill for *M* (left before the reading, or entered after it) gets one.
2. **Room units** for each meter = the month's closing reading less its opening reading. The opening reading is the one the room was **last billed up to**: the highest closing reading of its latest earlier month with a saved reading, people who have left included. In the room's first month, or when the room stood empty in between, it is the lowest previous reading on the occupants' rows. After a meter replacement in *M* it is the new meter's reading. An unverified row that starts lower is moved up to the opening reading.
3. **Electricity** = slab(room units) for each meter, less what **verified** bills of *M* already carry, divided equally among the **unverified** bills of *M*. With nothing verified this is a plain equal split. The bills add up to the room's charge.
4. **Licence fee** = the current Define House amount *L*: *L* when *n* = 1, else *L* ÷ 2 for **each** occupant, however many (`EstateSharedBillSplit::licenceShares()`, decided 2026-12-17; half of odd paise rounds up). **Water** = the current Define House amount, **not divided**: for a shared room, Define House `water_charge` is the per-occupant amount. "Current Define House amount" applies to the room's **latest** billed month. A month before it keeps the amounts on its bills when it is split again; only whole / half licence follows the head count, and a bill added to it later takes the same amounts as its room-mates.
5. `sharing_count = n` on each unverified row, once that column exists.

A **verified** row (`notify_employee_status = 1`) of a shared room is never written: not by a re-split, a
meter reading, or an edit of the possession. If every bill of the room for *M* is verified, saving a
reading for *M* is refused; if only some are, the reading goes to the others and the message names the
verified ones. A new meter number is refused for a month with a verified bill.

**Correcting a reading:** save the month's reading again (verified bills: save as draft first). In a shared
room the month keeps its opening reading and only the closing one changes; later billed months are
re-split from the new closing reading. In a room that is not shared, a second save for the same month
still bills only the difference since the first save, as before.

**Locking:** the reading save, allotment, return, Mark Return and delete lock the room, and a re-split locks
the month's bills, so a bill cannot be verified halfway through and then overwritten.

The function always recomputes from readings, so running it twice gives the same result. It runs after:
an allotment into the room, a room change, a return (Return House or Mark Return), a delete, and every
meter-reading save that touches the room. Except for the reading save, it runs for the month of the date
entered **and every later month already billed**, so a backdated entry corrects all of them.

**Backdated return (shared room):** the leaver's *unverified* bills for months after the leaving month are
removed, because they did not live there and the room-mates carry those months. The success message names the
months, and each removed row is written in full to the application log once the save is committed (a refused save
logs nothing and keeps no return remark). Their verified bills are kept.

**Possession date corrected to a later month (shared room):** the occupant's unverified bills for the months
before the new date are removed in the same way. When one of them has a saved reading, the first save changes
nothing: the form comes back naming the months, and the admin has to tick a confirmation and save again.
The Return House form cannot ask, so there the date has to be corrected in Possession for Others first.

**Both are refused**, with nothing saved, when:
- a room-mate's bill for a month that would be removed is verified (save it as draft first);
- nobody else is billed in the room for that month, so its charges would be lost;
- after the re-split a removed month carries less electricity or licence fee than before;
- (date correction) one of the occupant's own bills to be removed is verified.

Deleting an occupant, or moving an unbilled one to another room, is refused in the same way when a verified
bill cannot take their share back (`EstateSharedRoomService::monthsWithLostCharges()`).

**Saving a possession without changing its reading (shared room)** does not touch the closing reading of a bill
that already has a saved one.

**Two meters:** allotting to a shared room with a second meter needs both readings. A blank would be stored as 0
and the room's first bill would start from zero. An occupant entered before the room was shared may have a
blank second reading: editing something else does not ask for it, and the meter opens at the first reading
recorded for it on a possession (theirs, or else a room-mate's). This is worked out when the next reading is saved
(`EstateSharedRoomService::neverReadMeterOpenings()`) and is not copied onto the occupant's earlier bill. So it
also holds when that bill is verified, and when a mistyped joining reading is corrected before the next reading.
A reading entered as 0 is a real 0, and the meter is billed from it.

Example: HA-01 has licence 11760, water 20 and 300 units in November, and A and B live there all month.
Each pays 5880 + 20 + slab(300)/2. If C also lives there, each of the three pays 5880 + 20 + slab(300)/3.


### 4.1 Water charge in a shared room — set by the Estate admin (2026-12-15)

Decided with the Estate section: water in a shared room is **per occupant, not split**, and the admin sets it by hand.

- **Where:** Generate Estate Bill for Other → Show. On a shared-room bill that is not yet verified, the
  Water Charge cell is an input with a **Save** button. Non-shared rooms and verified bills stay read-only.
- **What Save does** (`EstateController::updateSharedRoomWaterChargeForOther`, route
  `admin.estate.generate-estate-bill-for-other.water-charge`). Example: 3 people share a room and the
  admin enters 10 on one bill.
  - Every room-mate's bill for the **same bill month** gets 10, as long as it is not yet verified. Other months are not touched.
  - A room-mate's bill that is already **verified** keeps its amount, and the message names it.
  - **Define House** `water_charge` for the room becomes 10, so later bills use it. If a later month of the
    room already has a saved reading, Define House is left alone and the message says so: the correction is
    for that month only.
  - The bill on which Save was pressed must itself be unverified. If it is verified, the request is refused (422).
- **0 is allowed** and stays 0: a later re-split keeps it, and the bill lists of a shared room show 0 rather than
  the Define House amount. (In a room that is not shared, 0 still means "use Define House".) When a room is made
  shared in Define House, its older bills holding 0 get the amount they showed until then written on them, verified
  ones included, so what they show does not change. This is logged. Setting `max_occupants` directly in the
  database skips this step.
- **Audit:** each changed bill row and the Define House change are written to the application log.
  This is the same channel as `logEstateBillChargeChange`.
- **Side effect to know:** a later month that has only a new occupant's joining entry (no reading yet) picks up
  the new Define House amount when it is next split or read.


### 4.2 Allot several occupants to a shared room in one save (2026-12-15)

Possession for Others → Add. Pick the room first (Campus → … → House No.).

- **Shared room with free places:** Requester Name becomes a multi-select. It is capped at the free places
  (capacity − active occupants), so with 3 places and 1 taken, up to 2 can be picked. Allotment date,
  possession date and meter reading are entered once and used for everyone, because the room has one meter.
- **Non-shared room, or Edit:** the single-requester form, unchanged.
- **One-by-one still works:** someone who moves in later is added the usual way into a remaining free place.
- **Each person still gets their own possession row and initial bill row.** Bills, Return House, room change
  and history stay per person. That month's bills are re-split once, after everyone is added.
- **All-or-nothing:** nobody is allotted if any of these is true, and the message says why:
  - a selected requester already has an active possession;
  - more people were picked than places are free;
  - several people were picked for a room that is not shared.

  The dropdown already hides requesters with an active possession, so the first case only arises from a
  stale page. The room row is locked while saving, so two admins filling the last places at the same time
  cannot overfill the room.
- Code: `EstateController::storeSharedRoomPossessions()`, reached from `storePossession()` when the form sends
  `estate_other_req_pks[]`. The form JS is `setRequesterMode()` in `estate_possession_view.blade.php`.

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
  - If billing has started on the possession (more than the initial row, any verified bill, or a meter reading saved on the initial row), the old possession is **closed**. That means `return_home_status = 1` and the move date goes into `current_meter_reading_date`. A **new possession** is then created for the new room. Old bills stay on the old possession with the old room.
  - If no bill exists yet (one unverified initial row with no reading saved), the edit is treated as a correction and updates in place, as before.
  - **The move date must be real.** It is the form's Possession Date. The edit form clears the old room's date and readings when another room is picked. The save is refused if the date is on or before the previous possession date, or (shared room) before a month already billed to this employee; the message names those months. To record an earlier move, use Return House with the real date, then allot the new room.
  - *Operational rule:* save the old room's final meter reading **before** changing the room.
- **Room change, LBSNAA** (change request → Allot → Add Possession): the old room's last bill row is no longer overwritten. The new room gets its own reading row. When a reading is saved, it is never moved onto the other room's row for the same month.
- **Delete possession (Others):** refused once bills exist (same as LBSNAA). A possession with only the unverified initial row and no reading saved can still be deleted; that row is deleted with it and a shared room is re-split.
- **Re-allotment:** a requester whose possession was returned can be allotted again. Only an **active** possession blocks a new one.
- **History screens** now include returned and room-changed possessions:
  - My Estate Bill (Others part)
  - Generate Estate Bill for Other
  - List Meter Reading (both chains)
  - Bill Report Grid (both chains)
- **Unchanged:** operational screens still show active possessions only. These are Update Meter Reading, Pending Meter Reading and House Status. Readings cannot be entered for a returned possession.

---

### Access

Allot / edit / Return House (`storePossession`), Mark Return, Verify Selected, Save As Draft and the Generate
Estate Bill for Other page and its data need
`isEstateAuthority()` (Estate Admin or Super Admin), like delete, meter reading and water charge.
Adding or moving someone locks the room's `estate_house_master` row, so two admins cannot overfill it.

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

- **Occupied status:** editing an occupied room in Define House saves its status as Occupied. A shared room that people already live in is still offered, and takes the next occupant until it is full; each gets a possession of their own. A room that is not shared, or is under renovation, is refused as before.
- **A second meter added in Define House after an occupant's bill was made does not appear on Update Meter Reading of Other**, so it is not billed. The bill holds 0 for that meter, and the list falls back to Define House only when it holds null (`computeMeterReadingListOtherPayload()`). Later bills copy the 0. Rooms that are not shared are affected too; not changed here.
- A second reading that was left blank and is then entered on **Update Meter Reading**, when no room-mate has a reading for that meter either, is still billed from zero, as before.
- The 3 orphaned Others bills (`estate_month_reading_details_other` rows whose possession was deleted) need a manual decision. They can only be re-linked if Estate knows whose they were.
- Equal split is by head count, not by days. Someone who joins on the 25th pays a full equal share for that month. This is the agreed rule.
- Someone who moves between rooms in the middle of a month pays a full share in both rooms for that month.
- `estate_month_reading_details_other` has no consume-unit columns, so a shared bill shows the room's readings. The amount on each bill is the occupant's share.
