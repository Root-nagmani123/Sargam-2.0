# Sargam Android app: repository audit

Phase 1 of the mobile app work. Read-only: nothing was changed to produce this document.
Audited on 2026-12-07 at commit `f27362016` (branch `main_responsive`).

## 1. Summary

- Sargam is a server-rendered Laravel 9 app with about 1,500 web routes and about 500 Blade pages. All of them sit behind a cookie session.
- There is no data API. `routes/api.php` has two endpoints, neither for users. Sanctum is installed but not wired up.
- An Android app already exists. It is a plain WebView wrapper kept outside this repo, and the server recognises it (`App\Support\FileLink::isAppWebView`).
- The per-user logic a mobile home screen needs already exists: dashboard cards, the permission-filtered menu and per-user notifications. It returns HTML today, not data.
- Roles are partly kept in the session (`user_roles`, and the pseudo-role `Student-OT`). A token-based client would lose them unless they are rebuilt.
- Several security problems should be fixed before any mobile release (section 9).
- This machine has no Java and no Android SDK, so it cannot build an APK yet. `vendor/` is not installed either, so the PHP tests cannot run here.

## 2. Backend

| Item | Finding |
|---|---|
| Framework | Laravel 9 (`laravel/framework ^9.0`), PHP ^8.2 (local: 8.2.12 via XAMPP) |
| Database | MySQL |
| Modules | `nwidart`-style `Modules/` folder: ECM, GuestTaClaim (enabled), Protocol. Each has its own layout |
| Routes | `routes/web.php` (2,155 lines) plus `master.php`, `fc_route.php`, `fc_registration.php`, `gyan.php`, `ldap_poc.php` |
| API routes | `routes/api.php`: `get-building` (public) and the Gyankosh feed (`EnsureKnowledgeFeedKey`). Nothing for users |
| JSON in web routes | About 950 `response()->json` calls in 121 controllers, all session and CSRF based |
| Cache / session | `file` driver for both (local `.env`); `predis` installed |
| PDF / Excel | dompdf, mpdf, maatwebsite/excel. About 17 download/export routes |
| File storage | `local` / `public` disks. The Azure flysystem packages are installed but not configured |

## 3. Frontend

- **No working build step.** `package.json` runs Laravel Mix, but no Blade file calls `mix()` or `@vite`, so the compiled bundle in `public/js/app.js` is never loaded. `vite.config.js` is unused.
- Real assets are hand-written files in `public/css`, `public/js` and `public/admin_assets`, loaded with `asset()` plus a `?v=filemtime` cache-buster. Several libraries come from CDNs.
- **Libraries:** Bootstrap 5.3 (theme bundle `admin_assets/css/styles.css`, JS 5.3.6 from CDN), jQuery 3.7.1, DataTables 1.13.8 with Responsive and Buttons (CDN), select2, jquery-validate, jquery-steps, FullCalendar, SweetAlert2. No Vue or React.
- **UX4G** is a local file, `public/admin_assets/css/accesibility-style_v1.css`. Only the timetable and FC layouts load it. The main admin layout (about 495 pages) does not.
- **Design tokens:** `--ds-*` custom properties in `public/css/sargam-app.css:26`, documented in `docs/design.md`. Primary `#004384`, secondary `#b12923`.
- **Icons and fonts:** Material Symbols and Material Icons (self-hosted), Bootstrap Icons and Tabler (CDN), Montserrat and Noto Sans (Google CDN).
- **Brand assets:** `public/admin_assets/images/logos/` (`logo.svg`, `logo-icon.svg`, `white-logo.svg`, `logo_new.png`, `favicon.ico`) and `public/images/lbsnaa_logo.jpg`. There is no dedicated Sargam app icon.

### Layouts

| Layout | Used by | Notes |
|---|---|---|
| `admin/layouts/master.blade.php` | About 495 views, every signed-in role | Header tabs, sidebar, `?embed=1` hides the chrome (`:119-135`) |
| `admin/layouts/timetable.blade.php` | 4 OT / student views | Loads UX4G |
| `fc/layouts/master.blade.php` | 31 Foundation Course views | Loads UX4G |
| `layouts/app.blade.php` | Login and auth pages | Loads `mobile-responsive.css` |

### Mobile work already in place

- Mobile bottom tab bar built from the permission-filtered `$sidebarMenus` (`header_new.blade.php:294-309`) and a mobile account menu (commits `d6605bc38`, `9221b11e2`).
- The login page scrolls on phones, so the keyboard no longer hides the button (`63f321228`).
- `public/js/table-stack.js` turns `.programme-dt-table` rows into labelled cards below 576px.
- **In-app file viewer** (`partials/app-file-links.blade.php`, last two commits): inside the app, PDFs, images and print views open in a full-screen viewer (pdf.js in `public/vendor/pdfjs`). Downloads go through a 5-minute, single-URL link (`POST /file-link`, `App\Support\FileLink`, `ApplyFileLink` middleware).

### Lists, forms and modals

- Lists use yajra DataTables server-side: 73 DataTable classes, about 97 views. House list design is in `docs/new-design-index-page.md`.
- About 176 views use Bootstrap modals.

### Tests

- PHPUnit: 232 feature and 47 unit test files.
- Playwright (`tests/e2e`, about 14 specs): desktop 1366x768 only, no mobile viewport.

## 4. Authentication

| Flow | Where | How |
|---|---|---|
| Main login (staff, faculty, OTs) | `Auth\LoginController::authenticate` (`web.php:164`) | `user_credentials` table (`App\Models\User`). Students (`user_category = S`) check a bcrypt `jbp_password`; everyone else uses LDAP (`Adldap::auth()->attempt`). Lockout after 5 failures for 15 minutes plus `throttle:login`. No captcha, no "remember me" |
| Local development | same, `:81` | When `APP_ENV=local`, any username signs in with no password |
| FC trainee login | `FrontPageController::verifyLogin` (`fc_route.php:163`) | Captcha, password AES-encrypted in the browser, staged session via `Auth::setUser` (not `Auth::login`). `fc.auth` checks `session('fc_user_id')` |
| FC OTP | `FcOtpService` | Registration, forgot password, password change |
| Moodle token | `Authenticate.php:40-90` | Any `auth` route accepts `?token=` (AES-encrypted username) |
| Logout | `GET /logout`, `GET /fc/logout` | |

- **Session** (`config/session.php`): `file` driver, 30-minute lifetime, `expire_on_close` true, `same_site` lax.
- `BindSessionToUserAgent` logs the user out if the User-Agent changes. A WebView keeps a fixed User-Agent, so it is unaffected. A native HTTP client with a different User-Agent would be logged out.
- Login answers with redirects and flash messages, not JSON.

### Sanctum

- Installed but unused. `HasApiTokens` is on `User`, and the `personal_access_tokens` migration exists.
- `config/sanctum.php` is the default (no expiry). There are no `auth:sanctum` routes and no `createToken` calls.
- The stateful middleware is commented out (`Kernel.php:94`).

## 5. Authorization

- Spatie `laravel-permission` (`HasRoles`). There are no Gates and no Policies (`AuthServiceProvider` is empty).
- Checks go through helpers and middleware:
  - `hasRole()` (`app/helpers.php:841`) reads session `user_roles` first. That is where the OT pseudo-role `Student-OT` lives (`LoginController.php:169-175`).
  - `hasMenuPermission()` (`:1096`) and `isSidebarPrivilegedUser()` (`:925`).
  - `EnsureMenuPermission` (`menu.permission`): Super Admin passes; other users need the permission named in `menus.permission_name`.
  - About 10 `Ensure*` middlewares (`member.pii`, `member.record`, ...).
- **Consequence:** anything that runs without the web session (a token API) must rebuild `user_roles` and `Student-OT`, or OT cards and menus disappear.

## 6. Dashboard

- `/dashboard` is `UserController::dashboard` (`web.php:263`, `UserController.php:168-376`). One dashboard per header module, chosen with `?category=<sidebar_categories.id>`; unknown values fall back to Home (`DashboardCard::resolveModule`).
- Other dashboards: `/faculty_dashboard` (`web.php:1455`), FC `/fc-reg/dashboard`, and those of the Protocol and GuestTaClaim modules.
- **Dynamic cards** are database-driven:
  - `dashboard_cards` (key, label, Material Symbols icon, colour, sort order).
  - `role_dashboard_cards` (role, card, module).
  - `user_dashboard_layouts` (each user's own order and hidden cards).
  - Filtering: `DashboardCard::scopeAssignedTo`, `gatedCardVisibility()` (OT, faculty, Security, Mess) and the user layout, applied in `UserController::assignedDashboardCards` (`:420`).
- **Card values:** `UserController::dashboardCardDefinitions()` (`:527-736`) maps each key to a count closure and a link. `dashboardStatCards()` (`:469-519`) already produces `{key, label, icon, color_class, link, count, count_failed, show_count, actionable}`. That is the mobile card shape.
- **Existing JSON:** `GET /dashboard/cards?category=` returns `counts` as data; its `grid`, `hero` and `queues` fields are HTML. `POST` and `DELETE /dashboard/layout` take plain JSON.
- **First-card preview already exists:** on a non-Home module the page previews the first linked card in an iframe with `?embed=1` (`partials/module-preview.blade.php`). Example: "My Mess Bill" links to `admin.mess.my-bills.index` through `ProcessMessBillsEmployeeController::dashboardMyUnpaidCount()`.
- Panels (keys starting with `widget_`): notices, admin summary, campus tweets, today's classes, house performance, birthdays, calendar.

## 7. Menu and modules

- Header tab (`SidebarCategory`), then `MenuGroup`, then `Menu`, with children via `parent_id`.
- `App\Services\SidebarMenu\MenuService::getMenus()` (`:623`) returns the current user's permission-filtered tree with URLs resolved (`MenuUrlVariables`). It is shared with all views as `$sidebarMenus` (`AppServiceProvider.php:120-130`), so it is the natural source for a mobile module launcher.
- Catch: Super Admin and users with no roles go through `mapCategoriesForNav` (`:772`), which strips the menus, so a data version needs that branch handled.
- Rule: a non-admin sees a menu only if its exact `permission_name` is one of their permissions. An empty `permission_name` means hidden.
- The global structure is cached (`fc_sidebar_structure`, 600 s). Nothing per user is cached.

## 8. Notifications, profile, files

- **Bell notifications:** `notifications` table, one row per receiver, with `is_read`. Logic lives in `App\Services\NotificationService`. Endpoints (`web.php:1465-1476`): `GET admin/notifications/panels` (unread count plus HTML), `POST mark-read-redirect/{id}` (checks ownership), `POST mark-all-read`.
- **Notices:** `notices_notification` plus `NoticeAudienceMap`. Audience is resolved by `notice_feed_query_by_role()`. `NoticeBellNotifier` creates the bell rows. Notices have no read tracking of their own.
- **Push:** no FCM, Firebase or web-push code anywhere.
- **Profile:** `MemberController::editProfile` (`/member/profile/edit`). It covers employees only (`member.record`) and has a multi-step AJAX form. Password change is at `/change_password`. OTs have no self-profile page.
- **Files:** uploads use the `public` disk. Downloads and print views use the `FileLink` hand-off described in section 3.

## 9. Security findings

Fix these before a mobile release. They are not mobile-specific, but an app widens their reach.

| # | Severity | Finding | Where |
|---|---|---|---|
| S1 | Critical | Two hard-coded master passwords in production login: one for every student, one that skips LDAP for every other account, Super Admin included | `LoginController.php:124`, `:133` |
| S2 | Critical | The Moodle `?token=` login falls back to a hard-coded AES key when `MOODLE_SHARED_KEY` is unset, so anyone can forge a login token for any user | `Authenticate.php:58` |
| S3 | High | `.env` was committed in the past (`86eb6e81d`, `9399f2a48`; removed in `a64f7c412`). Every secret from that time must be treated as leaked and rotated | git history |
| S4 | Medium | `POST admin/notifications/mark-read/{id}` does not pass the user id, so any signed-in user can mark anyone's notification as read | `NotificationController.php:59-62` |
| S5 | Medium | FC OTPs are written in plain text to `fc_otp_logs` | `FcOtpLogger.php:10-12` |
| S6 | Medium | LDAP has a fallback host IP, with SSL and TLS off by default | `config/ldap.php:50` |
| S7 | Info | The local `.env` has `APP_DEBUG=true` and `APP_ENV=local` (passwordless login). It is correct for development but must never be deployed | `.env` |

Already in good shape: CSRF on every web POST (`$except` empty on purpose), a `SecurityHeaders` middleware (CSP with `frame-ancestors 'self'`, HSTS, no-store), session ID rotation at login, login lockout, and `.env` now gitignored.

## 10. Mobile risks

1. **Scale.** Most of the app's functions live in about 500 server-rendered pages and 176 modals. Rebuilding every module as a native screen is not realistic in one project. The app needs native screens for the core flows and a clean way to show the remaining pages.
2. **Session-bound roles.** A token API would lose `Student-OT` and `user_roles`.
3. **Two login systems.** The main login (LDAP or bcrypt) and the FC login (captcha, staged session) work differently.
4. **LDAP.** Staff logins depend on the LDAP server being reachable from the app server, which they already are.
5. **30-minute session that ends when the app closes.** Users would sign in almost every time they open the app. This needs a decision (section 11).
6. **Existing app.** An app is already installed on users' phones. Its package name and signing key decide whether the new build can update it in place.
7. **No Android build tools** on this machine.
8. **UX4G is only partly adopted** (not loaded by the main layout).

## 11. Recommended architecture

**Capacitor app whose shell is served by Laravel, on the same origin as the site.**

```text
Android app (Capacitor: native splash, status bar, back button, push, file and camera plugins)
   |
   | loads https://<sargam-host>/app   (server.url, HTTPS only)
   v
Laravel
   |-- /app/*          new mobile shell: Blade + small vanilla JS, its own layout and tokens
   |                   Home, Modules, Alerts, Profile, More
   |-- /app/api/*      new JSON endpoints over existing services
   |                   (dashboardStatCards, MenuService::getMenus, NotificationService)
   `-- existing pages  shown inside the shell with ?embed=1 (no desktop chrome) for modules
                       that have no native mobile screen yet
```

Why this over a bundled app plus Sanctum tokens:

- It reuses the existing login (LDAP and bcrypt), session, CSRF, `user_roles` / `Student-OT` and every `Ensure*` middleware unchanged. There is no second authentication system to secure, and no roles to rebuild.
- Existing pages keep working inside the app on day one. Modules move to native mobile screens one at a time, and nothing is ever unreachable.
- New endpoints are thin wrappers over services that already filter by user and permission. Authorization stays on the server.

What it costs:

- The app needs the network even to show the login screen. A bundled offline page (Capacitor `server.errorPath`) covers "no connection".
- Capacitor's documentation describes `server.url` as meant for development. It works in production and Google Play accepts it, but this is a deliberate choice, recorded here.
- The session decision (risk 5) still has to be made: for example, a longer lifetime for app sessions only, or "remember me" for the app.

The alternative (a bundled app in `mobile/` plus Sanctum tokens) gives offline start-up and a fully native feel. It also needs a JSON login for LDAP, role rebuilding, CORS and a token-to-session bridge for every page not yet rebuilt. Choose it only if offline use is a requirement.
