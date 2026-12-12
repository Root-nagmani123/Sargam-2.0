# Sargam Android app

The Android app is a Capacitor shell around a mobile interface that Laravel serves at `/app`. Login, session, CSRF, roles and permissions are the web's own. See `docs/mobile-audit.md` §11 for why this design was chosen, and `docs/mobile-security.md` and `docs/mobile-api.md` for the details.

## 1. Architecture

```text
Android (mobile/)                         Laravel (this repo)
+------------------------------+          +-----------------------------------------------+
| Capacitor 8 WebView          |  HTTPS   | /app/login     app login page  -> POST /login |
|  appendUserAgent "SargamApp" | -------> | /app           shell: Modules, Alerts,        |
|  splash, system bars,        |          |                Profile (resources/views/app)  |
|                              |          | /dashboard     Home: the web dashboard        |
|  Back button, deep links     |          | /app/api/*     JSON for the shell             |
|  www/offline.html (bundled)  |          | every other    existing pages, shown under    |
+------------------------------+          |  page          the app's bars (app/partials/topbar, tabbar)|
                                          +-----------------------------------------------+
```

- **The server tells app requests apart** by `SargamApp` in the User-Agent (`App\Support\SargamApp::isApp()`). The marker changes only presentation and sign-in length. It never grants access.
- **Home is the web dashboard** (`/dashboard`, `admin.dashboard`), not a copy of it, so every stat card, panel (Notices, Notifications / Admin Summary, Campus Tweets, Today's Classes, House wise Performance, Today's Birthdays, Calendar), the Pending across modules strip, the OT drive banner, the birthday banner and Customise are there exactly as on the web, and a new card or panel reaches the app with no app change. In the app it gets the home top bar and Home lit in the bottom bar (`admin.layouts.master`, `$sargamAppHome`), plus `app/partials/dashboard-home.blade.php`: module chips in place of the web header's module tabs, the Back button and "Exit Sargam?", and a reload on resume after five minutes away.
- **The shell** (`resources/views/app/shell.blade.php`, `public/js/app-shell.js`, `public/css/app-shell.css`) is one page with the Modules, Alerts and Profile tabs. It reads JSON from the server and opens existing pages for everything else. `/app` with no tab goes on to the dashboard.
- **One design.** The app's own screens are built from the web's markup and load the web's fonts, theme and dashboard styles (`app/partials/head.blade.php`), so they look like the pages the app opens.
- **The same bars on every page.** A white top bar like the web header (`app/partials/topbar.blade.php`: emblem, Sargam 2.0 logo and Search on the app's tabs, Home included; Back, page title and Home on other pages) and a bottom bar with Home, Modules, Alerts and Profile (`app/partials/tabbar.blade.php`), styled in `public/css/app-chrome.css`.
- **Existing pages** (the `admin.layouts.master` and `admin.layouts.timetable` layouts) are shown in the app with the web header, sidebar and tab bar hidden (the same rules as `?embed=1`), between those two bars.
- **The app's page layer.** In the app only, every existing page also gets `public/css/app-pages.css` and `public/js/app-pages.js` (loaded last, by `app/partials/inner-page-end.blade.php`), so pages read like app screens without changing their markup:
  - List tables become labelled cards (`table-stack.js`, which the app points at every `table.table` / `table.dataTable`, including DataTables scrollX and Responsive tables).
  - DataTables lists load more rows as you scroll (append mode: the next page at the table's own page length, earlier rows kept above it) and show "Showing n of N" instead of page numbers. Lists paged by Laravel's paginator keep their page numbers, styled for the app: their pages wire row buttons when they load, so rows fetched later would not work.
  - Filter blocks fold behind a "Filters" button with a count of active filters; the search box stays visible above it.
  - Forms get full-width 44 px controls (16 px text, so Android does not zoom), cards get the app's surface, tabs scroll in one row, and pop-ups (Bootstrap modals) open as bottom sheets.
- **Error pages** (`resources/views/errors/*`) get the same bars in the app (`app/partials/error-chrome.blade.php`), so a 403 or 404 always has Back and Home.
- **Native behaviour** (`public/js/app-native.js`, loaded on every page in the app) uses the plugins Android injects into each page (`window.Capacitor.Plugins`). It covers the splash screen, the Back button, deep links and app resume. When Android has closed the app in the background, the next start reopens the page the user left (within an hour; signed-in pages only, never an error page; the sign-in page forgets it), unless the app was opened from a link or a notification. On resume it first renews the page's CSRF token (`GET /app/api/csrf`, then the meta tag, every `_token` field and jQuery's header): a session that ended while the app was in the background is replaced by the remembered sign-in, and a form submitted with the old token would fail with 419 Page Expired.
- **Files, PDFs and print views** open in the in-app viewer that already existed (`partials/app-file-links`).
- **Downloads.** The viewer's Download button saves the file to the phone's Downloads folder through the app's own plugin (`mobile/android/.../SargamPlugin.java`, `SargamNative.download`), then offers Open. The plugin requests the file with the WebView's cookies and User-Agent, keeps the server's file name (`Content-Disposition`), refuses other hosts, and treats a redirect (signed out, refused) as a failure. Android 9 and below, and APKs built before the plugin, fall back to the short-lived link in the phone's browser (`App\Support\FileLink`).
- **Push notifications.** Every bell notification (`NotificationService::create` / `createMultiple`) is also pushed to the receiver's signed-in phones by `App\Services\PushService` (FCM HTTP v1), after the response and only once the notification's transaction commits. Each push carries its receiver's notification id: tapping it, even with the app closed, marks it read and opens its page through the bell's own `mark-read-redirect` (resolved for whoever is signed in, so the page and its permissions are the web's); with no id or no page it opens Alerts. Pushes also show while the app is open (`presentationOptions` in `capacitor.config.js`). Android 13+ shows its permission prompt by itself only the first time; after that, Profile → Notifications (On / Off · turn on) asks again while Android still allows it, else opens the app's notification settings, and the phone registers as soon as the user comes back. The row shows only in an APK built with push. On the first signed-in page of a session the app asks for the notification permission (Android 13+) and posts its FCM token to `POST /app/api/push-token`, which stores it on that phone's remembered sign-in (`remember_tokens.push_token`): signing out, or a password change that ends the sign-in, ends its pushes. Off until both halves are configured (section 3, Push).
- **Dark mode** follows the phone's setting, also when it changes with the app open. The pages have no dark theme of their own, so the WebView darkens them (algorithmic darkening, `MainActivity`; WebView 105+). Photos and logos are kept as they are, so logos with a white background show as white boxes.

### Screens

| Screen | Source | Notes |
|---|---|---|
| Splash | Android 12+ splash API, `mobile/assets/splash.png` | Hidden as soon as the first page renders (3-second cap) |
| Login | `app/login.blade.php` | Posts to the web's `post_login`. Show/hide password, inline validation, offline check, loading state |
| Home | `admin.dashboard` (the web dashboard) + `app/partials/dashboard-home` | Everything the web dashboard shows for the user's roles: stat cards (two to a row) with figures and "Needs action" tags, every panel, Customise. Module chips switch dashboard (`?category=`); on a module dashboard the Dashboard Preview shows the page a card opens |
| Modules | `app.api.modules` | Header module, then group (accordion), then menu, then child menu. Only what the user may open. Search filters as you type |
| Alerts | `app.api.notifications` | The web bell's notifications. Unread markers (dot plus screen-reader text), mark one or all as read, opens the related page |
| Profile | server-rendered | Name, roles, photo. Edit profile (only when the user may), change password, account deletion, support, privacy policy, sign out, app version |
| Any other page | existing route | Between the app's top and bottom bars |

Every list handles loading (skeletons), empty, error with Retry, offline (banner plus state), and pull-to-refresh. The app refreshes when it returns to the foreground, and sends the user to the login page when the session has ended.

### Android Back button

1. Home (the dashboard): an open pop-up (SweetAlert, modal, sheet, birthday celebration), then a module dashboard back to the Home dashboard, then "Exit Sargam?" (Cancel / Exit). Home never goes back through history.
2. Shell: the search text, then Home.
3. Existing pages: an open SweetAlert, Bootstrap modal or offcanvas, or `<dialog>`; the file viewer; then browser history; then the app home. Back never closes the app from a page.

### Deep links

`sargam://open/<path>` opens `<server>/<path>`, for example `sargam://open/app#alerts`. Any other `sargam://` link opens the app home. Only same-site paths are followed, and the page checks sign-in and permissions as usual. Android App Links (`https://`) are not set up; they need `/.well-known/assetlinks.json` on the server and an `autoVerify` intent filter.

## 2. Layout of `mobile/`

```text
mobile/
  capacitor.config.js    app id, name, server URL, plugins (reads environments.js)
  environments.js        SARGAM_ENV -> server URL, with checks (https outside development)
  scripts/write-env.js   writes the build's server into www/env.js and www/offline.html
  scripts/offline.html   the offline page's source: write-env.js builds www/offline.html from it with
                         the server and logo inline (Capacitor fetches the error page's other files
                         from the unreachable server)
  www/                   bundled: offline.html (generated), env.js (generated), index.html, sargam-mark.png
  assets/                icon and splash sources (from the Sargam mark in public/admin_assets/images/logos/logo.svg)
  android/               the Android Studio project (committed; generated files are gitignored)
```

## 3. Setup

Requirements: Node 22+, JDK 21, Android Studio (or the Android SDK command-line tools) with `platforms/android-36` and `build-tools/35.0.0`. Point `ANDROID_HOME` at the SDK, or put `sdk.dir=...` in `android/local.properties` (gitignored).

The Gradle wrapper is pinned to 8.14.3 (`android/gradle/wrapper/gradle-wrapper.properties`). Android Gradle plugin 8.13 does not run on Gradle 9.6+, which is what the Capacitor template set. Raise both together.

```bash
cd mobile
npm ci
cp .env.example .env.development        # then set SARGAM_SERVER_URL
```

| SARGAM_ENV | SARGAM_SERVER_URL | Notes |
|---|---|---|
| `development` (default) | e.g. `http://10.0.2.2:8000` (the emulator's view of the PC) or `http://<PC LAN IP>:8000` | Plain HTTP allowed in debug builds only. WebView debugging on |
| `staging` | `https://...` | HTTPS is enforced at sync time |
| `production` | `https://...` | HTTPS is enforced at sync time |

Set the variable in `mobile/.env.<env>` (gitignored) or in the environment or CI. Nothing is hard-coded.

Laravel side, for local development, on the PC's Wi-Fi address (the phone on the same network; Windows Firewall must allow port 8000):

```bash
php -d zend_extension=opcache -d opcache.enable_cli=1 -S <PC LAN IP>:8000 -t public mobile/scripts/dev-router.php
```

Not `php artisan serve`: it sends no caching headers, so the phone downloaded every script, stylesheet and font again on every page (about 90 files, 7.5 MB, 10 s for the dashboard). `mobile/scripts/dev-router.php` adds cache headers and gzip, and OPcache stops PHP recompiling the framework on every request. Measured on the emulator: dashboard usable in about 3 s instead of 10 s, 9 KB downloaded on a repeat visit instead of 7.5 MB. Without Redis, also set `APP_REDIS_CACHE_STORE=file` for that process, or every dashboard panel waits about 2 s per cache call.

## 4. Build

Every build syncs first. The sync writes the chosen server into the Android project.

```bash
# Debug APK -> android/app/build/outputs/apk/debug/app-debug.apk
SARGAM_ENV=development npm run apk:debug

# Release APK (signed when the signing variables are set, section 5)
SARGAM_ENV=production npm run apk:release

# Release AAB for Google Play -> android/app/build/outputs/bundle/release/app-release.aab
SARGAM_ENV=production npm run aab:release

# Open in Android Studio
npm run open
```

On Windows PowerShell: `$env:SARGAM_ENV='production'; npm run aab:release`.

Install the debug build: `adb install -r android/app/build/outputs/apk/debug/app-debug.apk`.

### Push notifications (Firebase)

1. Create a Firebase project and add an Android app with the package `in.gov.lbsnaa.sargam`.
2. Download its `google-services.json` into `mobile/android/app/` and rebuild. Without the file the build still works and the app simply never asks for push (`SargamPlugin.pushAvailable`).
3. Server: in Firebase, Project settings → Service accounts → Generate new private key. Store the JSON on the server outside the web root, readable by the PHP user only, and set `FCM_CREDENTIALS=/absolute/path/to/it.json` in `.env`. Unset means nothing is sent.
4. Test: sign in on the phone, allow notifications, then create any bell notification for that user (for example a notice). The push arrives within seconds; tapping it opens that notification's page.

### Versions

`android/app/build.gradle`: raise `versionCode` (an integer) and `versionName` for every Play upload. The app id `in.gov.lbsnaa.sargam` cannot change after the first Play release.

### Icons and splash

The sources are in `mobile/assets/`. To regenerate: `npx capacitor-assets generate --android --iconBackgroundColor '#ffffff' --splashBackgroundColor '#ffffff' --splashBackgroundColorDark '#ffffff'`. The current sources come from a raster logo. Replace `assets/*.png` with renders of a vector Sargam mark when one is available.

## 5. Release signing

Signing is read from the environment only (`android/app/build.gradle`):

| Variable | Value |
|---|---|
| `SARGAM_KEYSTORE_FILE` | path to the upload keystore (`.jks`) |
| `SARGAM_KEYSTORE_PASSWORD` | keystore password |
| `SARGAM_KEY_ALIAS` | key alias |
| `SARGAM_KEY_PASSWORD` | key password |

Create the upload key once and store it, with its passwords, in the team's secret store or CI secrets:

```bash
keytool -genkeypair -v -keystore sargam-upload.jks -alias sargam -keyalg RSA -keysize 4096 -validity 10000
```

Use Play App Signing: Google holds the app signing key, and this key only uploads. `.jks`, `.keystore` and `keystore.properties` are gitignored. Never commit them.

## 6. Release checklist

1. Server: the security findings S1 to S3 in `docs/mobile-audit.md` are resolved; `APP_DEBUG=false`; HTTPS with a valid certificate.
2. `SARGAM_ENV=production`, with the production URL.
3. `versionCode` and `versionName` raised.
4. Build the AAB, signed (section 5).
5. Test the internal track on a real device: the acceptance flow in section 8.
6. Play Console: privacy policy URL (`/privacy-policy`), data safety form (`docs/mobile-security.md` §6), account deletion URL (`/deletion-account`).

## 7. Server deployment

- Two migrations, in order: `2026_12_08_100000_create_remember_tokens_table` (per-device remember tokens) and `2026_12_08_110000_add_push_token_to_remember_tokens_table`. Run them before the new code goes live: app sign-ins read and write `remember_tokens`, and fail without it. The table has a foreign key to `user_credentials.pk`.
- Optional, for push: `FCM_CREDENTIALS` in `.env` (section 3, Push), then `php artisan config:clear` (or `config:cache`).
- The new routes are `/app`, `/app/login`, `/app/api/modules`, `/app/api/notifications` and `POST /app/api/push-token`.
- Clear caches after deploying: `php artisan route:clear && php artisan view:clear` (or `route:cache`).
- **Speed on phones** depends on the web server, not the app: every page is loaded from it.
  - Cache static files. Versioned URLs (`?v=<filemtime>`) can be kept for a year; the rest for at least a day. Apache (`public/.htaccess` is not in the repository):
    ```apache
    <IfModule mod_expires.c>
        ExpiresActive On
        ExpiresByType text/css "access plus 1 day"
        ExpiresByType application/javascript "access plus 1 day"
        ExpiresByType text/javascript "access plus 1 day"
        ExpiresByType font/woff2 "access plus 1 year"
        ExpiresByType image/png "access plus 1 week"
        ExpiresByType image/jpeg "access plus 1 week"
        ExpiresByType image/svg+xml "access plus 1 week"
    </IfModule>
    <IfModule mod_deflate.c>
        AddOutputFilterByType DEFLATE text/html text/css text/javascript application/javascript application/json image/svg+xml
    </IfModule>
    ```
  - OPcache on, `APP_DEBUG=false`, `php artisan config:cache route:cache view:cache`, and a working Redis (or `APP_REDIS_CACHE_STORE=file`).
  - HTTPS with HTTP/2 lets the phone fetch the page's files in parallel.
- The remember cookie follows the session cookie's `secure` and `same_site` settings (`SESSION_SECURE_COOKIE=true` in production).

## 8. Testing

- PHP: `php artisan test --filter=MobileAppTest` and `--filter=PushNotificationTest` (FCM faked; needs no Firebase project). It runs against the `.env` database inside a rolled-back transaction, like the rest of the suite.
- Acceptance flow on a device: install, open, splash, login, dashboard (every panel the web shows for that role), change module (Dashboard Preview), Open full page, Back, Modules, open a page and submit a form, Alerts, open a notification, Home, Back, then "Exit Sargam?".
- Widths: 360, 375, 390, 412, 430 and 768. Android 10 and later.

## 9. Troubleshooting

| Symptom | Cause / fix |
|---|---|
| "No internet connection" page at start | The server is unreachable from the phone. Check `SARGAM_SERVER_URL`; emulator → `10.0.2.2`; physical phone → the PC's LAN IP, with the firewall open |
| Blank page or cleartext error in a release build | Release builds are HTTPS only. Use an `https://` server |
| Signed out after a WebView or Chrome update | Expected. The session is bound to the User-Agent (`BindSessionToUserAgent`), which includes the WebView version |
| Web header shows inside the app | The page uses a layout other than `admin.layouts.master` or `timetable` (module layouts: ECM, GuestTaClaim, Protocol; FC pages). Add `@includeWhen(...'partials.app-chrome')` to that layout |
| Inspect the WebView | Debug build, then `chrome://inspect` on the PC |
| No push arrives | In order: the APK was built with `mobile/android/app/google-services.json`; the user allowed notifications (Android settings → Apps → Sargam); the phone's row in `remember_tokens` has a `push_token` (it signed in in the app, not a browser); `FCM_CREDENTIALS` is set and readable on the server; `storage/logs` has no "Push notification not sent" warning |
| Gradle `Connect timed out` while downloading, although the browser and curl work | Java prefers IPv6 on some networks. Set `JAVA_TOOL_OPTIONS=-Djava.net.preferIPv4Stack=true` for the build |
| `The string "--" is not permitted within comments` | An XML comment in `android/` contains `--`. Reword it |
| `The Capacitor CLI requires NodeJS >=...` | Use Node 22+ (Capacitor 8). Capacitor 9 needs Node 24 |

## 10. Not done yet

- **Mobile-specific forms.** Existing forms get the app's sizing and layout (app-pages.css), not a redesign. Rebuild the most-used ones as app screens over time.
- **Lazy loading for Laravel-paged lists** (about 35 pages using `->links()`): needs each page's row buttons wired by delegation (or the page to use DataTables) first.
- **Dark mode is the WebView's, not designed.** No in-app light/dark switch, and logos keep their white backgrounds. A designed dark theme needs the pages to stop forcing `color-scheme: light`.
- **Settings screen.** Not added: there are no app settings with a backend behind them yet.
