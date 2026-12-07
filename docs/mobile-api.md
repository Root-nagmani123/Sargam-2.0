# Sargam Android app: server endpoints

The app uses the web session. Each endpoint below sits behind the `web` middleware group (session, CSRF, `BindSessionToUserAgent`, `LogoutClosedAccount`, `AppRememberedLogin`) and `auth`, unless it says otherwise. There is no token API and no Sanctum.

Requests from the shell send `Accept: application/json` and `X-Requested-With: XMLHttpRequest`, plus `X-CSRF-TOKEN` on POST. A signed-out request answers `401` (or `419` for an expired CSRF token), and the shell then opens `/app/login`.

## New endpoints

### `GET /app/login` (`app.login`), guest

The app's login page. A signed-in user is redirected to `/app`. The page sets `url.intended` to `/app` when nothing else is pending. It posts to the existing `POST /login` (`post_login`).

### `GET /app` (`app.home`)

The shell, rendered as HTML. Profile details come from the session user.

### `GET /app/api/home?category=<sidebar_categories.id>` (`app.api.home`)

The dashboard cards for one module, without figures. `UserController::appDashboard` reuses the web dashboard's `assignedDashboardCards()` (role, module and the user's own layout) and `dashboardStatCards()` (gated cards). A missing or unknown `category` means Home.

```json
{
  "module":  { "id": 4, "slug": "academics", "name": "Academics" },
  "modules": [ { "id": 1, "slug": "home", "name": "Home" }, { "id": 4, "slug": "academics", "name": "Academics" } ],
  "cards": [
    { "key": "my_mess_bills_unpaid", "label": "My Mess Bill", "icon": "receipt_long",
      "link": "https://…/admin/mess/my-bills", "show_count": true, "actionable": true }
  ]
}
```

`modules` holds Home plus each module where the user has at least one card. `icon` is a Material Symbols name. `link` may be null (a card that opens nothing).

### `GET /app/api/modules` (`app.api.modules`)

The menus the user may open (`MenuService::getAppMenus()`), using the same permission rule as the web sidebar. A sidebar-privileged user (Super Admin) gets every menu. A user with no role gets `[]`.

```json
{ "modules": [ { "name": "Setup", "slug": "setup", "groups": [
  { "name": "Masters", "icon": "database", "menus": [
    { "name": "Faculty", "icon": null, "url": "https://…/#", "external": false, "children": [
      { "name": "Faculty Master", "icon": null, "url": "https://…/faculty", "external": false } ] } ] } ] } ] }
```

A `url` ending in `#` is a container with no page of its own. `external` is true for `target="_blank"` menus.

### `GET /app/api/notifications` (`app.api.notifications`)

The signed-in user's own bell notifications (`receiver_user_id = user_id`), the newest 50. As on the web bell, users with the Admin role see the last 10 days.

```json
{ "unread": 2, "items": [
  { "id": 1, "title": "Leave approved", "message": "…", "type": "leave", "module": "Leave",
    "is_read": false, "created_at": "2026-12-07T10:00:00+05:30", "when": "2 hours ago" } ] }
```

## Existing endpoints reused (unchanged)

| Endpoint | Used for |
|---|---|
| `POST /login` (`post_login`) | Sign-in. App requests are remembered (see `docs/mobile-security.md`) |
| `POST /logout` (`logout`) | Sign out. Its redirect to `/` sends the app to `/app/login` |
| `GET /dashboard/cards?category=` (`admin.dashboard.cards`) | Card figures (`counts`). The other fields are HTML and are ignored |
| `POST /admin/notifications/mark-read-redirect/{id}` | Mark one notification read and get `redirect_url`. Checks ownership |
| `POST /admin/notifications/mark-all-read` | Mark all of the user's notifications read |
| `POST /file-link` | Short-lived link for opening a file in the phone's browser (existing viewer) |
| Every page a card, menu or notification links to | Opened as a normal page, with its own middleware and permission checks |

## Changed behaviour of existing routes

| Route | Change |
|---|---|
| `GET /` (`login`) | App requests are redirected to `/app/login`, keeping any flash message. Browsers are unchanged |
| `POST /login` | App requests sign in with "remember me". Browsers are unchanged |
| any `auth` route under `/app` | A guest is sent to `/app/login` instead of `/` |
| `POST /admin/notifications/mark-read/{id}` | **Fix:** now marks only the caller's own notification. It used to mark anyone's (audit S4) |
| pages using `admin.layouts.master` or `timetable` | In the app only: web chrome hidden, app bar added |

## Errors

The new JSON endpoints use Laravel's defaults: `401` signed out, `419` CSRF, `403` refused, `500` with no details when `APP_DEBUG=false`. The shell shows its own messages (no connection, timeout, something went wrong) with Retry, never the server's text.
