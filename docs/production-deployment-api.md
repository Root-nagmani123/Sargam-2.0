# ज्ञानकोश (Gyankosh) Notice Feed API — Production Deployment

## 1. Overview

The ज्ञानकोश (AI Platform) server calls two Sargam APIs:

- `published-notices` returns a single ZIP holding one day's notice documents and a `manifest.json` that
  describes each document;
- `expired-notices` returns a JSON list of notices whose expiry date has passed, so ज्ञानकोश can withdraw
  them (section 6.4).

Both are pull-only: Sargam never calls ज्ञानकोश.

## 2. Endpoint

| | |
|---|---|
| Method | `GET` (also answers `HEAD`) |
| URL | `https://sargam2.lbsnaa.gov.in/api/gyankosh/published-notices` (ZIP) |
| | `https://sargam2.lbsnaa.gov.in/api/gyankosh/expired-notices` (JSON, section 6.4) |
| Route name | `api.gyankosh.published-notices`, `api.gyankosh.expired-notices` |
| Controller | `App\Http\Controllers\Api\KnowledgeFeedController@index` / `@expired` |
| Middleware | `api` group (`throttle:api`, 60 requests/min per IP) + `App\Http\Middleware\EnsureKnowledgeFeedKey` |

## 3. Authentication

Every request must carry the feed key as a Bearer token:

```
Authorization: Bearer <feed key>
```

- The key is accepted **only** in the header. It is not accepted in the query string.
- The server stores only the key's SHA-256 (`KNOWLEDGE_FEED_KEY_SHA256`) and compares with `hash_equals`.
  The key itself cannot be recovered from the server.
- Generating a new key and replacing the hash invalidates the old key immediately.

### 3.1 Generating the key (token)

Run this **on the production server**, from the application root (the folder containing `artisan`), as the
user that deploys the application:

```bash
php artisan knowledge:feed-key
```

The command only prints. It writes nothing to `.env` or the database. Output:

```
Key for the AI Platform team — copy it now, it is not stored here:

    sargam-kb-<48 random characters>

Put this line in .env (replacing any existing one), then php artisan config:clear:

    KNOWLEDGE_FEED_KEY_SHA256=<64 hex characters>

The previous key stops working as soon as the hash is replaced.
```

Then:

1. **Copy the key** (`sargam-kb-...`). This is the Bearer token the ज्ञानकोश server sends. It is shown only
   once and cannot be recovered later.
2. **Copy the `KNOWLEDGE_FEED_KEY_SHA256=...` line** into the production `.env`. Replace any existing
   `KNOWLEDGE_FEED_KEY_SHA256` line; there must be only one.
3. **Reload config** so the new hash takes effect:
   ```bash
   php artisan config:cache     # if production caches config
   php artisan config:clear     # if it does not
   ```
4. **Test the key** before handing it over:
   ```bash
   curl -s -o /dev/null -w "%{http_code}\n" -H "Authorization: Bearer <key>" \
     https://sargam2.lbsnaa.gov.in/api/gyankosh/published-notices
   ```
   Expect `200` (requires `KNOWLEDGE_FEED_ENABLED=true`). A `401` means the hash in `.env` does not match
   the key, or config was not reloaded.
5. **Hand the key to the ज्ञानकोश team** over a secure channel. Then clear it from the terminal: close the
   session, or run `history -c` in bash.

Keep the key out of `.env` and source control; only the hash belongs there.

**To rotate the key**, or if it is lost or exposed, repeat steps 1–5. Generating a new key does nothing on
its own: the old key keeps working until its hash in `.env` is replaced and config is reloaded.

## 4. Request

| Parameter | In | Required | Format | Default |
|---|---|---|---|---|
| `Authorization` | header | yes | `Bearer <key>` | — |
| `date` | query | no | `YYYY-MM-DD`, not in the future | today (`Asia/Kolkata`) |

```bash
# today
curl -H "Authorization: Bearer <key>" -o notices.zip \
  https://sargam2.lbsnaa.gov.in/api/gyankosh/published-notices

# a specific day
curl -H "Authorization: Bearer <key>" -o notices.zip \
  "https://sargam2.lbsnaa.gov.in/api/gyankosh/published-notices?date=2026-11-02"
```

On Windows PowerShell use `curl.exe`. Plain `curl` there is an alias for `Invoke-WebRequest`.

## 5. Notice selection

A notice from `notices_notification` is included when **all** of these hold:

| Rule | Source |
|---|---|
| `created_at` falls on the requested date (00:00:00 up to, but not including, 00:00:00 the next day, `Asia/Kolkata`) | `NoticeKnowledgeFeed::createdOn()` |
| `active_inactive = 1` | 〃 |
| `expiry_date` is empty or today or later (an expired notice is never served) | 〃 |
| `document` is set **and** the file exists on the `public` disk (`storage/app/public/...`) | `NoticeKnowledgeFeed::holdBackReason()` |
| `notice_type` is not in `KNOWLEDGE_NOTICE_EXCLUDE_TYPES` (default `Personal`) | 〃 |
| `course_master_pk` is empty, unless `KNOWLEDGE_NOTICE_INCLUDE_COURSE=true` | 〃 |

`display_date` is **not** checked. This has these consequences:

- A past date returns the notices created that day, except those that have since expired or been
  deactivated. Asking again for a past date therefore shows what is still valid.
- A notice created today with a future display date is included today.
- A notice edited after its creation day is not re-sent.
- Notices that have expired are listed by `expired-notices` (section 6.4).

If a notice's file is missing on disk, the notice is left out of both the ZIP and the manifest.

## 6. Response

### 6.1 Success — `200 OK`

| Header | Value |
|---|---|
| `Content-Type` | `application/zip` |
| `Content-Disposition` | `attachment; filename=sargam-notices-<date>.zip` |
| `X-Notice-Count` | number of documents in the ZIP |
| `Cache-Control` | `no-store` |

ZIP contents:

```
sargam-notices-2026-11-02.zip
├── manifest.json
├── office-order-transfers-8585.pdf      ← <title-slug, max 80 chars>-<notice pk>.<ext>
└── ...
```

PDFs are stored without compression. If no notice matches, the ZIP still comes back, holding only
`manifest.json` with `"count": 0`.

### 6.2 `manifest.json`

```json
{
  "external_source": "sargam",
  "date": "2026-11-02",
  "generated_at": "2026-11-02T17:11:24+05:30",
  "count": 1,
  "documents": [
    {
      "external_id": "SARGAM-NOTICE-8585",
      "title": "Office order – transfers",
      "kind": "circular",
      "issued_on": "2026-11-02",
      "issued_by": "Computer Centre",
      "section": "Computer Centre",
      "external_version": "578c112f6525bbbf",
      "file_name": "office-order-transfers-8585.pdf",
      "file_size": 1931423,
      "file_sha256": "e8aa06d8…"
    }
  ]
}
```

| Field | Meaning |
|---|---|
| `external_id` | `KNOWLEDGE_NOTICE_ID_PREFIX` + notice `pk`. Stable identifier |
| `title` | `notice_title` |
| `kind` | `notice_type` mapped by `config/knowledge.php → notices.kind_map` (Office order / Office notice / Service related → `circular`, Course notice → `training`, otherwise `other`) |
| `issued_on` | `display_date` |
| `issued_by`, `section` | Department of the notice creator (omitted if unknown) |
| `external_version` | 16-character hash of the metadata plus the file. Changes whenever either changes |
| `file_name` | Name of the file inside the ZIP |
| `file_size`, `file_sha256` | Size in bytes and SHA-256 of that file, for integrity checks |

Empty fields are omitted from each document entry.

### 6.3 Status codes

| Status | When | Body |
|---|---|---|
| `200` | Valid key; `date` valid or absent | ZIP (6.1) |
| `401` | Key missing or wrong | `{"error":"unauthorized"}` |
| `403` | Key valid, but client IP not in `KNOWLEDGE_FEED_ALLOWED_IPS` (only when that is set) | `{"error":"forbidden"}` |
| `404` | `KNOWLEDGE_FEED_ENABLED` is false | Sargam HTML 404 page, so the feed is not advertised |
| `422` | `date` not `YYYY-MM-DD`, or in the future | `{"error":"invalid_date","messages":{"date":[...]}}` |
| `429` | More than 60 requests/min from one IP | Laravel throttle response |
| `500` | ZIP could not be created in the temp directory | `{"error":"archive_failed"}` |

### 6.4 `expired-notices` — notices to withdraw

```
GET /api/gyankosh/expired-notices[?from=YYYY-MM-DD][&to=YYYY-MM-DD]
Authorization: Bearer <feed key>
```

Same key, middleware, IP allowlist and rate limit as `published-notices`.

| Parameter | Required | Format | Default |
|---|---|---|---|
| `from` | no | `YYYY-MM-DD` | none: every expired notice |
| `to` | no | `YYYY-MM-DD`, not later than yesterday | yesterday (`Asia/Kolkata`) |

`expiry_date` is the last day a notice is shown on Sargam, so a notice counts as expired from the next day.
The list holds notices whose `expiry_date` lies between `from` and `to` (inclusive) and that carry a document.
`Personal` and course notices are left out, as in section 5, because they were never served. Active state
and the file on disk are not checked: a notice that expired and was later deactivated is still listed.

```json
{
  "external_source": "sargam",
  "from": "2026-12-01",
  "to": "2026-12-16",
  "generated_at": "2026-12-17T10:50:04+05:30",
  "count": 2,
  "notices": [
    {"external_id": "SARGAM-NOTICE-7783", "title": "...", "expired_on": "2026-12-01"},
    {"external_id": "SARGAM-NOTICE-7902", "title": "...", "expired_on": "2026-12-01"}
  ]
}
```

`expired_on` is the `expiry_date`. IDs the consumer never received can be ignored. Suggested use: call daily
with `from` = `to` = yesterday, and once without `from` for the full backlog.

| Status | When |
|---|---|
| `200` | JSON above (`count` may be 0) |
| `401` / `403` / `404` / `429` | as in 6.3 |
| `422` | `from`/`to` not `YYYY-MM-DD`, `to` later than yesterday, or `from` after `to` — `{"error":"invalid_date",...}` |

## 7. Configuration (production `.env`)

All values are read through `config/knowledge.php`. Add them to the production `.env` by hand (the repository
has no `.env.example`).

| Variable | Required | Production value | Notes |
|---|---|---|---|
| `KNOWLEDGE_FEED_ENABLED` | yes | `true` | Default `false`, which makes the route return 404 |
| `KNOWLEDGE_FEED_KEY_SHA256` | yes | hash printed by `php artisan knowledge:feed-key` **run on production** | Without it, every call returns 401. Never reuse a key from another environment |
| `KNOWLEDGE_FEED_ALLOWED_IPS` | recommended | comma-separated IPs of the ज्ञानकोश server | Empty means any IP holding the key |
| `KNOWLEDGE_NOTICE_ID_PREFIX` | no | `SARGAM-NOTICE-` (default) | **Do not change after go-live.** A new prefix makes every notice look new to the consumer |
| `KNOWLEDGE_NOTICE_EXCLUDE_TYPES` | no | `Personal` (default) | Comma-separated `notice_type` values never served |
| `KNOWLEDGE_NOTICE_INCLUDE_COURSE` | no | `false` (default) | `true` also serves course-specific notices |

The API also depends on `config/app.php → timezone = Asia/Kolkata`, which already exists. It decides what
"today" and a given date mean.

## 8. Server requirements

| Requirement | Why | Check on the server |
|---|---|---|
| PHP 8.2+ | Project requirement (`composer.json`) | `php -v` |
| **PHP `zip` extension**, loaded for the web server's PHP, not only the CLI | `\ZipArchive` builds the response. It is not declared in `composer.json`, so `composer install` will not detect it missing | `php -m \| grep -i zip`. Section 10, check 6 confirms it under the web server |
| Writable temp directory with free space | The ZIP is built in `sys_get_temp_dir()` and deleted after sending. Its size is about the sum of that day's documents | `php -r "echo sys_get_temp_dir();"` |
| Read access to `storage/app/public/notice_docs/` | Documents are read straight from the `public` disk | existing notice PDFs are readable by the PHP user |

**Not required by this API:**
- database migration;
- new Composer packages;
- frontend build;
- queue worker;
- scheduler;
- `storage:link`;
- outbound network access.

## 9. Deployment steps

**Files that make up the API** (all must be present in the deployed code):

| File | Role |
|---|---|
| `routes/api.php` | Registers both routes behind `EnsureKnowledgeFeedKey` |
| `app/Http/Controllers/Api/KnowledgeFeedController.php` | Validates input; builds and streams the ZIP; returns the expired list |
| `app/Services/Knowledge/NoticeKnowledgeFeed.php` | Notice selection and manifest metadata |
| `app/Http/Middleware/EnsureKnowledgeFeedKey.php` | On/off switch, key check, IP allowlist |
| `app/Console/Commands/KnowledgeFeedKey.php` | `knowledge:feed-key` command (auto-registered from `app/Console/Commands`) |
| `config/knowledge.php` | Feed configuration |

**Steps.**

1. **Check the PHP prerequisites** (section 8) on the production server.
2. **Deploy the code** containing the files above, using the normal release process.
3. **Generate the production key** on the production server:
   ```bash
   php artisan knowledge:feed-key
   ```
   - Copy the printed key; keep it safe until step 9.
   - Copy the printed `KNOWLEDGE_FEED_KEY_SHA256=...` line into production `.env`.

   Full procedure and expected output: section 3.1. Testing the key and handing it to the ज्ञानकोश team
   (3.1 steps 4–5) happen after step 8, once the feed is enabled.
4. **Add the remaining variables** from section 7 to production `.env`. You can start with
   `KNOWLEDGE_FEED_ENABLED=false` and switch it on after step 7.
5. **Refresh config and routes**, matching how production runs:
   ```bash
   # production caches config/routes (bootstrap/cache/config.php exists):
   php artisan config:cache
   php artisan route:cache

   # production does not cache:
   php artisan config:clear
   php artisan route:clear
   ```
6. **Reload PHP** (PHP-FPM / web server) if OPcache does not revalidate files
   (`opcache.validate_timestamps=0`).
7. **Confirm registration** on the server:
   ```bash
   php artisan route:list --path=gyankosh     # two rows: api/gyankosh/expired-notices and published-notices
   php artisan list knowledge                 # knowledge:feed-key
   ```
8. **Enable the feed** if it was left off: set `KNOWLEDGE_FEED_ENABLED=true` and repeat step 5.
9. **Run the verification** in section 10.

## 10. Testing and verification

Use `BASE=https://sargam2.lbsnaa.gov.in/api/gyankosh/published-notices`. If `KNOWLEDGE_FEED_ALLOWED_IPS` is
set, run the checks from a listed IP.

| # | Check | Command | Expected |
|---|---|---|---|
| 1 | Feed off (only if enabled later) | `curl -s -o /dev/null -w "%{http_code}" $BASE` | `404` |
| 2 | No key | `curl -s -w " %{http_code}" $BASE` | `{"error":"unauthorized"} 401` |
| 3 | Wrong key | `curl -s -H "Authorization: Bearer wrong" -w " %{http_code}" $BASE` | `401` |
| 4 | Future date | `curl -s -H "Authorization: Bearer <key>" "$BASE?date=<tomorrow>"` | `422`, `invalid_date` |
| 5 | Bad date format | `curl -s -H "Authorization: Bearer <key>" "$BASE?date=29-11-2026"` | `422` |
| 6 | Today | `curl -s -D - -H "Authorization: Bearer <key>" -o today.zip $BASE` | `200`, `Content-Type: application/zip`, `X-Notice-Count: n` |
| 7 | ZIP content | unzip `today.zip` | `manifest.json` present; `count` = n = number of documents; each PDF opens; `file_sha256` matches each file |
| 8 | Past date | `...?date=<a day with known notices>` | `200`; those notices present |
| 9 | Exclusions | a date with a `Personal` and a course notice | neither appears |
| 10 | IP allowlist (if set) | valid key from a non-listed IP | `403 {"error":"forbidden"}` |
| 11 | Logging | application log (`LOG_CHANNEL`, default `stack` → `storage/logs/`) | `Knowledge feed: archive served` per success; `Knowledge feed: rejected request` for checks 2, 3 and 10 |
| 12 | Temp cleanup | temp directory after several calls | no leftover `gyankosh_*` files |
| 13 | Consumer | ज्ञानकोश server calls with its key | `200`; the consumer reads `manifest.json` |
| 14 | Expired list | `curl -s -H "Authorization: Bearer <key>" https://sargam2.lbsnaa.gov.in/api/gyankosh/expired-notices?from=<last week>` | `200`, JSON; every `expired_on` before today |
| 15 | Expired, bad range | `...expired-notices?to=<today>` | `422`, `invalid_date` |
| 16 | No expired in ZIP | `published-notices?date=<a day whose notice has expired>` | that notice absent |

Use existing production notices for checks 7–9. Do not create test notices in production. Every notice that
matches is served to ज्ञानकोश.

## 11. Security

- **HTTPS only.** Call the production URL over `https`. The Bearer key travels in a header and must not
  cross plain HTTP.
- **Key handling.**
  - Generate the key on production.
  - Hand it over only through a secure channel.
  - Never put it in tickets, email, chat, logs, URLs or source control.
  - Only the hash goes in `.env`.
- **Rotation.** On suspected exposure, run `php artisan knowledge:feed-key`, replace the hash, and refresh
  config (section 9, step 5). The old key stops working at once.
- **IP allowlist.** Set `KNOWLEDGE_FEED_ALLOWED_IPS` to the ज्ञानकोश server's address(es). The app trusts
  `X-Forwarded-For` from any proxy (`TrustProxies::$proxies = '*'`). The allowlist is therefore effective only
  if the application server cannot be reached except through the front proxy/CDN. Make sure direct access to
  the origin is blocked.
- **Data exposure.**
  - Everything in the ZIP leaves Sargam. Keep `KNOWLEDGE_NOTICE_EXCLUDE_TYPES=Personal` and
    `KNOWLEDGE_NOTICE_INCLUDE_COURSE=false` unless wider sharing is intended.
  - Notices with a future display date are served on their creation day (section 5).
- **Kill switch.** `KNOWLEDGE_FEED_ENABLED=false` turns the endpoint into a 404 for everyone.
- **Rate limit.** 60 requests/min per IP via the existing `throttle:api`.
- **Response caching.** `Cache-Control: no-store` is sent. Proxies and CDNs in front of the app must not cache
  `/api/gyankosh/*`.

## 12. Rollback

The API makes no database changes. Rollback is configuration and code only.

| Situation | Action |
|---|---|
| Any problem with the feed (fastest) | Set `KNOWLEDGE_FEED_ENABLED=false` in `.env`, then run `php artisan config:cache` (or `config:clear`). The endpoint returns 404 to everyone |
| Key exposed | `php artisan knowledge:feed-key` → replace `KNOWLEDGE_FEED_KEY_SHA256` → refresh config → send the new key to the ज्ञानकोश team |
| Remove the API entirely | Revert the API code from section 9 in the normal release process, then run `php artisan route:cache` / `route:clear` and `config:cache` / `config:clear`. The `KNOWLEDGE_*` variables can stay or be removed; nothing else reads them |

No data or files need cleaning up. Temporary ZIPs are deleted after each response.
