# Sargam Android app: security

## 1. Authentication

- The app signs in through the web's own `LoginController::authenticate()`: the same LDAP or bcrypt checks, the 5-failure lockout, `throttle:login`, inactive-employee and closed-account checks, and session ID rotation. There is no second login system and no API token.
- **Session.** The normal Laravel session cookie (HttpOnly, `same_site=lax`, `secure` from `SESSION_SECURE_COOKIE`), 30 minutes idle, as on the web.
- **Staying signed in (app only).** App logins use Laravel's "remember me". The remember cookie is HttpOnly, encrypted, and holds a random 60-character token. Each sign-in gets its own token, stored as a SHA-256 hash in `remember_tokens` (`App\Support\DeviceSessionGuard`), so each device has its own.
  - Its expiry is renewed on every app request, so the sign-in ends after **7 days without use** (`SargamApp::REMEMBER_MINUTES`). The server also refuses a token unused for that long.
  - When the 30-minute session ends, Laravel signs the user back in from the cookie on a fresh session. `AppRememberedLogin` then rebuilds `user_roles` (including `Student-OT`) and signs out an employee who has been made inactive since.
  - Closed accounts are signed out by `LogoutClosedAccount` on every request, remembered or not.
  - Signing out deletes that device's cookie and token only. Signing out on the web or on another phone leaves the app signed in. An approved account deletion deletes all of the account's tokens.
  - A password change made in Sargam (change-password screen, FC reset or OTP change) deletes the account's other app tokens and signs its other browser sessions out on their next request (`LogoutAfterPasswordChange`; FC staged sessions via `FcRosterAuthService`). A password changed in Active Directory outside Sargam ends no app sign-in.
  - Only the app is remembered: a remember cookie used from a client without the `SargamApp` marker is signed out (`AppRememberedLogin`).
- **Session binding.** `BindSessionToUserAgent` still applies. A copied session cookie used from another browser is rejected. In the app, a WebView update (new User-Agent) only replaces the session: the device's remember cookie signs it straight back in.
- **Who gets the long sign-in.** It is chosen by the `SargamApp` User-Agent marker, which any client can send. Sending it only lengthens the sender's own sign-in on their own device. It grants no access. This is accepted, and it is why the marker is used for nothing else.

## 2. Authorization

Unchanged and enforced on the server. Hiding things in the app is presentation, not security.

- Home is the web dashboard itself (`/dashboard`): its cards and panels come from the web's role and module mapping and its gated-card rules, unchanged.
- The module list uses `MenuService`'s permission rule: an exact `menus.permission_name` match, and an empty permission means hidden. Super Admin sees everything, as in the web sidebar.
- Notifications are filtered by `receiver_user_id`.
- Every card, menu, notification and deep link opens an existing route, whose `auth`, `menu.permission`, `member.record` and other middleware still decide.
- Deep links (`sargam://open/<path>`) and `SargamNative.open()` follow same-site paths only (`public/js/app-native.js`) and go through those same checks.

## 3. CSRF

Unchanged. `VerifyCsrfToken` has no exceptions. The shell sends the page's token in `X-CSRF-TOKEN`, and forms carry `@csrf`. An expired token (`419`) sends the app to its login page.

## 4. Storage on the phone

- Only the WebView's cookie store holds the session and remember cookies, in the app's private storage.
- `android:allowBackup="false"`, so neither cloud backup nor `adb backup` copies them.
- The app stores no tokens, passwords or personal data in `localStorage` or files. `sessionStorage` holds two flags (cold-start deep link handled; push token sent for this session).
- **Downloads** (`SargamPlugin.download`) go to the phone's shared Downloads folder through MediaStore, where the user and other apps can open them: that is the point of a download. The plugin only fetches URLs on the configured server, with the WebView's own cookies and User-Agent, and does not follow redirects, so a signed-out request saves nothing instead of saving the login page.

## 5. Network

- Release builds: HTTPS only (`network_security_config.xml`, `cleartextTrafficPermitted="false"`; `allowMixedContent: false`). `environments.js` refuses a non-https server for staging and production.
- Debug builds only (`src/debug/res/xml`): plain HTTP is allowed so they can reach a development server.
- The app loads only the configured server. Links to other sites open in the phone's browser (Capacitor's default). Nothing is added to `allowNavigation`.
- WebView remote debugging is on only when `SARGAM_ENV=development`, and Capacitor logging is off otherwise.

## 6. Android permissions

| Permission | Why |
|---|---|
| `INTERNET` | Load Sargam |
| `POST_NOTIFICATIONS` | Push notifications (Android 13+ asks the user once, after the first signed-in page; refusing only means no pushes) |
| `in.gov.lbsnaa.sargam.DYNAMIC_RECEIVER_NOT_EXPORTED_PERMISSION` | Added by AndroidX, signature-level: only this app holds it. Not shown to users |

Firebase Messaging adds its own (`WAKE_LOCK`, `RECEIVE` for C2DM, `ACCESS_NETWORK_STATE`), none shown to users. File inputs open the system file picker, and downloads go through MediaStore on Android 10+, so no storage permission is requested; Android 9 and below hand downloads to the phone's browser instead. Camera capture is not requested.

**Push notifications.** The phone's FCM token is stored on its remembered sign-in (`remember_tokens.push_token`), so signing out, or a password change that ends that sign-in, also ends its pushes; a token reported dead by FCM (404) is cleared. A browser sign-in is never remembered and cannot register one. Pushes carry the notification's title and the start of its text, marked `visibility: PRIVATE`: a locked phone shows only that a Sargam notification came. Payloads pass through Google's FCM.

For the Play data safety form: the app collects a **device identifier** (the FCM token), for app functionality (notifications), linked to the user, not shared with third parties beyond Google's FCM as a service provider, deleted on sign-out. Everything else is entered into, and stored by, the Sargam server under its existing privacy policy (`/privacy-policy`). Account deletion: `/deletion-account`.

## 7. Logging and secrets

- The app bundle holds no secrets: the offline page, the server URL and `google-services.json` (Firebase's client config, which identifies the project and grants nothing).
- The Firebase **service-account** JSON (`FCM_CREDENTIALS`) can send pushes to every installed app: it lives on the server only, outside the repository and the web root, readable by the PHP user alone.
- Signing keys come from environment variables (`docs/mobile-app.md` §5). Keystores are gitignored.
- The shell shows its own error messages, never server responses or stack traces.

## 8. Must fix before release

These findings come from `docs/mobile-audit.md` §9. They are server issues, but the app makes the server easier to reach.

1. **S1:** remove the hard-coded master passwords in `LoginController` (students; non-LDAP bypass for every other account).
2. **S2:** remove the hard-coded Moodle key fallback in `Authenticate.php`; refuse `?token=` when `MOODLE_SHARED_KEY` is unset.
3. **S3:** rotate every secret that was in the committed `.env` (database, mail, LDAP, APP_KEY, any API keys).
4. Production `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`.

S4 (marking other users' notifications as read) is fixed in this change.

## 9. Dependencies

`npm audit` in `mobile/` reports advisories in `tar` 7.x, which only `@capacitor/cli` uses, to unpack its own bundled templates at build time. The fix exists only in `tar` 8, which the CLI does not support. This is accepted because the code is build-time only and handles trusted input. Check again when upgrading Capacitor.
