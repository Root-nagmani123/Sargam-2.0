# Protocol Module

**No external package required.** This module is a plain, self-contained
Laravel module (folder-based, same pattern as your other Sargam 2.0
modules) for **Guest House**, **Vehicle Pass**, and **Ticket** requests,
with a two-step approval workflow. It does NOT depend on
`nwidart/laravel-modules` — everything is wired up via one service
provider registered directly in `config/app.php` (Laravel 9 style).

```
Employee raises request
        │
        ▼
Protocol Staff reviews  ──► Approve ──► Done (logged)
        │
        └────────────────► Recommend to Manager/Staff
                                   │
                                   ▼
                          Manager reviews ──► Approve / Reject (logged)
```

Every step (raise / recommend / approve / reject) is written to
`protocol_approval_logs`, which is what powers the **History Log** —
who acted, in what role, and on what date.

---

## 1. Add the Modules namespace to Composer autoloading

Open `composer.json` in your project root, find `"autoload" -> "psr-4"`,
and add `Modules\\`:

```json
"autoload": {
    "psr-4": {
        "App\\": "app/",
        "Modules\\": "Modules/"
    }
}
```

## 2. Drop in the module

Copy the `Modules/Protocol` folder from this zip into your project's
`Modules/` directory, then:

```bash
composer dump-autoload
```

## 3. Register the service provider (Laravel 9 style)

Open `config/app.php`, find the `'providers'` array, and add this line
alongside your other application providers:

```php
Modules\Protocol\Providers\ProtocolServiceProvider::class,
```

## 4. Publish the config (optional)

```bash
php artisan vendor:publish --tag=config
```

Copy `Modules/Protocol/Resources/assets/sass/protocol.css` to
`public/modules/protocol/css/protocol.css` (or pull its contents into
your existing Sass/Vite build — it's plain CSS with a handful of
custom properties at the top, no preprocessing required).

## 5. Database tables

The module's migrations are in `Database/Migrations` and are registered by the service
provider, so a normal migrate runs them:

```bash
php artisan migrate
```

`2026_12_29_000003_drop_meter_readings_from_protocol_request_bills` moves the old start/end
meter readings out of `protocol_request_bills` into `protocol_request_bill_meter_readings`
(one row per bill that had them). Rolling back puts them back. Still back up
`protocol_request_bills` before migrating, as for any change to billing data.

**Deploy step: vehicle types.** `vehicle_types` starts empty, and every vehicle booking must name
an active type, so no vehicle can be booked until one is added. Before letting users in, the person
deploying grants `protocol.vehicle_types` to a Protocol administrator, who adds the types at
`/protocol/vehicle-types`. Check that this returns more than zero:

```sql
SELECT COUNT(*) FROM vehicle_types WHERE status = 1;
```

The code expects these tables:

- `protocol_request_batches`, `protocol_request_guests` — one combined-form submission and its guests
- `protocol_requests` — the master table (polymorphic link to the type table, status, current handler)
- `protocol_guest_houses`, `protocol_vehicle_passes`, `protocol_vehicle_legs`, `protocol_tickets`, `protocol_ticket_journeys` — type-specific fields
- `protocol_approval_logs` — the audit trail (action, actor, role, remarks, timestamp)
- `protocol_request_drivers` — one assigned vehicle and driver per approved vehicle request
- `protocol_ticket_files` — private PDF/image files uploaded for approved ticket requests
- `protocol_request_bills` — one generated vehicle or guest-house bill per request
- `protocol_driver_masters`, `protocol_vehicle_masters`, `protocol_caretaker_masters`, `protocol_academy_fare_masters`, `vehicle_types` — admin masters

Vehicle bills store the total km and the per-kilometre rate. Daily vehicle bookings store the
total km and a total price, pre-filled by adding up the academy fare of every place booked
(left blank when any place has no fare).
Guest-house bills snapshot the request's start/end dates and calculate
inclusive calendar days at the total booking price per day.
Protocol Staff can create/update bills from All Requests; requesters can view
them read-only from the Bills tab in My Requests.

Vehicle/driver and guest-house assignments are saved after approval by users with the
configured Protocol Staff role. Ticket requests do not have an assignment step.
A caretaker may serve any number of guest houses, so the assignment form always lists every
caretaker; the guest house in the caretaker master does not limit it.

Ticket file uploads use the private filesystem disk.
Only users with the configured Protocol Staff role may upload those files.

Permission rows are not tables. Run this once on each environment as a deploy step
(it creates rows only, grants nothing, and is safe to re-run):

```bash
php artisan db:seed --class="Modules\Protocol\Database\Seeders\ProtocolPermissionsSeeder"
```

The same seeder creates the empty `Protocol Approver` role. Assign it to the people who
should appear in the "Recommend to" list; until someone holds it, staff can only approve directly.

The seeder gives this role no permissions. After seeding, grant `protocol.recommended_booking` by
hand: to the role on the app's role screen, or to each approver at `/protocol/permissions` (that
screen grants to individual employees, not roles). Without it, approvers still appear
in the "Recommend to" list but get a 403 when they open or decide a request.

Sidebar menus are added from `/sidebar/menus`.

## 6. Roles and access

Access is role-based. Roles carry Spatie permissions (assigned at `/protocol/permissions`
or the app's role screen), and route groups in `routes/web.php` are gated with
`can:<permission>`, or `permission:<a>|<b>` where any one of several is enough:

| Permission | Gives |
| --- | --- |
| `protocol.my_requests` | Raise requests; view and edit requests they raised or are named on (`ProtocolRequestAccess`) |
| `protocol.protocol_requests` | All Requests list, the staff queue, review and decide |
| `protocol.guest_house_booking` / `vehicle_booking` / `ticket_booking` | Which request types appear in the All Requests list |
| `protocol.all_booking` | Every request type in the All Requests list |
| `protocol.recommended_booking` | Recommended Bookings list; All Requests, limited to requests recommended to them |
| `Protocol Approver` role | Appears in the "Recommend to" list; decides requests recommended to them, then returns to All Requests (also needs `protocol.recommended_booking`, granted by hand) |
| `protocol.daily_vehicle_booking` | Raise daily vehicle bookings for any active employee; list, view and edit them |
| `protocol.employee_bill_report` | Employee bill report (PDF / ZIP), for the requests in the user's All Requests list |
| `protocol.driver_master` / `vehicle_master` / `vehicle_types` / `caretaker_master` / `academy_fare_master` / `permissions` | The master and permission screens |

**Decision scope (PR #348 F-002):** whoever holds
`protocol.protocol_requests` may review and decide any pending request from the staff
queue, of any booking type, including one they raised themselves. The booking-type
permissions narrow the All Requests list only; they are not a limit on deciding.
Who may decide is controlled by which roles carry `protocol.protocol_requests`. Narrowing
this (per-type deciding, or blocking self-approval) is a policy change to make in code
deliberately, not a bug fix.

An approver without `protocol.protocol_requests` may decide a request only while it is
recommended to them, and may still open ones they have passed on
(`ProtocolRequestAccess::canDecide()` / `canReview()`). Check what the `Protocol Approver` role
holds on each environment: if it also carries `protocol.protocol_requests`, its holders can decide
any pending request, as described above.

Protocol Staff may recommend or re-recommend a request while it is not approved.
Direct approval remains available only while a request is pending.

`ProtocolRolesSeeder` and `config('protocol.roles')` still exist for the sidebar partial's
`@role(...)` checks; the routes themselves do not use `role:` middleware.

## 7. Layout

Every screen extends the app's `admin.layouts.master` and appears in the app sidebar
through the menus added at `/sidebar/menus`. `Resources/views/layouts/app.blade.php` and
`partials/sidebar.blade.php` are left over from the standalone version; no route renders them.

## 8. Employee identity

A signed-in actor (requester, staff, manager, approver) is identified with
`ProtocolDirectory::employeePkFor()`. Protocol is for employee logins only
(`user_category = 'E'`): a `user_id` is unique only within a category, so any other login's could
equal somebody else's employee number. For an employee login it follows
`User::resolveEmployeePk()`: `employee_master.pk` first, else a unique `pk_old`. A login that resolves to no single employee is
refused (422 when raising a request, 403 when deciding).

## 9. Routes reference

| Route name | URL | Gate |
| --- | --- | --- |
| `protocol.dashboard` | `/protocol` | `protocol.my_requests` |
| `protocol.requests.create` | `/protocol/new` | `protocol.my_requests` |
| `protocol.requests.store` | `POST /protocol/requests` | `protocol.my_requests` |
| `protocol.requests.my` | `/protocol/my-requests` | `protocol.my_requests` or `protocol.daily_vehicle_booking` |
| `protocol.daily-vehicle-booking` / `.store` / `protocol.daily-vehicle-bookings.index` | `/protocol/daily-vehicle-booking(s)` | `protocol.daily_vehicle_booking` |
| `protocol.requests.show` / `edit` / `update` | `/protocol/requests/{id}` | `protocol.my_requests` or `protocol.daily_vehicle_booking`, checked per request |
| `protocol.requests.all` | `/protocol/all-requests` | `protocol.protocol_requests`, `protocol.recommended_booking` or the `Protocol Approver` role |
| `protocol.requests.ticket-files.store` | `POST /protocol/all-requests/{id}/ticket-files` | Configured Protocol Staff role; approved ticket requests only |
| `protocol.requests.ticket-files.index` / `download` | `GET /protocol/requests/{id}/ticket-files[/{file}]` | Request owner or authorized request viewer |
| `protocol.requests.bill.show` | `GET /protocol/requests/{id}/bill` | Request owner or authorized request viewer |
| `protocol.requests.bill.save` | `POST /protocol/requests/{id}/bill` | Configured Protocol Staff role; approved vehicle/guest-house requests only |
| `protocol.approval.queue` | `/protocol/approval/queue` | `protocol.protocol_requests` |
| `protocol.approval.review` / `decide` | `/protocol/approval/queue/{id}...` | Protocol Staff, or the approver the request is recommended to |
| `protocol.employee-bill-report.*` | `/protocol/employee-bill-report` | `protocol.employee_bill_report` |
| `protocol.approval.ticket-details.update` | `PUT /protocol/approval/queue/{id}/ticket-details` | Configured Protocol Staff role; ticket requests only |
| `protocol.approval.assign` | `POST /protocol/approval/queue/{id}/assign` | Configured Protocol Staff role; approved vehicle/guest-house requests only |
| `protocol.recommended-booking` | `/protocol/recommended_booking` | `protocol.recommended_booking` |
| `protocol.manager.queue` / `review` / `decide` | `/protocol/manager/queue/...` | any request permission; only the person the request is recommended to |
| `protocol.driver-master.*` | `/protocol/driver-master` | `protocol.driver_master` |
| `protocol.vehicle-master.*` | `/protocol/vehicle-master` | `protocol.vehicle_master` |
| `protocol.vehicle-types.*` | `/protocol/vehicle-types` | `protocol.vehicle_types` |
| `protocol.caretaker-master.*` | `/protocol/caretaker-master` | `protocol.caretaker_master` |
| `protocol.academy-fare-master.*` | `/protocol/academy-fare-master` | `protocol.academy_fare_master` |
| `protocol.permissions` | `/protocol/permissions` | `protocol.permissions` |

`php artisan route:list --path=protocol` is the source of truth.

## 10. SMS notifications

`ProtocolSmsNotificationService` texts the main guest and the requester when a vehicle is
assigned, a request is rejected, or tickets are uploaded. A failed SMS is logged and never blocks
the request; each one waits at most 5 seconds for the gateway (`timeout` in `config/gupshup.php`).
Saving an unchanged vehicle assignment again sends nothing. The default driver only writes to the log; set `SMS_DRIVER=gupshup`,
`GUPSHUP_USERID` and `GUPSHUP_PASSWORD` to send. `php artisan protocol:sms-test --to=<mobile>`
sends the three templates for real.

## 11. Not built yet

- **Email notifications**, and SMS on approval without a vehicle assignment.
- **Vehicle categories** — the routes are disabled until their table exists.
