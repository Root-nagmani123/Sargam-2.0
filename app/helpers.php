<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Auth;


/**
 * Get all employee ids (pk and pk_old) that represent the given user/employee id.
 * employee_master: pk and pk_old both identify the same employee.
 *
 * @param int|string $userId
 * @return array
 */
function getEmployeeIdsForUser($userId)
{
    if ($userId === null || $userId === '') {
        return [];
    }
    $userId = (string) $userId;
    $ids = [$userId];
    if (Schema::hasTable('employee_master') && Schema::hasColumn('employee_master', 'pk_old')) {
        $row = DB::table('employee_master')
            ->where('pk', $userId)
            ->orWhere('pk_old', $userId)
            ->select('pk', 'pk_old')
            ->first();
        if ($row) {
            $ids = array_filter(array_unique([$row->pk, $row->pk_old]));
        }
    }
    return array_map('strval', $ids);
}

/**
 * Resolve the user-identifier column for a given FC table.
 *
 * After the username→user_id migration all FC tables use `user_id`.
 * Before the migration they still use `username` (or `userid` for
 * fc_pre_history / fc_path_report). A static cache avoids repeated
 * Schema::hasColumn() calls within the same request.
 */
function fc_user_col(string $table): string
{
    static $cache = [];
    if (! array_key_exists($table, $cache)) {
        if (fc_schema_has_column($table, 'user_id')) {
            $cache[$table] = 'user_id';
        } elseif (fc_schema_has_column($table, 'userid')) {
            $cache[$table] = 'userid';
        } else {
            $cache[$table] = 'username';
        }
    }
    return $cache[$table];
}

if (! function_exists('fc_user_name_for_id')) {
    /**
     * user_credentials.user_name for an auth id, memoised for the request.
     *
     * Three separate call sites (fc_user_val(), FcImportedProfileLockService::rosterRow()
     * and DynamicFormService's course fallback) each resolved this independently, so a
     * single page render issued the same query three times. They now share one memo.
     */
    function fc_user_name_for_id(int $userId): ?string
    {
        static $memo = [];

        if (array_key_exists($userId, $memo)) {
            return $memo[$userId];
        }

        $name = DB::table('user_credentials')->where('pk', $userId)->value('user_name');

        return $memo[$userId] = ($name === null ? null : (string) $name);
    }
}

if (! function_exists('fc_schema_cache_version')) {
    /**
     * Version marker every schema cache key hangs off. Bumping it invalidates all
     * cached listings at once without needing cache tags (which not every store
     * supports). Memoised per request, so this costs one cache read per request.
     */
    function fc_schema_cache_version(bool $bump = false): int
    {
        static $version = null;

        $key = 'fc_schema_version:'.DB::getDatabaseName();

        if ($bump) {
            try {
                $incremented = Cache::increment($key);
                if ($incremented === false || (int) $incremented <= 0) {
                    // Key absent or the store returned false (e.g. the database cache store):
                    // seed to current+1 rather than resetting to 1, which would collide with
                    // entries already cached under an earlier v1 and serve them stale.
                    $version = ((int) Cache::get($key, 1)) + 1;
                    Cache::forever($key, $version);
                } else {
                    $version = (int) $incremented;
                }
            } catch (\Throwable $e) {
                $version = 1;
            }

            return $version;
        }

        if ($version !== null) {
            return $version;
        }

        try {
            $version = (int) Cache::get($key, 1);
        } catch (\Throwable $e) {
            $version = 1;
        }

        return $version = $version > 0 ? $version : 1;
    }
}

if (! function_exists('fc_schema_cache_key')) {
    /**
     * Cache key namespace for schema introspection, scoped to the connection's
     * database so multiple environments sharing a cache store never collide.
     */
    function fc_schema_cache_key(string $table): string
    {
        return 'fc_schema_cols:'.DB::getDatabaseName().':v'.fc_schema_cache_version().':'.$table;
    }
}

if (! function_exists('fc_schema_columns')) {
    /**
     * Column listing for a table, memoised per request AND cached across requests.
     *
     * Schema::hasTable()/hasColumn() each hit information_schema, which is far slower
     * than a normal indexed read and contends badly under concurrency — a load test
     * showed 24-49 metadata queries per page render, thousands/sec at 200 concurrent
     * users. One cached column listing answers both questions for a table.
     *
     * The cache is invalidated automatically when migrations run (see AppServiceProvider)
     * and by `php artisan cache:clear`.
     *
     * @return list<string>
     */
    function fc_schema_columns(string $table, bool $forget = false): array
    {
        static $memo = [];

        // Runtime DDL (form builder / column manager) must be able to drop the
        // in-request memo too, not just the persistent cache — otherwise code
        // running after the ALTER in the SAME request still sees the old columns.
        if ($forget) {
            if ($table === '') {
                $memo = [];
            } else {
                unset($memo[$table]);
            }

            return [];
        }

        if (array_key_exists($table, $memo)) {
            return $memo[$table];
        }

        $ttl = (int) config('fc.schema_cache_ttl', 86400);

        try {
            // The closure must NOT swallow a Schema:: failure into [] — Cache::remember would
            // then persist that empty array for the full TTL (24h), which fc_schema_has_table()
            // reads as "table does not exist", silently breaking fc_user_col()/report fallbacks
            // for a day. Letting the exception propagate means nothing is cached and the catch
            // below performs a live lookup instead.
            $columns = Cache::remember(
                fc_schema_cache_key($table),
                $ttl > 0 ? $ttl : 86400,
                static fn () => Schema::getColumnListing($table)
            );
        } catch (\Throwable $e) {
            // Cache store unavailable, or the introspection query failed: fall back to a live
            // lookup and never poison the cache with an empty result.
            try {
                $columns = Schema::getColumnListing($table);
            } catch (\Throwable $e2) {
                $columns = [];
            }
        }

        return $memo[$table] = is_array($columns) ? $columns : [];
    }
}

if (! function_exists('fc_schema_has_table')) {
    /**
     * Cached Schema::hasTable(). A table always has at least one column, so an
     * empty column listing means the table does not exist.
     */
    function fc_schema_has_table(string $table): bool
    {
        return fc_schema_columns($table) !== [];
    }
}

if (! function_exists('fc_schema_has_column')) {
    /**
     * Cached Schema::hasColumn().
     *
     * Matches case-insensitively, exactly as Laravel's Schema::hasColumn() does —
     * MySQL column names are case-insensitive and this codebase has real columns
     * that differ in case from the name used in queries (e.g. degree_master.Pk
     * queried as `pk`). A case-sensitive compare would wrongly report them missing.
     */
    function fc_schema_has_column(string $table, string $column, bool $forget = false): bool
    {
        static $lowerMemo = [];

        if ($forget) {
            if ($table === '') {
                $lowerMemo = [];
            } else {
                unset($lowerMemo[$table]);
            }

            return false;
        }

        if (! array_key_exists($table, $lowerMemo)) {
            $lowerMemo[$table] = array_flip(array_map('strtolower', fc_schema_columns($table)));
        }

        return isset($lowerMemo[$table][strtolower($column)]);
    }
}

if (! function_exists('fc_lookup_cache_version')) {
    /**
     * Version marker for cached reference/master-data lookups. Bumping it makes every
     * cached dropdown unreachable at once, so master-data edits publish immediately
     * instead of waiting out the TTL. Memoised per request.
     */
    function fc_lookup_cache_version(bool $bump = false): int
    {
        static $version = null;

        $key = 'fc_lookup_version:'.DB::getDatabaseName();

        if ($bump) {
            try {
                $incremented = Cache::increment($key);
                if ($incremented === false || (int) $incremented <= 0) {
                    // Key absent or the store returned false (e.g. the database cache store):
                    // seed to current+1 rather than resetting to 1, which would collide with
                    // entries already cached under an earlier v1 and serve them stale.
                    $version = ((int) Cache::get($key, 1)) + 1;
                    Cache::forever($key, $version);
                } else {
                    $version = (int) $incremented;
                }
            } catch (\Throwable $e) {
                $version = 1;
            }

            return $version;
        }

        if ($version !== null) {
            return $version;
        }

        try {
            $version = (int) Cache::get($key, 1);
        } catch (\Throwable $e) {
            $version = 1;
        }

        return $version = $version > 0 ? $version : 1;
    }
}

if (! function_exists('fc_flush_lookup_cache')) {
    /**
     * Publish master-data changes to form dropdowns immediately.
     * Call after saving states / districts / languages / qualifications etc.
     */
    function fc_flush_lookup_cache(): void
    {
        try {
            fc_lookup_cache_version(true);
        } catch (\Throwable $e) {
            // Never let cache invalidation break a save.
        }
    }
}

if (! function_exists('fc_schema_cache_forget')) {
    /**
     * Drop cached schema introspection. Called automatically after migrations;
     * pass a table to target one, or nothing to clear everything FC has cached.
     */
    function fc_schema_cache_forget(?string $table = null): void
    {
        // Drop the in-request memo as well, so code running after a runtime
        // ALTER TABLE in the same request sees the new columns immediately.
        fc_schema_columns($table ?? '', true);
        fc_schema_has_column($table ?? '', '', true);

        try {
            if ($table !== null) {
                Cache::forget(fc_schema_cache_key($table));

                return;
            }

            // Bump the version marker so every cached listing becomes unreachable.
            fc_schema_cache_version(true);
        } catch (\Throwable $e) {
            // Never let cache invalidation break a migration/deploy.
        }
    }
}

/**
 * Resolve the correct user-identifier VALUE for a given FC table and userId.
 *
 * Post-migration: all FC tables use `user_id` (integer) → returns $userId.
 * Pre-migration: tables use `username` or `userid` (string) → looks up the
 * username string from user_credentials and returns that.
 *
 * This ensures WHERE clauses, insertions and updateOrCreate calls always use
 * the right type and value regardless of whether the migration has run yet.
 *
 * A static per-request cache is used to avoid repeated DB lookups.
 */
function fc_user_val(string $table, int $userId): string|int
{
    static $usernameCache  = [];
    static $credPkCache    = []; // staged roster pk → resolved user_credentials.pk (or roster pk if not yet migrated)
    $col = fc_user_col($table);

    // Staged /fc/login (Auth id = -fc_registration_master.pk).
    if ($userId < 0) {
        if ($col === 'user_id') {
            // If the trainee has already been migrated to user_credentials, use that pk
            // so that FC form data (fc_pre_history etc.) is stored under the correct id
            // even when they log in via /fc/login after migration.
            $rosterPk = abs($userId);
            if (! array_key_exists($rosterPk, $credPkCache)) {
                $rosterUserName = \Illuminate\Support\Facades\DB::table('fc_registration_master')
                    ->where('pk', $rosterPk)
                    ->value('user_id');
                $credPk = ($rosterUserName !== null && trim((string) $rosterUserName) !== '')
                    ? \Illuminate\Support\Facades\DB::table('user_credentials')
                        ->where('user_name', trim((string) $rosterUserName))
                        ->value('pk')
                    : null;
                $credPkCache[$rosterPk] = $credPk ? (int) $credPk : $rosterPk;
            }
            return $credPkCache[$rosterPk];
        }
        if (! array_key_exists($userId, $usernameCache)) {
            $usernameCache[$userId] = trim((string) (\Illuminate\Support\Facades\DB::table('fc_registration_master')
                ->where('pk', abs($userId))
                ->value('user_id') ?? ''));
        }

        return $usernameCache[$userId];
    }

    if ($col === 'user_id') {
        return $userId;
    }

    // Pre-migration: resolve the username string from user_credentials.
    $name = trim((string) (fc_user_name_for_id($userId) ?? ''));
    if ($name !== '') {
        return $name;
    }

    // Not in user_credentials — the id is a staged roster pk (fc_registration_master.pk),
    // which is what the admin screens pass for a trainee who registered through /fc/login
    // and has not been migrated yet. Their rows in the few still-username-keyed tables
    // (e.g. student_cloth_size_master_details) were written under the roster login name,
    // exactly as the $userId < 0 branch above resolves it. Without this the lookup returned
    // '' and matched nothing, so those sections silently vanished from the profile report.
    //
    // The fallback is deliberately narrow. user_credentials.pk and fc_registration_master.pk
    // are SEPARATE id spaces, so an integer can be a dead credentials pk and, by coincidence,
    // a live roster pk belonging to somebody else. It is therefore only accepted for a roster
    // entry that has NOT been migrated into user_credentials — a migrated trainee is always
    // addressed by their credentials pk, so a roster-pk hit on one is an ambiguous id, and
    // returning '' (the previous behaviour: matches nothing) is the safe answer.
    if (! array_key_exists($userId, $usernameCache)) {
        $rosterName = trim((string) (\Illuminate\Support\Facades\DB::table('fc_registration_master')
            ->where('pk', $userId)
            ->value('user_id') ?? ''));

        $migrated = $rosterName !== ''
            && \Illuminate\Support\Facades\DB::table('user_credentials')
                ->where('user_name', $rosterName)
                ->exists();

        $usernameCache[$userId] = $migrated ? '' : $rosterName;
    }

    return $usernameCache[$userId];
}

/**
 * Folder segment for FC uploads (staged Auth id is negative; paths use roster pk).
 */
function fc_upload_path_segment(int $userId): string
{
    return (string) ($userId < 0 ? abs($userId) : $userId);
}

/**
 * Resolve a stored upload path to an absolute filesystem path (public disk and legacy locations).
 */
function fc_resolve_storage_file_path(?string $path): ?string
{
    if ($path === null || $path === '') {
        return null;
    }
    if (! is_string($path)) {
        return null;
    }
    $path = trim(str_replace('\\', '/', $path));
    if ($path === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $path)) {
        return null;
    }
    $path = ltrim($path, '/');
    if (str_starts_with($path, 'public/')) {
        $path = substr($path, strlen('public/'));
    }
    if (str_starts_with($path, 'storage/')) {
        $path = substr($path, strlen('storage/'));
    }

    if (\Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
        return \Illuminate\Support\Facades\Storage::disk('public')->path($path);
    }

    $candidates = [
        storage_path('app/public/'.$path),
        public_path('storage/'.$path),
        public_path($path),
        storage_path('app/'.$path),
    ];

    foreach ($candidates as $full) {
        if (is_file($full)) {
            return $full;
        }
    }

    return null;
}

/**
 * Public URL for a file stored on the default public disk (storage/app/public) or an absolute URL.
 * Handles DB values like "uploads/user/photo.jpg", "storage/uploads/...", or full http(s) URLs.
 */
function view_file_link($path)
{
    if ($path === null || $path === '') {
        return null;
    }
    if (! is_string($path)) {
        return null;
    }
    $path = trim(str_replace('\\', '/', $path));
    if ($path === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $path = ltrim($path, '/');
    if (str_starts_with($path, 'public/')) {
        $path = substr($path, strlen('public/'));
    }
    if (str_starts_with($path, 'storage/')) {
        return asset($path);
    }

    if (fc_resolve_storage_file_path($path) !== null) {
        return asset('storage/' . $path);
    }

    return asset('storage/' . $path);
}

/**
 * Embed trainee photograph as a data URI for PDF output.
 */
function fc_photo_data_uri(?string $path): ?string
{
    $full = fc_resolve_storage_file_path($path);
    if ($full === null) {
        return null;
    }
    $mime = @mime_content_type($full) ?: 'image/jpeg';
    if (! str_starts_with((string) $mime, 'image/')) {
        return null;
    }

    $binary = (string) file_get_contents($full);
    if (function_exists('imagecreatefromstring')) {
        $src = @imagecreatefromstring($binary);
        if ($src !== false) {
            $w = imagesx($src);
            $h = imagesy($src);
            $maxW = 110;
            $maxH = 140;
            if ($w > 0 && $h > 0 && ($w > $maxW || $h > $maxH)) {
                $scale = min($maxW / $w, $maxH / $h);
                $nw = max(1, (int) round($w * $scale));
                $nh = max(1, (int) round($h * $scale));
                $dst = imagecreatetruecolor($nw, $nh);
                if ($dst !== false) {
                    if ($mime === 'image/png' || $mime === 'image/gif') {
                        imagealphablending($dst, false);
                        imagesavealpha($dst, true);
                        $transparent = imagecolorallocatealpha($dst, 255, 255, 255, 127);
                        imagefilledrectangle($dst, 0, 0, $nw, $nh, $transparent);
                    } else {
                        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
                    }
                    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
                    ob_start();
                    imagejpeg($dst, null, 88);
                    $binary = (string) ob_get_clean();
                    $mime = 'image/jpeg';
                    imagedestroy($dst);
                }
            }
            imagedestroy($src);
        }
    }

    return 'data:'.$mime.';base64,'.base64_encode($binary);
}

function format_date($date, $format = 'd-m-Y')
{
     if (empty($date) || $date == '0000-00-00') {
        return '-'; // or return '';
    }
    return \Carbon\Carbon::parse($date)->format($format);
}

/**
 * Core buyer name for Sale Voucher CLIENT TYPE line (e.g. strip trailing "(Officers Mess)" from the voucher label).
 */
function mess_buyer_core_name_for_client_type(?string $buyerName): string
{
    $name = trim((string) $buyerName);
    if ($name === '') {
        return '';
    }
    $stripped = preg_replace('/\s*\([^)]*\)\s*$/u', '', $name);
    $stripped = trim((string) $stripped);

    return $stripped !== '' ? $stripped : $name;
}

/**
 * Left part of CLIENT TYPE on Sale Voucher category-wise slip: type label + (buyer core, mess client category e.g. Faculty).
 * Course/OT keep category out of parentheses; course name is appended separately as [Course].
 */
function mess_category_wise_client_type_line_base(
    string $clientTypeLabel,
    string $slug,
    string $buyerName,
    ?string $messClientCategoryName
): string {
    $cat = trim((string) $messClientCategoryName);
    $cat = $cat === '' ? null : $cat;

    if ($slug === 'employee') {
        if ($cat !== null) {
            return $clientTypeLabel . ' (' . $cat . ')';
        }

        return $clientTypeLabel;
    }

    if ($cat !== null && ! in_array($slug, ['course', 'ot'], true)) {
        return $clientTypeLabel . ' (' . $cat . ')';
    }

    return $clientTypeLabel;
}

/**
 * Combined bill slip / invoice number (Process Mess Bills & Sale Voucher Report).
 * Format: CB-YYYYMMDD-XXXXX (deterministic per buyer + client type; date is current day).
 */
function mess_combined_bill_slip_no(string $buyerName, string $clientTypeSlug): string
{
    $seed = trim($buyerName) . '|' . $clientTypeSlug;
    $num = abs(crc32($seed)) % 100000;

    return 'CB-' . date('Ymd') . '-' . str_pad((string) $num, 5, '0', STR_PAD_LEFT);
}

/**
 * One buyer-section on the Sale Voucher Report may contain multiple voucher records that share the same slip no.
 * Flatten to display rows and sort by line request date (item issue_date, else voucher issue_date) descending.
 *
 * @param  \Illuminate\Support\Collection<int, mixed>  $sectionVouchers
 * @return \Illuminate\Support\Collection<int, object{kind: string, voucher: mixed, item?: mixed, sortDate: mixed, sortId: int}>
 */
function mess_cw_slip_section_display_rows(\Illuminate\Support\Collection $sectionVouchers): \Illuminate\Support\Collection
{
    $rows = collect();
    foreach ($sectionVouchers as $voucher) {
        $voucherRequestDate = $voucher->issue_date ?? null;
        if ($voucher->items->isEmpty()) {
            $rows->push((object) [
                'kind' => 'empty',
                'voucher' => $voucher,
                'sortDate' => $voucherRequestDate,
                'sortId' => (int) $voucher->getKey(),
            ]);
            continue;
        }
        foreach ($voucher->items as $item) {
            $rows->push((object) [
                'kind' => 'item',
                'voucher' => $voucher,
                'item' => $item,
                'sortDate' => $item->issue_date ?? $voucherRequestDate,
                'sortId' => (int) $item->getKey(),
            ]);
        }
    }

    return $rows->sort(function ($a, $b) {
        $dateA = mess_cw_slip_row_display_date($a);
        $dateB = mess_cw_slip_row_display_date($b);
        $tsA = mess_cw_slip_display_date_timestamp($dateA);
        $tsB = mess_cw_slip_display_date_timestamp($dateB);
        if ($tsA !== $tsB) {
            return $tsB <=> $tsA;
        }

        return $b->sortId <=> $a->sortId;
    })->values();
}

/**
 * Request-date label shown in the Sale Voucher Report table for one display row.
 */
function mess_cw_slip_row_display_date(object $row): string
{
    $voucher = $row->voucher;
    if ($row->kind === 'empty') {
        return $voucher->issue_date
            ? ($voucher->issue_date instanceof \Carbon\Carbon
                ? $voucher->issue_date->format('d-m-Y')
                : \Carbon\Carbon::parse($voucher->issue_date)->format('d-m-Y'))
            : 'N/A';
    }

    $item = $row->item;
    $requestDate = $voucher->issue_date
        ? ($voucher->issue_date instanceof \Carbon\Carbon
            ? $voucher->issue_date->format('d-m-Y')
            : \Carbon\Carbon::parse($voucher->issue_date)->format('d-m-Y'))
        : 'N/A';
    $itemIssueDate = $item->issue_date ?? null;
    if ($itemIssueDate) {
        return $itemIssueDate instanceof \Carbon\Carbon
            ? $itemIssueDate->format('d-m-Y')
            : \Carbon\Carbon::parse($itemIssueDate)->format('d-m-Y');
    }

    return $requestDate;
}

function mess_cw_slip_display_date_timestamp(string $displayDate): int
{
    if ($displayDate === '' || $displayDate === 'N/A') {
        return 0;
    }

    try {
        return \Carbon\Carbon::createFromFormat('d-m-Y', $displayDate)->startOfDay()->timestamp;
    } catch (\Throwable $e) {
        return 0;
    }
}

/**
 * Remark label for a date group (unique voucher remarks merged when same date).
 *
 * @param  string[]  $remarks
 */
function mess_cw_slip_remark_for_date_group(string $displayDate, array $remarks): string
{
    $unique = array_values(array_unique(array_filter(array_map(
        static fn ($r) => trim((string) $r),
        $remarks
    ))));

    if ($unique === []) {
        return '—';
    }

    $text = count($unique) === 1 ? $unique[0] : implode('; ', $unique);

    if ($displayDate !== '' && $displayDate !== 'N/A') {
        return $displayDate . ' → ' . $text;
    }

    return $text;
}

/**
 * Stable per-voucher identity, used to keep one voucher's remark off another voucher's rows.
 */
function mess_cw_slip_row_voucher_key(object $row): string
{
    $voucher = $row->voucher ?? null;
    if (! $voucher) {
        return '';
    }

    $requestNo = trim((string) ($voucher->request_no ?? ''));
    if ($requestNo !== '') {
        return $requestNo;
    }

    return get_class($voucher) . '#' . (string) $voucher->getKey();
}

/**
 * Per-row remark layout: rowspan when consecutive rows belong to the same voucher AND share the same
 * display date. Grouping on the date alone merges distinct vouchers issued on the same day, leaking a
 * remark entered on one voucher onto every other voucher's items in that buyer section.
 *
 * @param  \Illuminate\Support\Collection<int, object>  $displayRows
 * @return array<int, array{show: bool, rowspan: int, remark: string}>
 */
function mess_cw_slip_section_remark_layout(\Illuminate\Support\Collection $displayRows): array
{
    $layout = [];
    $count = $displayRows->count();
    $i = 0;

    while ($i < $count) {
        $displayDate = mess_cw_slip_row_display_date($displayRows[$i]);
        $voucherKey = mess_cw_slip_row_voucher_key($displayRows[$i]);
        $remarks = [];
        $j = $i;

        while (
            $j < $count
            && mess_cw_slip_row_display_date($displayRows[$j]) === $displayDate
            && mess_cw_slip_row_voucher_key($displayRows[$j]) === $voucherKey
        ) {
            $remarks[] = (string) ($displayRows[$j]->voucher->remarks ?? '');
            $j++;
        }

        $span = $j - $i;
        $label = mess_cw_slip_remark_for_date_group($displayDate, $remarks);

        for ($k = $i; $k < $j; $k++) {
            $layout[$k] = [
                'show' => $k === $i,
                'rowspan' => $span,
                'remark' => $label,
            ];
        }

        $i = $j;
    }

    return $layout;
}

/**
 * @deprecated Use mess_cw_slip_remark_for_date_group() via mess_cw_slip_section_remark_layout().
 */
function mess_cw_slip_voucher_remark_display($voucher, ?string $rowDateFormatted = null): string
{
    return mess_cw_slip_remark_for_date_group(
        $rowDateFormatted ?? 'N/A',
        [(string) ($voucher->remarks ?? '')]
    );
}

function createDirectory($path)
{
    $directory = public_path('storage/' . $path);
    if (!file_exists($directory)) {
        mkdir($directory, 0755, true);
    }
}

function safeDecrypt($value, $default = null)
{
    try {
        return decrypt($value);
    } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
        return $default;
    }
}
// function hasRole($role)
// {
//     $user = Auth::user();
//     if (!$user) return false;

//     // Step 1: Check session roles first (Student static role bhi yahi me milega)
//     $sessionRoles = Session::get('user_roles', []);
//     if (in_array($role, $sessionRoles)) {
//         return true;
//     }

//     // Step 2: Check database roles + cache
//     $roles = Cache::remember('user_roles_' . $user->pk, 10, function () use ($user) {
//         return $user->roles()->pluck('user_role_name')->toArray();
//     });

//     return in_array($role, $roles);
// }


function hasRole($role)
{
    $user = Auth::user();
    if (!$user) return false;

    // Session roles take precedence. Students get the 'Student-OT' pseudo-role only
    // in the session (it is never assigned as a Spatie role), and admin/faculty
    // session roles are derived from their Spatie roles at login. Checking the
    // session first keeps both flows working — including Moodle token logins,
    // where the middleware logs the user in and sets user_roles in the session.
    $sessionRoles = Session::get('user_roles', []);
    if (is_array($sessionRoles) && in_array($role, $sessionRoles, true)) {
        return true;
    }

    // Backward-compatible alias: old code may use "SuperAdmin" while DB role is "Super Admin".
    if ($role === 'SuperAdmin' || $role === 'Super Admin') {
        return $user->hasRole('Super Admin') || $user->hasRole('SuperAdmin');
    }

    // Role names the code checks that no role carries, read as the role that does:
    // - The Security ID card / family / vehicle pass code names its two approval levels
    //   'Security Card' (Approval II) and 'Admin Security' (Approval III); the roles are
    //   'Security Approver II' / 'Security Approver III'.
    // - Training, Estate, Memo, Attendance and Calendar checks name 'Training Induction
    //   Admin'; the Induction admins hold 'Training-Induction'.
    // Without this every such check is false for everyone.
    $roleAliases = [
        'Security Card' => 'Security Approver II',
        'Admin Security' => 'Security Approver III',
        'Training Induction Admin' => 'Training-Induction',
    ];
    if (isset($roleAliases[$role])) {
        return hasRole($roleAliases[$role]) || $user->hasRole($role);
    }

    // Spatie already has hasRole() method
    return $user->hasRole($role);
}

/**
 * Officer Trainee portal user (session Student-OT pseudo-role or Spatie Officer Trainee).
 */
function isOfficerTraineeUser(): bool
{
    return hasRole('Student-OT') || hasRole('Officer Trainee');
}

/**
 * Training Section operator. Narrower than isTrainingOrEstateAuthority(): the estate
 * roles are deliberately excluded, because the screens gated on this (applying leave
 * on behalf of an officer trainee) belong to the training section only. Super Admin
 * is included so the module stays reachable for support.
 */
function isTrainingSectionUser(): bool
{
    return hasRole('Super Admin')
        || hasRole('Training Induction Admin') || hasRole('Training-Induction')
        || hasRole('Training MCTP Admin') || hasRole('Training-MCTP')
        || hasRole('Training IST') || hasRole('IST')
        || hasRole('Training');
}

/**
 * Whether the user has at least one Spatie role (user management → assign role).
 */
function userHasAssignedRoles(): bool
{
    $user = Auth::user();
    if (! $user) {
        return false;
    }

    // hasRole() has almost always loaded this relation already on the same request;
    // reusing it avoids a second identical roles query per page.
    return $user->relationLoaded('roles')
        ? $user->roles->isNotEmpty()
        : $user->roles()->exists();
}

/**
 * Full sidebar / setup category access (all groups without per-menu permission checks).
 * Actual DB role names: 'Super Admin' (id:1). 'Admin' does not exist in DB.
 */
function isSidebarPrivilegedUser(): bool
{
    return hasRole('Super Admin');
}

/**
 * A trainee login: user_category 'S' (whose user_id is a student_master pk), or a
 * session carrying the Student-OT / Officer Trainee role.
 */
function isTraineeLogin(): bool
{
    $user = Auth::user();

    return $user !== null
        && ((($user->user_category ?? null) === 'S') || isOfficerTraineeUser());
}

/**
 * The student_master pk the signed-in login is provably the trainee of, or null.
 * The one identity rule for every "a trainee sees only their own" gate and the
 * notice feed (PR #334 F-069, F-074):
 * - category S: its user_id is a student pk;
 * - no category, holding an Officer Trainee role (the Moodle token sets it): only
 *   when user_id is a student whose email matches the login's and that student has
 *   no category-S login. Some trainees' only login looks like that. Any other
 *   category's user_id is an employee / faculty pk that can equal some student's
 *   pk, so it is never read as one (F-047, F-067).
 */
function auth_student_master_pk(): ?string
{
    $user = Auth::user();
    if (! $user || empty($user->user_id)) {
        return null;
    }

    $category = (string) ($user->user_category ?? '');
    if ($category === 'S') {
        return (string) $user->user_id;
    }

    $email = strtolower(trim((string) ($user->email_id ?? '')));
    if ($category !== '' || $email === '' || ! isOfficerTraineeUser()) {
        return null;
    }

    $own = DB::table('student_master')->where('pk', $user->user_id)
        ->whereRaw('LOWER(TRIM(email)) = ?', [$email])->exists()
        && ! DB::table('user_credentials')->where('user_category', 'S')
            ->where('user_id', $user->user_id)->exists();

    return $own ? (string) $user->user_id : null;
}

/**
 * The signed-in trainee's own OT code (student_master.generated_OT_code), or null for
 * any other login. Shown in the page header on every screen; memoised per login since
 * the header asks more than once per page.
 */
function auth_ot_code(): ?string
{
    static $codes = [];
    $key = (string) Auth::id();
    if (! array_key_exists($key, $codes)) {
        $pk = auth_student_master_pk();
        $code = $pk === null ? null
            : trim((string) DB::table('student_master')->where('pk', $pk)->value('generated_OT_code'));
        $codes[$key] = $code !== '' ? $code : null;
    }

    return $codes[$key];
}

/**
 * A staff screen gated on the sidebar's own rule (hasMenuPermission(): Super Admin,
 * or holding one of the menu permissions that link to it), with trainee logins
 * refused first, whatever they hold. The route then agrees with the menu by
 * construction, and granting the menu on the roles screen widens access with no
 * deploy (PR #334 F-009).
 */
function canUseStaffMenu(string ...$permissions): bool
{
    // Super Admin first: a Super Admin whose login is category S is still an
    // administrator (PR #334 F-059). hasRole() reads the database role here.
    return Auth::check()
        && (isSidebarPrivilegedUser() || (! isTraineeLogin() && hasMenuPermission(...$permissions)));
}

/**
 * Who may author notices — the list, create/edit/delete, and the audience lookups
 * behind the form (PR #334 F-003, F-013). The Add Notice buttons ask the same
 * question, so the screen never offers what the route refuses.
 */
function canAuthorNotices(): bool
{
    return canUseStaffMenu(...\App\Http\Controllers\Admin\NoticeNotificationController::AUTHOR_PERMISSIONS);
}

/**
 * A PDF-safe <img src> for a local image, as a base64 data URI.
 *
 * Returns the first readable candidate under public/, or '' - NEVER a remote URL.
 * That last part is the point. dompdf renders server-side, so an http(s) src makes the
 * SERVER fetch it while building the document: a third-party outage becomes a broken
 * export, a slow response becomes a slow one, and the fetch is what forces
 * isRemoteEnabled to stay on across every export in this application.
 *
 * Review finding F-027. Before this, the mess PDF exports resolved the national emblem
 * by calling https://upload.wikimedia.org/... on EVERY render (Http::timeout(20)), and
 * handed dompdf the raw URL when that call failed.
 *
 * @param  string[]  $relativePaths  candidates relative to public/, best first
 */
function pdf_local_image_data_uri(array $relativePaths): string
{
    foreach ($relativePaths as $relative) {
        $path = public_path($relative);

        if (! is_file($path) || ! is_readable($path)) {
            continue;
        }

        $raw = @file_get_contents($path);

        if ($raw === false || $raw === '') {
            continue;
        }

        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
            default => 'image/png',
        };

        return 'data:' . $mime . ';base64,' . base64_encode($raw);
    }

    return '';
}

/** The national emblem for a PDF header. Local only. See pdf_local_image_data_uri(). */
function pdf_emblem_src(): string
{
    return pdf_local_image_data_uri([
        'admin_assets/images/logos/ashoka.png',
        'images/ashoka.png',
    ]);
}

/**
 * The LBSNAA header logo for a PDF. Local only.
 *
 * admin_assets/images/logos/logo.png first: it is the local copy of the very file the
 * old remote fallback fetched (/admin_assets/images/logo.png) and is a third the size
 * of images/lbsnaa_logo.jpg, which every render would otherwise embed.
 */
function pdf_lbsnaa_logo_src(): string
{
    return pdf_local_image_data_uri([
        'admin_assets/images/logos/logo.png',
        'admin_assets/images/logos/logo_new.png',
        'images/lbsnaa_logo.jpg',
        'images/lbsnaa_logo.png',
    ]);
}

/**
 * Does the current user pass an `EnsureMenuPermission:<name>` gate?
 *
 * Callers: `EnsureMenuPermission` (the route gate), `UserController::assignRoleSave()`
 * (its in-method re-check), and `setup_activities.blade.php`, which decides with it
 * whether to draw the "Roles" and "User Permissions" links - so those two links are
 * never offered to someone their route will refuse.
 *
 * It is NOT what the rest of the sidebar uses. `SidebarController` and `MenuService`
 * decide menu visibility with their own `menuVisibleToUser()`; a route gated with
 * `EnsureMenuPermission` and a menu drawn by those two can still disagree.
 *
 * The divergence this closed was real: `setup_activities.blade.php` gated the User
 * Management block on five ROLE names while the routes gated on the `users` and
 * `roles` PERMISSIONS (PR #311 review F-017) - a populated role was shown both links
 * and got 403 on both. Three of those five role names ('Admin', 'Training-MCTP', 'IST')
 * do not exist in this database at all.
 *
 * Holding ANY of the listed permissions passes, matching the middleware's variadic
 * contract. Super Admin passes without holding any, which is why this is not `can:`
 * - see the note on EnsureMenuPermission.
 */
function hasMenuPermission(string ...$permissions): bool
{
    if (isSidebarPrivilegedUser()) {
        return true;
    }

    $user = \Illuminate\Support\Facades\Auth::user();

    if (! $user || empty($permissions)) {
        return false;
    }

    $held = $user->getAllPermissions()->pluck('name');

    foreach ($permissions as $permission) {
        if ($held->contains($permission)) {
            return true;
        }
    }

    return false;
}

/**
 * Estate authority: can manage all estate records (Estate Admin role or Super Admin).
 * DB role names: 'Estate Admin' (id:8), 'Super Admin' (id:1).
 */
function isEstateAuthority(): bool
{
    return hasRole('Estate Admin') || hasRole('Super Admin');
}

/**
 * Estate Master screens (Define Campus / Unit Type / Unit Sub Type / Block-Building /
 * Pay Scale / Electric Slab / Eligibility Criteria).
 *
 * Deliberately the UNION of the two estate role vocabularies this codebase uses:
 *   - hasRole('Estate')     — what the Estate Master sidebar block gates on
 *                             (components/menu/setup_estate_management.blade.php)
 *   - isEstateAuthority()   — 'Estate Admin' || 'Super Admin', what EstateController gates on
 *
 * hasRole() checks session roles before Spatie roles, so the same operator can satisfy one
 * vocabulary or the other depending on how they logged in. Taking the union means nobody who
 * can reach these screens today loses access, while every other role (Student-OT, Faculty,
 * Training, HAC Person, ...) is refused — the Admin/Estate/* controllers previously had no
 * server-side check at all and relied on the sidebar hiding the link.
 */
function isEstateMasterAuthority(): bool
{
    return hasRole('Estate') || isEstateAuthority();
}

/**
 * Estate HAC authority: can perform HAC-related actions.
 * DB role names: 'Estate HAC' (id:9), 'Estate Admin' (id:8), 'Super Admin' (id:1).
 */
function isEstateHacAuthority(): bool
{
    return hasRole('Estate HAC') || hasRole('Estate Admin') || hasRole('Super Admin');
}

/**
 * Training authority: Spatie training admin roles plus legacy session role names
 * (Training-Induction, Training-MCTP, IST) used across sidebar and calendar modules.
 */
function isTrainingOrEstateAuthority(): bool
{
    return hasRole('Estate Admin') || hasRole('Super Admin')
        || hasRole('Training Induction Admin') || hasRole('Training MCTP Admin') || hasRole('Training IST')
        || hasRole('Training-Induction') || hasRole('Training-MCTP') || hasRole('IST')
        || hasRole('Training');
}
/**
 * Faculty portal / faculty-facing modules (matches menu + CalendarController checks).
 */
function is_faculty_portal_user(): bool
{
    $user = Auth::user();
    // print_r($user);die;
    if (! $user) {
        return false;
    }

    if (($user->user_category ?? '') === 'F') {
        return true;
    }

    return hasRole('Internal Faculty') || hasRole('Guest Faculty') || hasRole('Faculty')
        || hasRole('CC') || hasRole('ACC');
}

/**
 * Lower-case name words of 3+ letters, without honorifics, for comparing a
 * person's name with a faculty_master.full_name.
 *
 * @return string[]
 */
function faculty_name_tokens(string $name): array
{
    $stop = ['shri', 'smt', 'sri', 'mrs', 'miss', 'prof', 'kumari'];
    $words = preg_split('/[^a-z]+/', strtolower($name), -1, PREG_SPLIT_NO_EMPTY);

    return array_values(array_diff(array_filter($words, fn ($w) => strlen($w) >= 3), $stop));
}

/**
 * The faculty_master row a person's mobile or email identifies, or null.
 *
 * Contact data holds placeholders ("0", "2303", "1234512345", "LBSNAA@nic.in")
 * shared by unrelated rows, so a contact only identifies a faculty when all
 * three hold: it is a real value (10+ digits, not one repeated digit / a valid
 * email address), exactly one faculty_master row carries it, and that row's
 * full_name shares a name with $names. Otherwise null, never a guess.
 *
 * @param  string[]  $names  the person's first / last name
 */
function faculty_pk_by_contact(?string $mobile, ?string $email, array $names): ?int
{
    $wanted = faculty_name_tokens(implode(' ', $names));
    if ($wanted === []) {
        return null;
    }

    foreach (faculty_rows_by_contact($mobile, $email) as $row) {
        if (array_intersect(faculty_name_tokens((string) $row->full_name), $wanted) !== []) {
            return (int) $row->pk;
        }
    }

    return null;
}

/**
 * The faculty_master rows a real contact identifies on its own (no name check):
 * for the mobile, then the email, the one row carrying it when exactly one does.
 * Real means 10+ digits and not one repeated digit, or a valid email address.
 *
 * @return \App\Models\FacultyMaster[]
 */
function faculty_rows_by_contact(?string $mobile, ?string $email): array
{
    $candidates = [];

    $mobile = trim((string) $mobile);
    $digits = preg_replace('/\D+/', '', $mobile);
    if (strlen($digits) >= 10 && ! preg_match('/^(\d)\1+$/', $digits)) {
        $candidates[] = \App\Models\FacultyMaster::where('mobile_no', $mobile)->limit(2)->get(['pk', 'full_name', 'employee_master_pk']);
    }

    $email = trim((string) $email);
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $candidates[] = \App\Models\FacultyMaster::where(function ($q) use ($email) {
            $q->where('email_id', $email)->orWhere('alternate_email_id', $email);
        })->limit(2)->get(['pk', 'full_name', 'employee_master_pk']);
    }

    $rows = [];
    foreach ($candidates as $found) {
        if ($found->count() === 1) {
            $rows[] = $found[0];
        }
    }

    return $rows;
}

/**
 * The faculty_master column that holds the logged-in user's user_id. A faculty
 * login (user_category F) stores faculty_master.pk itself; every other login
 * stores an employee pk, linked through faculty_master.employee_master_pk.
 * Neither falls back to the other.
 */
function login_faculty_key_column(): string
{
    return (Auth::user()->user_category ?? null) === 'F' ? 'pk' : 'employee_master_pk';
}

/**
 * old($key, $default) as a string for a form to re-select. A field posted as
 * name[]=x comes back as an array, and (string) on it is a 500: use the default.
 */
function old_string(string $key, $default = ''): string
{
    $value = old($key, $default);

    return is_scalar($value) ? (string) $value : (string) $default;
}

/**
 * Resolve faculty_master.pk for the authenticated user.
 *
 * Mapping used across the app:
 * - user_category E: user_id → employee_master.pk → faculty_master.employee_master_pk
 * - user_category F / notice memo: user_id → faculty_master.pk (coordinator & notices)
 * - CalendarController::index: employee_master_pk lookup, then filter timetable by faculty pk
 * - CalendarController::feedbackList (legacy): user_id used directly on timetable.faculty_master
 */
function get_auth_faculty_master_pk(): ?int
{
    $user = Auth::user();
    if (! $user) {
        return null;
    }

    $userId = (int) $user->user_id;
    if ($userId <= 0) {
        return null;
    }

    // 1) Standard employee-linked faculty (Dashboard, UserController, MedicalException faculty view)
    $pk = \App\Models\FacultyMaster::where('employee_master_pk', $userId)->value('pk');
    if ($pk) {
        return (int) $pk;
    }

    // 2) user_id stores faculty_master.pk (Notice/Memo, some faculty credentials)
    if (\App\Models\FacultyMaster::where('pk', $userId)->exists()) {
        return $userId;
    }

    // 3) employee_master.pk / pk_old alias then faculty link
    if (\Illuminate\Support\Facades\Schema::hasColumn('employee_master', 'pk_old')) {
        $employeePk = \Illuminate\Support\Facades\DB::table('employee_master')
            ->where(function ($q) use ($userId) {
                $q->where('pk', $userId)->orWhere('pk_old', $userId);
            })
            ->value('pk');

        if ($employeePk) {
            $pk = \App\Models\FacultyMaster::where('employee_master_pk', $employeePk)->value('pk');
            if ($pk) {
                return (int) $pk;
            }
        }
    }

    // 4) Match faculty by login mobile / email (guest faculty without employee link),
    //    only when the contact is real, unique and the names agree (faculty_pk_by_contact).
    $names = [(string) ($user->first_name ?? ''), (string) ($user->last_name ?? '')];
    if (trim(implode('', $names)) === '') {
        $employee = \Illuminate\Support\Facades\DB::table('employee_master')->where('pk', $userId)->first(['first_name', 'last_name']);
        $names = [(string) ($employee->first_name ?? ''), (string) ($employee->last_name ?? '')];
    }
    $pk = faculty_pk_by_contact($user->mobile_no, $user->user_name, $names);
    if ($pk) {
        return $pk;
    }

    // 5) Legacy alignment with CalendarController::feedbackList & coordinator rows using user_id as faculty pk
    if (is_faculty_portal_user()) {
        if (\Illuminate\Support\Facades\DB::table('topic_feedback')
            ->where('faculty_pk', $userId)
            ->where('is_submitted', 1)
            ->exists()) {
            return $userId;
        }

        if (\Illuminate\Support\Facades\DB::table('timetable')
            ->where('faculty_master', $userId)
            ->exists()) {
            return $userId;
        }

        if (\App\Models\CourseCordinatorMaster::where('Coordinator_name', $userId)
            ->orWhere('Assistant_Coordinator_name', $userId)
            ->exists()) {
            return $userId;
        }
    }

    return provision_faculty_profile_from_employee_user();
}

if (!function_exists('extract_faculty_ids_from_raw')) {
    /**
     * Parse faculty identifiers from scalar, CSV, or JSON array values.
     *
     * @param mixed $raw
     * @return array<int>
     */
    function extract_faculty_ids_from_raw($raw): array
    {
        if ($raw === null) {
            return [];
        }

        if (is_int($raw)) {
            return $raw > 0 ? [$raw] : [];
        }

        if (is_array($raw)) {
            $ids = [];
            foreach ($raw as $v) {
                if (is_numeric($v)) {
                    $ids[] = (int) $v;
                }
            }

            return array_values(array_unique(array_filter($ids)));
        }

        $text = trim((string) $raw);
        if ($text === '') {
            return [];
        }

        $decoded = json_decode($text, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $ids = [];
            foreach ($decoded as $v) {
                if (is_numeric($v)) {
                    $ids[] = (int) $v;
                }
            }

            return array_values(array_unique(array_filter($ids)));
        }

        if (strpos($text, ',') !== false) {
            $ids = [];
            foreach (explode(',', $text) as $part) {
                $part = trim($part);
                if (is_numeric($part)) {
                    $ids[] = (int) $part;
                }
            }

            return array_values(array_unique(array_filter($ids)));
        }

        return is_numeric($text) ? [(int) $text] : [];
    }
}

if (!function_exists('get_timetable_faculty_ids')) {
    /**
     * Resolve faculty ids from timetable-like object.
     *
     * @param mixed $timetable
     * @return array<int>
     */
    function get_timetable_faculty_ids($timetable): array
    {
        if (!$timetable) {
            return [];
        }

        $ids = [];
        $ids = array_merge($ids, extract_faculty_ids_from_raw(data_get($timetable, 'faculty_master')));
        $ids = array_merge($ids, extract_faculty_ids_from_raw(data_get($timetable, 'internal_faculty')));

        return array_values(array_unique(array_filter($ids)));
    }
}

if (!function_exists('get_timetable_faculty_names')) {
    /**
     * Resolve displayable faculty names from timetable-like object.
     *
     * @param mixed $timetable
     * @param string $fallback
     * @return string
     */
    function get_timetable_faculty_names($timetable, string $fallback = 'N/A'): string
    {
        if (!$timetable) {
            return $fallback;
        }

        $ids = get_timetable_faculty_ids($timetable);
        if (empty($ids)) {
            $directName = trim((string) data_get($timetable, 'faculty.full_name', ''));
            return $directName !== '' ? $directName : $fallback;
        }

        $nameById = \App\Models\FacultyMaster::query()
            ->whereIn('pk', $ids)
            ->whereNotNull('full_name')
            ->pluck('full_name', 'pk')
            ->toArray();

        $ordered = [];
        foreach ($ids as $id) {
            if (!empty($nameById[$id])) {
                $ordered[] = (string) $nameById[$id];
            }
        }

        $ordered = array_values(array_unique(array_filter($ordered)));
        return !empty($ordered) ? implode(', ', $ordered) : $fallback;
    }
}

if (!function_exists('resolve_chat_sender_identity')) {
    /**
     * Resolve a memo/notice chat message's sender name + role.
     *
     * role_type 's' → created_by is student_master.pk.
     * role_type 'f' (or anything else) → created_by is user_credentials.user_id,
     * which maps to employee_master.pk (see App\Models\User doc comment). Multiple
     * distinct admins/faculty can post in the same conversation, so callers must not
     * collapse all of them to a generic "Admin" label — resolve the real name + role.
     *
     * @return array{display_name: string, role_name: ?string}
     */
    function resolve_chat_sender_identity($createdBy, ?string $roleType, string $fallback = 'Unknown'): array
    {
        if ($roleType === 's') {
            $student = \Illuminate\Support\Facades\DB::table('student_master')->where('pk', $createdBy)->first(['display_name', 'generated_OT_code']);
            $name = trim((string) ($student->display_name ?? '')) ?: 'Student';
            $code = trim((string) ($student->generated_OT_code ?? ''));
            // "Name · A11", the same shape as the "Name · Role" label staff messages get.
            return ['display_name' => $code !== '' ? $name . ' · ' . $code : $name, 'role_name' => 'Officer Trainee'];
        }

        $uc = \Illuminate\Support\Facades\DB::table('user_credentials')
            ->where('user_id', $createdBy)
            ->where('user_category', '!=', 'S')
            ->first();

        // Fallback for legacy rows saved with user_credentials.pk instead of .user_id.
        if (!$uc) {
            $uc = \Illuminate\Support\Facades\DB::table('user_credentials')
                ->where('pk', $createdBy)
                ->where('user_category', '!=', 'S')
                ->first();
        }

        if (!$uc) {
            return ['display_name' => $fallback, 'role_name' => null];
        }

        $employeeName = \Illuminate\Support\Facades\DB::table('employee_master')
            ->where('pk', $uc->user_id)
            ->selectRaw("TRIM(CONCAT(COALESCE(first_name,''),' ',COALESCE(middle_name,''),' ',COALESCE(last_name,''))) as full_name")
            ->value('full_name');

        $roleName = \Illuminate\Support\Facades\DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_id', $uc->pk)
            ->where('model_has_roles.model_type', \App\Models\User::class)
            ->value('roles.name');

        return [
            'display_name' => $employeeName ?: ($uc->user_name ?: $fallback),
            'role_name' => $roleName,
        ];
    }
}

if (!function_exists('expected_feedback_count_sql')) {
    /**
     * SQL expression for the number of feedbacks EXPECTED for a timetable session.
     *
     * Student feedback is collected only for Teaching-role faculty. Each session
     * stores its faculty in the faculty_details JSON column:
     *   [{ "faculty_pk": int, "faculty_type": int, "role": string, "feedback": string }, ...]
     * and the student feedback form lists exactly those entries whose role is
     * 'Teaching' (CalendarController::studentFeedback). The "expected" count must
     * match that filter, otherwise Sectional/Administration faculty inflate the
     * pending count even though no student can ever submit feedback for them.
     *
     * Resolution order (per row):
     *   1. Valid faculty_details JSON -> count of entries with role = 'Teaching'.
     *   2. Else valid faculty_master JSON array -> its length (legacy rows).
     *   3. Else -> 1 (legacy scalar faculty_master).
     *
     * @param string $alias Timetable table alias used in the query (default 't').
     * @return string Raw SQL expression, already wrapped in parentheses.
     */
    function expected_feedback_count_sql(string $alias = 't'): string
    {
        $details = "{$alias}.faculty_details";
        $master  = "{$alias}.faculty_master";

        return "(CASE
            WHEN JSON_VALID({$details})
                THEN COALESCE(JSON_LENGTH(JSON_SEARCH({$details}, 'all', 'Teaching', NULL, '\$[*].role')), 0)
            WHEN JSON_VALID({$master})
                THEN JSON_LENGTH({$master})
            ELSE 1
        END)";
    }
}

/**
 * For employee logins (user_category E) with Internal/Guest Faculty role but no faculty_master row:
 * link an existing faculty by mobile/email, or create a minimal faculty_master linked to employee_master.
 */
function provision_faculty_profile_from_employee_user(): ?int
{
    $user = Auth::user();
    if (! $user || ($user->user_category ?? '') !== 'E' || ! is_faculty_portal_user()) {
        return null;
    }

    $employeePk = (int) $user->user_id;
    if ($employeePk <= 0) {
        return null;
    }

    $employee = \Illuminate\Support\Facades\DB::table('employee_master')
        ->where('pk', $employeePk)
        ->first();

    if (! $employee) {
        return null;
    }

    $mobile = trim((string) ($user->mobile_no ?: $employee->mobile ?? ''));
    $email = trim((string) ($employee->email ?? ''));

    // Link an existing faculty that was never tied to an employee — only one the
    // contact identifies beyond doubt (faculty_pk_by_contact). Placeholder
    // contacts ("0", "2303") used to tie this employee to an unrelated faculty.
    $contactPk = faculty_pk_by_contact($mobile, $email, [(string) ($employee->first_name ?? ''), (string) ($employee->last_name ?? '')]);
    if ($contactPk
        && \App\Models\FacultyMaster::where('pk', $contactPk)->whereNull('employee_master_pk')
            ->update(['employee_master_pk' => $employeePk]) === 1) {
        return $contactPk;
    }

    // Already linked elsewhere
    if (\App\Models\FacultyMaster::where('employee_master_pk', $employeePk)->exists()) {
        return (int) \App\Models\FacultyMaster::where('employee_master_pk', $employeePk)->value('pk');
    }

    // The contact names an unlinked faculty whose name did not match (e.g. "Prem V R"
    // / "Premkumar VR"): likely the same person, so creating a row would duplicate
    // them. Leave the link to an administrator (PR #335 review F-013).
    foreach (faculty_rows_by_contact($mobile, $email) as $row) {
        if (empty($row->employee_master_pk)) {
            return null;
        }
    }

    $facultyType = hasRole('Guest Faculty') ? 2 : 1;
    $firstName = trim((string) ($employee->first_name ?? 'Faculty'));
    $lastName = trim((string) ($employee->last_name ?? ''));
    $fullName = trim($firstName.' '.$lastName) ?: $firstName;

    $prefix = \Illuminate\Support\Facades\DB::table('faculty_type_master')
        ->where('pk', $facultyType)
        ->value('shot_faculty_type_name') ?: ($facultyType === 2 ? 'GST' : 'INT');

    $latestCode = \App\Models\FacultyMaster::where('faculty_code', 'like', $prefix.'-%')
        ->orderByRaw("CAST(SUBSTRING_INDEX(faculty_code, '-', -1) AS UNSIGNED) DESC")
        ->value('faculty_code');

    $nextNumber = 1;
    if ($latestCode && preg_match('/-0*(\d+)$/', $latestCode, $matches)) {
        $nextNumber = (int) $matches[1] + 1;
    }

    $template = \App\Models\FacultyMaster::where('faculty_type', $facultyType)
        ->whereNotNull('country_master_pk')
        ->first();

    $faculty = \App\Models\FacultyMaster::create([
        'faculty_type' => $facultyType,
        'first_name' => $firstName,
        'last_name' => $lastName,
        'full_name' => $fullName,
        'email_id' => $email ?: null,
        'mobile_no' => $mobile ?: null,
        'employee_master_pk' => $employeePk,
        'faculty_code' => $prefix.'-'.str_pad((string) $nextNumber, 5, '0', STR_PAD_LEFT),
        'active_inactive' => 1,
        'faculty_sector' => $template->faculty_sector ?? 1,
        'country_master_pk' => $template->country_master_pk ?? 1,
        'state_master_pk' => $template->state_master_pk ?? 35,
        'state_district_mapping_pk' => $template->state_district_mapping_pk ?? 212,
        'city_master_pk' => $template->city_master_pk ?? 1622,
        'created_by' => $employeePk,
        'created_date' => now(),
    ]);

    return (int) $faculty->pk;
}

/**
 * Whether the current user can access full Mess Management
 * (Mess Staff/Mess Admin role, or employee in Officers Mess department).
 */
function canSeeLowStockAlert()
{
    $user = Auth::user();
    if (!$user) return false;

    if (hasRole('Mess Staff') || hasRole('mess staff')) return true;
    if (hasRole('Mess Admin') || hasRole('mess admin')) return true;

    // Mess staff dropdown list = employees in Officers Mess department; show alert to them when they login
    if (isset($user->user_category) && $user->user_category === 'E' && !empty($user->user_id)) {
        $officersMess = \App\Models\DepartmentMaster::where('department_name', 'Officers Mess')->first();
        if ($officersMess && \App\Models\EmployeeMaster::where('pk', $user->user_id)->where('department_master_pk', $officersMess->pk)->exists()) {
            return true;
        }
    }
    return false;
}

/**
 * Setup sidebar: Mess (self-service my bills + full Mess Management when applicable).
 * Aligns with staff-facing modules such as Estate self-service roles.
 */
function canSeeMessSelfServiceSetup(): bool
{
    if (canSeeLowStockAlert()) {
        return true;
    }

    return hasRole('Staff')
        || hasRole('Student-OT')
        || hasRole('Doctor')
        || hasRole('Guest Faculty')
        || hasRole('Internal Faculty')
        || hasRole('Faculty')
        || hasRole('Training-Induction')
        || hasRole('Training-MCTP')
        || hasRole('IST')
        || hasRole('Employee');
}

function get_Role_by_course()
{
    $user = Auth::user();

    // Return empty array if user is not authenticated
    if (!$user) {
        return [];
    }

    // Admin / Super Admin / PA see all courses — no restriction
    if (hasRole('Admin') || hasRole('Super Admin') || hasRole('PA')) {
        return [];
    }

    // Get Spatie role IDs assigned to this user
    $userRoleIds = DB::table('model_has_roles')
        ->where('model_id', $user->pk)
        ->where('model_type', \App\Models\User::class)
        ->pluck('role_id')
        ->toArray();

    if (empty($userRoleIds)) {
        // Non-admin user without assigned roles should see no course-scoped data.
        return [-1];
    }

    // course_master.user_role_master_pk stores a Spatie roles.id — confirmed
    // by CourseController@create/@edit, which populates and reads this exact
    // field via Spatie's Role model (Role::pluck('name','id') /
    // Role::where('id', $course->user_role_master_pk)). Despite the
    // misleading column name, this is NOT a foreign key into the separate
    // legacy `user_role_master` table.
    $role_course = DB::table('course_master as cm')
        ->join('roles as r', 'cm.user_role_master_pk', '=', 'r.id')
        ->whereIn('r.id', $userRoleIds)
        ->pluck('cm.pk')
        ->toArray();

    if (empty($role_course)) {
        // Non-admin user with roles but no mapped courses should see no data.
        return [-1];
    }

    return $role_course;
}

function service_find()
{
    $user = Auth::user();

    // Return null if user is not authenticated
    if (!$user) {
        return null;
    }

    $cacheKey = 'service_name_' . $user->user_id;

    $service_name = Cache::remember($cacheKey, 600, function () use ($user) {
        return DB::table('student_master')
            ->join('service_master', 'student_master.service_master_pk', '=', 'service_master.pk')
            ->where('student_master.pk', $user->user_id)
            ->value('service_master.service_short_name');
    });
    return $service_name;
}
function employee_designation_search()
{
    $user = Auth::user();

    // Return null if user is not authenticated
    if (!$user) {
        return null;
    }

    // print_r($user);
    $cacheKey = 'employee_designation_' . $user->user_id;
    $designation = Cache::remember($cacheKey, 600, function () use ($user) {
        return DB::table('employee_master')
            ->join('designation_master', 'employee_master.designation_master_pk', '=', 'designation_master.pk')
            ->where('employee_master.pk', $user->user_id)
            ->value('designation_master.designation_name', 'designation_master.*');
    });
    return $designation;
}
if (!function_exists('build_student_photo_url')) {
    function build_student_photo_url(?string $photoPath): string
    {
        if ($photoPath == null) {
            return 'https://images.unsplash.com/photo-1650110002977-3ee8cc5eac91?q=80&w=737&auto=format&fit=crop&ixlib=rb-4.1.0&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D';
        }

        return asset('storage/form-uploads/photo/' . $photoPath);
    }
}
function get_profile_pic()
{
    $user = Auth::user();

    // Return default image if user is not authenticated
    if (!$user) {
        return 'https://images.unsplash.com/photo-1650110002977-3ee8cc5eac91?q=80&w=737&auto=format&fit=crop&ixlib=rb-4.1.0&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D';
    }

    $cacheKey = 'profile_pic_' . $user->user_id;
    if ($user->user_category == 'S') {

        $profile_pic = Cache::remember($cacheKey, 600, function () use ($user) {

            $data = DB::table('student_master')
                ->where('pk', $user->user_id)
                ->value('photo_path');

            if (filled($data)) {
                return build_student_photo_url($data);
            }

            // Migration does not copy the FC photograph into student_master, so a migrated
            // trainee's photo lives only in their FC step-1 row, re-keyed to their login pk.
            // A login pk can equal ANOTHER trainee's not-yet-migrated roster pk (older student
            // logins collide that way), so the row is used only when its email or mobile is
            // this login's own.
            $s1 = DB::table('student_master_firsts')
                ->where(fc_user_col('student_master_firsts'), $user->pk)
                ->whereNotNull('photo_path')
                ->where('photo_path', '<>', '')
                ->orderByDesc('id')
                ->first(['photo_path', 'email', 'mobile_no']);

            if ($s1) {
                $norm = fn ($v) => strtolower(trim((string) $v));
                $sameEmail = $norm($s1->email) !== '' && $norm($s1->email) === $norm($user->email_id ?? '');
                $sameMobile = $norm($s1->mobile_no) !== '' && $norm($s1->mobile_no) === $norm($user->mobile_no ?? '');
                if ($sameEmail || $sameMobile) {
                    // Cached without the host: an absolute URL would pin whichever host first
                    // filled the cache (CLI/queue fall back to APP_URL), and the browser then
                    // loads the photo from an address it cannot reach.
                    $url = \App\Support\FC\FcUploadUrl::for($s1->photo_path, \App\Support\FC\FcUploadUrl::DEFAULT_PATH);

                    return parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);
                }
            }

            return build_student_photo_url(null);
        });

        return $profile_pic;
    } else {
        $profile_pic = Cache::remember($cacheKey, 600, function () use ($user) {
            $data = DB::table('employee_master')
                ->where('employee_master.pk', $user->user_id)
                ->value('profile_picture');
            if ($data == null) {
                return 'https://images.unsplash.com/photo-1650110002977-3ee8cc5eac91?q=80&w=737&auto=format&fit=crop&ixlib=rb-4.1.0&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D';
            } else {
                // return 'https://images.unsplash.com/photo-1650110002977-3ee8cc5eac91?q=80&w=737&auto=format&fit=crop&ixlib=rb-4.1.0&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D';
                return asset('storage/' . $data);
            }
        });
        return $profile_pic;
    }
}
if (!function_exists('notice_safe_html')) {
    /**
     * A notice description reduced to formatting HTML (PR #334 F-003).
     *
     * The description is rich text from the Summernote editor and is rendered as
     * HTML in every reader's feed and dashboard, so it goes through HTMLPurifier
     * with an allow-list: the formatting the editor produces stays, while script,
     * event handlers, javascript: URLs, iframes, forms and style blocks are removed.
     * Applied on save AND at every render, because rows saved before this existed
     * were stored verbatim.
     */
    function notice_safe_html($html): string
    {
        if (! is_string($html) || trim($html) === '') {
            return '';
        }

        static $purifier = null;

        if ($purifier === null) {
            $config = \HTMLPurifier_Config::createDefault();

            $cacheDir = storage_path('framework/cache/htmlpurifier');
            if (! is_dir($cacheDir)) {
                @mkdir($cacheDir, 0755, true);
            }
            if (is_dir($cacheDir) && is_writable($cacheDir)) {
                $config->set('Cache.SerializerPath', $cacheDir);
            } else {
                $config->set('Cache.DefinitionImpl', null);
            }

            $config->set('HTML.Allowed', implode(',', [
                'p[style]', 'div[style]', 'span[style]', 'br', 'hr',
                'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'sub[style]', 'sup[style]',
                'font[color|face|size]',
                'h1[style]', 'h2[style]', 'h3[style]', 'h4[style]', 'h5[style]', 'h6[style]',
                'ul[style]', 'ol[style]', 'li[style]', 'blockquote[style]', 'pre', 'code',
                'a[href|title|target]', 'img[src|alt|title|width|height|style]',
                'table[style|border]', 'thead', 'tbody', 'tfoot', 'tr[style]',
                'th[colspan|rowspan|style]', 'td[colspan|rowspan|style]',
            ]));
            $config->set('CSS.AllowedProperties', implode(',', [
                'color', 'background-color', 'font-size', 'font-family', 'font-weight',
                'font-style', 'text-decoration', 'text-align', 'line-height',
                'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
                'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
                'border', 'width', 'height',
            ]));
            $config->set('Attr.AllowedFrameTargets', ['_blank']);
            $config->set('HTML.TargetNoopener', true);
            $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'data' => true]);

            $purifier = new \HTMLPurifier($config);
        }

        return $purifier->purify($html);
    }
}
if (!function_exists('notice_feed_base_query')) {
    /**
     * Base notice query with the author name and department resolved.
     * Columns are table-qualified because user_credentials / department_master
     * carry their own active_inactive + pk columns.
     *
     * $scope selects which side of expiry_date to read:
     *   live    — still current (the default; what the dashboard widget shows)
     *   archive — already expired, newest first
     *   all     — both
     *
     * Archive reverses the sort: a live feed reads forward from today, an
     * archive reads backward from it, so the most recently expired notice is
     * the one a user is looking for first.
     */
    function notice_feed_base_query(string $scope = 'live')
    {
        $today = date('Y-m-d');

        return DB::table('notices_notification')
            ->leftJoin('user_credentials as notice_author', 'notice_author.pk', '=', 'notices_notification.created_by')
            ->leftJoin('employee_master as notice_author_emp', 'notice_author_emp.pk', '=', 'notice_author.user_id')
            ->leftJoin('department_master as notice_author_dept', 'notice_author_dept.pk', '=', 'notice_author_emp.department_master_pk')
            ->select(
                'notices_notification.pk',
                'notices_notification.notice_title',
                'notices_notification.notice_type',
                'notices_notification.description',
                'notices_notification.target_audience',
                'notices_notification.course_master_pk',
                'notices_notification.document',
                'notices_notification.display_date',
                'notices_notification.expiry_date',
                'notices_notification.created_at',
                'notices_notification.created_by',
                DB::raw("NULLIF(TRIM(CONCAT_WS(' ', notice_author.first_name, notice_author.last_name)), '') as author_name"),
                'notice_author_dept.department_name as author_department'
            )
            ->where('notices_notification.active_inactive', 1)
            // Not before its display date, in any scope: a notice scheduled ahead
            // reaches its audience on that date, along with its bell notification
            // (notices:send-due-bells). Authors still see it on the notice list.
            ->where(function ($q) use ($today) {
                $q->whereNull('notices_notification.display_date')
                    ->orWhere('notices_notification.display_date', '<=', $today);
            })
            ->when($scope === 'live', function ($q) use ($today) {
                $q->where('notices_notification.expiry_date', '>=', $today);
            })
            ->when($scope === 'archive', function ($q) use ($today) {
                $q->where('notices_notification.expiry_date', '<', $today);
            })
            ->orderBy('notices_notification.display_date', 'desc')
            // Tie-break: notices sharing a display date must keep one order, or a
            // page boundary can show one twice and skip another, and a bell link
            // cannot work out which page holds its notice.
            ->orderBy('notices_notification.pk', 'desc');
    }
}
if (!function_exists('notice_audience_has_any')) {
    /**
     * "This notice has an audience row of $type pointing at one of $ids."
     *
     * EXISTS rather than a join: a notice can carry several rows of the same
     * type (that is the point of multi-select), and a join would emit the notice
     * once per matching row — duplicate cards, and a count() that cannot drive
     * pagination without a distinct().
     */
    function notice_audience_has_any($query, string $type, array $ids): void
    {
        if (empty($ids)) {
            $query->whereRaw('1 = 0');
            return;
        }

        $query->whereExists(function ($sub) use ($type, $ids) {
            $sub->select(DB::raw(1))
                ->from('notice_audience_map')
                ->whereColumn('notice_audience_map.notices_notification_pk', 'notices_notification.pk')
                ->where('notice_audience_map.audience_type', $type)
                ->whereIn('notice_audience_map.reference_pk', $ids);
        });
    }
}
if (!function_exists('notice_audience_unpinned_or_any')) {
    /**
     * "This notice is not pinned to any $type, or it is pinned to one of mine."
     *
     * No rows of a type is how "Select All" is stored: the author narrowed
     * nothing, so the notice reaches every course / department.
     */
    function notice_audience_unpinned_or_any($query, string $type, array $ids): void
    {
        $query->where(function ($w) use ($type, $ids) {
            $w->whereNotExists(function ($sub) use ($type) {
                $sub->select(DB::raw(1))
                    ->from('notice_audience_map')
                    ->whereColumn('notice_audience_map.notices_notification_pk', 'notices_notification.pk')
                    ->where('notice_audience_map.audience_type', $type);
            });

            if (!empty($ids)) {
                $w->orWhere(function ($m) use ($type, $ids) {
                    notice_audience_has_any($m, $type, $ids);
                });
            }
        });
    }
}
if (!function_exists('notice_staff_faculty_role_names')) {
    /**
     * Role names that put a login with no user_category on the Staff/Faculty side
     * of the notice feed. Shared with NoticeBellNotifier, which has to pick the
     * same people when it rings their bell.
     */
    function notice_staff_faculty_role_names(): array
    {
        return [
            'Internal Faculty', 'Guest Faculty', 'Staff', 'Faculty', 'Employee',
            'Doctor', 'Admin', 'Super Admin', 'Personal Assistant', 'Estate',
            'Estate Admin', 'Estate HAC', 'Mess-Staff', 'Mess-Admin',
            'Training-Induction', 'Training-MCTP', 'Training MCTP Admin',
            'Training IST', 'IST', 'Discipline Admin', 'Admin Security',
            'Security Card', 'Centcom Admin', 'CR-Admin', 'TA and RF',
        ];
    }
}
if (!function_exists('notice_feed_query_by_role')) {
    /**
     * Role-scoped notice feed as an UNEXECUTED query builder.
     *
     * Returning the builder (rather than a Collection) is what lets callers add
     * filters and ->paginate() in SQL instead of pulling every live notice into
     * memory and filtering in PHP.
     *
     * Each role resolves to ONE statement — the previous version ran a second
     * query per role and merged the two collections, which cannot be paginated.
     *
     * $scope is passed straight to notice_feed_base_query() — 'live' (default),
     * 'archive' or 'all'. Who may see a notice never depends on whether it has
     * expired, so the role predicates below are identical for every scope.
     *
     * @return \Illuminate\Database\Query\Builder|null  null when unauthenticated
     */
    function notice_feed_query_by_role(string $scope = 'live')
    {
        $user = Auth::user();
        if (!$user) {
            return null;
        }

        $sessionRoles = Session::get('user_roles', []);

        // user_category is the authoritative split: E = employee, S = student.
        // The role-name list below is only a fallback for credentials that have
        // no category set.
        //
        // It cannot be the primary test. user_role_master holds 30+ roles and an
        // employee is far more likely to hold 'Admin', 'Faculty', 'Employee',
        // 'Doctor', 'Estate' or 'Training-MCTP' than the four names this list
        // used to check — 'Training' matches no role at all. Every one of those
        // employees fell through to the final "only 'All' notices" branch, which
        // is why Staff/Faculty notices reached nobody.
        $category = (string) ($user->user_category ?? '');

        $roleStaffFaculty = notice_staff_faculty_role_names();
        $roleStudent = ['Student-OT', 'Officer Trainee'];

        // 'F' is a faculty login (is_faculty_portal_user()), so it gets the
        // Staff/Faculty notices. Any category other than E / F / S keeps the
        // role-based test the feed used before categories were read (PR #334 F-021).
        $knownCategory = in_array($category, ['E', 'F', 'S'], true);
        $isStaffFaculty = in_array($category, ['E', 'F'], true)
            || (! $knownCategory && !empty(array_intersect($roleStaffFaculty, $sessionRoles)));
        $isStudent = $category === 'S'
            || (! $knownCategory && !empty(array_intersect($roleStudent, $sessionRoles)));

        $query = notice_feed_base_query($scope);

        // Staff/Faculty: everyone's "All" notices plus their own audience,
        // narrowed by the notice's departments and individual-recipient list.
        // No department rows means "all departments", and a NULL audience_mode is
        // every notice written before this targeting existed — both reach everyone.
        if ($isStaffFaculty) {
            // A category-F login's user_id is a faculty_master.pk, not an employee
            // pk (see get_auth_faculty_master_pk()); its employee is the faculty
            // row's employee_master_pk, and a guest faculty has none.
            // Only a category-E login's user_id is an employee pk; any other category
            // is matched by role alone, never as an employee (PR #334 F-058).
            $employeePk = match ($category) {
                'F' => DB::table('faculty_master')->where('pk', $user->user_id)->value('employee_master_pk'),
                'E' => $user->user_id,
                default => null,
            };

            $departmentIds = $employeePk === null ? [] : DB::table('employee_master')
                ->where('pk', $employeePk)
                ->pluck('department_master_pk')
                // Not ->filter(): department pk 0 (NIAR) is real, and dropping it
                // would hide NIAR-pinned notices from NIAR's own staff.
                ->reject(fn ($pk) => $pk === null || $pk === '')
                ->values()
                ->all();

            $employeeIds = $employeePk === null ? [] : [$employeePk];

            return $query->where(function ($w) use ($employeeIds, $departmentIds) {
                $w->where('notices_notification.target_audience', 'All')
                    ->orWhere(function ($o) use ($employeeIds, $departmentIds) {
                        $o->where('notices_notification.target_audience', 'like', '%Staff/Faculty%');

                        // A notice for named staff reaches them wherever they now work
                        // (PR #334 F-044); any other notice by department. "Named staff"
                        // is read from the E rows, not audience_mode: on a notice for
                        // both audiences that column holds the Officer Trainee scope.
                        $o->where(function ($m) use ($employeeIds, $departmentIds) {
                            $m->where(function ($i) use ($employeeIds) {
                                notice_audience_has_any($i, 'E', $employeeIds);
                            })->orWhere(function ($d) use ($departmentIds) {
                                $d->whereNotExists(function ($sub) {
                                    $sub->select(DB::raw(1))
                                        ->from('notice_audience_map')
                                        ->whereColumn('notice_audience_map.notices_notification_pk', 'notices_notification.pk')
                                        ->where('notice_audience_map.audience_type', 'E');
                                });
                                notice_audience_unpinned_or_any($d, 'D', $departmentIds);
                            });
                        });
                    });
            });
        }

        // Student-OT: "All" notices plus Office-trainee notices for the courses
        // they are enrolled in. The course ids are resolved in their own small
        // query rather than joined in: the old inner join on
        // student_master_course__map emitted the same notice once per mapping
        // row (duplicate cards), and a joined query cannot be counted for
        // pagination without a distinct().
        if ($isStudent) {
            $studentPk = auth_student_master_pk();

            // A no-category trainee without a verified student identity gets only
            // notices explicitly addressed to everyone (PR #334 F-069).
            if ($category === '' && $studentPk === null) {
                return $query->where('notices_notification.target_audience', 'All');
            }

            $studentIds = $studentPk === null ? [] : [$studentPk];

            $courseIds = DB::table('student_master_course__map')
                ->whereIn('student_master_pk', $studentIds)
                ->distinct()
                ->pluck('course_master_pk');

            // Groups the OT belongs to, for notices aimed at one group type.
            $groupIds = DB::table('student_course_group_map')
                ->whereIn('student_master_pk', $studentIds)
                ->where('active_inactive', 1)
                ->distinct()
                ->pluck('group_type_master_course_master_map_pk');

            return $query->where(function ($w) use ($studentIds, $courseIds, $groupIds) {
                $w->where('notices_notification.target_audience', 'All')
                    ->orWhere(function ($o) use ($studentIds, $courseIds, $groupIds) {
                        $o->where('notices_notification.target_audience', 'like', '%Office trainee%');

                        // No course rows = the author picked "Select All" courses —
                        // but only on a notice saved through the targeting form,
                        // which always sets audience_mode. A notice from before it
                        // (NULL mode) reached only the OTs of its course_master_pk,
                        // and the backfill wrote a C row only where that was > 0;
                        // with no C row it reached nobody, and still does, rather
                        // than every OT after deploy (PR #334 F-046).
                        $o->where(function ($c) use ($courseIds) {
                            $c->where(function ($legacy) use ($courseIds) {
                                $legacy->whereNull('notices_notification.audience_mode');
                                notice_audience_has_any($legacy, 'C', $courseIds->all());
                            })->orWhere(function ($targeted) use ($courseIds) {
                                $targeted->whereNotNull('notices_notification.audience_mode');
                                notice_audience_unpinned_or_any($targeted, 'C', $courseIds->all());
                            });
                        });

                        $o->where(function ($m) use ($studentIds, $groupIds) {
                            // NULL mode = a notice written before this targeting
                            // existed; it reaches the whole course.
                            $m->whereNull('notices_notification.audience_mode')
                                ->orWhere('notices_notification.audience_mode', 'all')
                                ->orWhere(function ($g) use ($groupIds) {
                                    $g->where('notices_notification.audience_mode', 'group');

                                    notice_audience_has_any($g, 'G', $groupIds->all());
                                })
                                ->orWhere(function ($i) use ($studentIds) {
                                    $i->where('notices_notification.audience_mode', 'individual');

                                    notice_audience_has_any($i, 'S', $studentIds);
                                });
                        });
                    });
            });
        }

        // Roles not matching → only "All"
        return $query->where('notices_notification.target_audience', 'All');
    }
}
if (!function_exists('get_notice_notification_by_role')) {
    /**
     * Every live notice for the current user, as a Collection.
     *
     * Unbounded by design — only use it where the caller needs the whole set.
     * For listing screens prefer notice_feed_query_by_role() with ->paginate().
     */
    function get_notice_notification_by_role()
    {
        $query = notice_feed_query_by_role();

        return $query ? $query->get() : collect([]);
    }
}

/**
 * Get NotificationService instance
 *
 * @return \App\Services\NotificationService
 */
if (!function_exists('notification')) {
    function notification()
    {
        return app(\App\Services\NotificationService::class);
    }
}

    function getcoursevalue()
    {
        $user_role_master_pk = Session::get('user_role_master_pk');
        $courseval = DB::table('course_master')
            ->select('course_name','pk')
            ->where('user_role_master_pk', $user_role_master_pk)
            ->get();

        return $courseval;
    }

if (! function_exists('fc_registration_progress_view')) {
    /**
     * Normalize FC registration $progress for dashboard/status Blade (legacy code sometimes passed a bare int percentage).
     *
     * @param  array|string|int|float|null  $progress
     * @return array{done:int,total:int,percentage:int,steps:array<string,bool>}
     */
    function fc_registration_progress_view($progress): array
    {
        $keys = ['step1', 'step2', 'step3', 'bank', 'travel', 'documents', 'confirmed'];
        $defaults = array_fill_keys($keys, false);

        if (is_array($progress)) {
            $steps = $progress['steps'] ?? [];
            if (! is_array($steps)) {
                $steps = [];
            }
            $steps = array_merge($defaults, $steps);
            $total = count($keys);
            $done = collect($steps)->filter()->count();
            $percentage = $progress['percentage'] ?? null;
            if ($percentage === null || $percentage === '') {
                $percentage = $total > 0 ? (int) round($done / $total * 100) : 0;
            } else {
                $percentage = (int) $percentage;
            }

            return [
                'done'       => $done,
                'total'      => (int) ($progress['total'] ?? $total),
                'percentage' => max(0, min(100, $percentage)),
                'steps'      => $steps,
            ];
        }

        $pct = is_numeric($progress) ? (int) $progress : 0;

        return [
            'done'       => 0,
            'total'      => count($keys),
            'percentage' => max(0, min(100, $pct)),
            'steps'      => $defaults,
        ];
    }
}

if (! function_exists('fc_registration_dynamic_form_step_accessible')) {
    /**
     * FC registration (dynamic form dashboard): allow opening a step only when prior steps are complete.
     * Completed steps stay open for review/edit ($stepCompleted === true).
     *
     * @param  array<string,bool>  $progressSteps  fc_registration_progress_view()['steps']
     */
    function fc_registration_dynamic_form_step_accessible(string $stepSlug, array $progressSteps, bool $stepCompleted): bool
    {
        if ($stepCompleted) {
            return true;
        }

        $required = match ($stepSlug) {
            'step1' => [],
            'step2' => ['step1'],
            'step3' => ['step2'],
            'bank' => ['step3'],
            'documents' => ['travel'],
            default => [],
        };

        foreach ($required as $key) {
            if (empty($progressSteps[$key])) {
                return false;
            }
        }

        return true;
    }
}

if (! function_exists('fc_registration_dynamic_form_step_blocked_message')) {
    function fc_registration_dynamic_form_step_blocked_message(string $stepSlug): string
    {
        return match ($stepSlug) {
            'step2' => 'Complete Basic Information first',
            'step3' => 'Complete Personal Details first',
            'bank' => 'Complete Other Details first',
            'documents' => 'Complete Travel Plan first',
            default => 'Complete the previous step first',
        };
    }
}

if (! function_exists('fc_numeric_display_value')) {
    /**
     * Strip trailing zeros from numeric strings for FC form display (e.g. DECIMAL 8745265.0000 → 8745265).
     */
    function fc_numeric_display_value(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $s = is_string($value) ? trim($value) : (string) $value;
        if ($s === '' || ! is_numeric($s)) {
            return $s;
        }
        if (! str_contains($s, '.')) {
            return $s;
        }

        return rtrim(rtrim($s, '0'), '.') ?: '0';
    }
}

if (! function_exists('fc_checkbox_multi_selected')) {
    /**
     * Selected option values for a multi-option checkbox (stored as JSON array string in DB).
     *
     * @param  array<int, array{value?: mixed, label?: string}>  $options
     * @return array<int, string>
     */
    function fc_checkbox_multi_selected(mixed $raw, array $options): array
    {
        if (count($options) === 0) {
            return [];
        }
        if (is_array($raw)) {
            return array_map('strval', $raw);
        }
        if ($raw === null || $raw === '') {
            return [];
        }
        $decoded = json_decode((string) $raw, true);
        if (is_array($decoded)) {
            return array_map('strval', array_values($decoded));
        }

        return [];
    }
}

if (! function_exists('fc_checkbox_single_checked')) {
    /**
     * Whether a single yes/no checkbox field is checked (legacy tinyint or string).
     */
    function fc_checkbox_single_checked(mixed $raw): bool
    {
        if ($raw === null || $raw === '' || $raw === false || $raw === 0 || $raw === '0') {
            return false;
        }
        if ($raw === true) {
            return true;
        }
        if (is_numeric($raw)) {
            return (int) $raw === 1;
        }

        return in_array(strtolower((string) $raw), ['1', 'true', 'yes', 'on'], true);
    }
}

if (! function_exists('fc_form_group_active_index')) {
    /**
     * Index of the active group tab within a step (for ?group= query param after save).
     *
     * @param  iterable<int, object{group_name?: string}|array{group_name?: string}>  $groups
     */
    function fc_form_group_active_index(iterable $groups, ?string $activeGroupName = null): int
    {
        if ($activeGroupName === null || $activeGroupName === '') {
            return 0;
        }

        $index = 0;
        foreach ($groups as $group) {
            $name = is_object($group)
                ? ($group->group_name ?? null)
                : ($group['group_name'] ?? null);
            if ($name === $activeGroupName) {
                return $index;
            }
            $index++;
        }

        return 0;
    }
}

if (! function_exists('fc_form_first_group_name')) {
    /**
     * @param  iterable<int, object{group_name?: string}|array{group_name?: string}>  $groups
     */
    function fc_form_first_group_name(iterable $groups): ?string
    {
        foreach ($groups as $group) {
            $name = is_object($group)
                ? ($group->group_name ?? null)
                : ($group['group_name'] ?? null);
            if ($name !== null && $name !== '') {
                return (string) $name;
            }
        }

        return null;
    }
}

if (! function_exists('fc_ini_size_to_bytes')) {
    function fc_ini_size_to_bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return PHP_INT_MAX;
        }

        $unit = strtolower(substr($value, -1));
        $number = (float) $value;

        return (int) match ($unit) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => (float) $value,
        };
    }
}

if (! function_exists('fc_word_count')) {
    /**
     * Words in a free-text answer: runs of non-whitespace, Unicode-aware (Hindi counts).
     * The min_words / max_words rules and the live counter on the form (same regex in JS)
     * both use this definition, so the number a trainee sees is the number that is checked.
     */
    function fc_word_count(?string $text): int
    {
        $text = trim((string) $text);

        return $text === '' ? 0 : count(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY));
    }
}

if (! function_exists('fc_text_length_limits')) {
    /**
     * Word and character limits read from a field's validation rules, for the live counter.
     * `min:` / `max:` are characters (Laravel's meaning for strings); `min_words:` /
     * `max_words:` are words. Missing limits are null.
     *
     * @return array{min_words: ?int, max_words: ?int, min_chars: ?int, max_chars: ?int}
     */
    function fc_text_length_limits(?string $rules): array
    {
        $out = ['min_words' => null, 'max_words' => null, 'min_chars' => null, 'max_chars' => null];

        foreach (explode('|', (string) $rules) as $rule) {
            if (preg_match('/^\s*(min_words|max_words|min|max):(\d+)\s*$/', $rule, $m)) {
                $key = match ($m[1]) {
                    'min' => 'min_chars',
                    'max' => 'max_chars',
                    default => $m[1],
                };
                $out[$key] = (int) $m[2];
            }
        }

        return $out;
    }
}

if (! function_exists('fc_file_upload_hint')) {
    /**
     * Human-readable upload hint from Laravel validation_rules (e.g. "nullable|file|mimes:pdf,jpg|max:10240").
     */
    function fc_file_upload_hint(?string $validationRules, ?int $fileMaxKb = null): string
    {
        $maxKb = $fileMaxKb ?? 5120;
        $mimes = ['pdf', 'jpg', 'jpeg', 'png'];

        if ($validationRules) {
            if ($fileMaxKb === null && preg_match('/max:(\d+)/', $validationRules, $m)) {
                $maxKb = (int) $m[1];
            }
            if (preg_match('/mimes:([^|]+)/', $validationRules, $m)) {
                $mimes = array_map('trim', explode(',', $m[1]));
            }
        }

        $labels = [];
        foreach ($mimes as $ext) {
            $labels[] = match (strtolower($ext)) {
                'pdf' => 'PDF',
                'jpg', 'jpeg' => 'JPG',
                'png' => 'PNG',
                default => strtoupper($ext),
            };
        }
        $types = implode(', ', array_values(array_unique($labels)));

        $sizeLabel = $maxKb >= 1024 && $maxKb % 1024 === 0
            ? ($maxKb / 1024).' MB'
            : ($maxKb >= 1024 ? round($maxKb / 1024, 1).' MB' : $maxKb.' KB');

        return $types.', max '.$sizeLabel;
    }
}

if (! function_exists('fc_report_apply_tracker_user_resolution')) {
    /**
     * Join credentials (+ roster) so admin reports can show login name, not raw tracker user_id.
     *
     * @param  \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder  $query
     */
    function fc_report_apply_tracker_user_resolution($query, string $trackerTable, ?string $alias = null): string
    {
        $t = $alias ?? $trackerTable;
        $u = fc_user_col($trackerTable);

        if ($u !== 'user_id') {
            $query->leftJoin('user_credentials as uc', "{$t}.{$u}", '=', 'uc.user_name');

            return 'username_legacy';
        }

        $query->leftJoin('user_credentials as uc', "{$t}.user_id", '=', 'uc.pk');

        if (fc_schema_has_table('fc_registration_master')) {
            $query->leftJoin('fc_registration_master as frm', 'frm.pk', '=', "{$t}.user_id")
                ->leftJoin('user_credentials as uc_frm', 'uc_frm.user_name', '=', 'frm.user_id');
        }

        return 'user_id';
    }
}

if (! function_exists('fc_report_login_username_sql')) {
    function fc_report_login_username_sql(string $trackerTable, ?string $alias = null): string
    {
        $t = $alias ?? $trackerTable;
        $u = fc_user_col($trackerTable);

        // `frm` / `uc_frm` only exist when the tracker is keyed by user_id — mirror the
        // join conditions in fc_report_apply_tracker_user_resolution() exactly, or this
        // SQL references aliases that were never joined.
        $hasRoster = $u === 'user_id' && fc_schema_has_table('fc_registration_master');

        $parts = [];

        if ($hasRoster) {
            // The tracker's user_id is NOT one id space: it holds a user_credentials.pk for a
            // migrated trainee and an fc_registration_master.pk for one who registered through
            // /fc/login and was never migrated (see fc_user_val()). Both tables number from 1,
            // so one integer can be a live credentials pk AND a live roster pk belonging to two
            // DIFFERENT people. Reading credentials first therefore rendered a stranger's
            // username — roster pk 3 ("shailitm") displayed as credentials pk 3 ("rohit.kumar").
            //
            // fc_user_val() switches to storing the CREDENTIALS pk the moment a trainee is
            // migrated. So a roster row whose username owns no credentials record proves this
            // id is still in the roster id space, and the roster username is the right one.
            // Resolve that case first; every other case keeps the original ordering.
            $parts[] = fc_report_roster_username_case('frm');
        }

        $parts[] = "NULLIF(TRIM(uc.user_name), '')";

        if ($hasRoster) {
            $parts[] = "NULLIF(TRIM(frm.user_id), '')";
            $parts[] = "NULLIF(TRIM(uc_frm.user_name), '')";
        }

        $parts[] = "CAST(`{$t}`.`{$u}` AS CHAR)";

        return 'COALESCE('.implode(', ', $parts).')';
    }
}

if (! function_exists('fc_report_ot_code_sql')) {
    /**
     * The trainee's OT code for an FC report row, keyed on the SQL of the login username the row
     * already resolves to (normally fc_report_login_username_sql()), because the tracker id alone
     * mixes two id spaces. Read from student_master: fc_registration_master.generated_OT_code is
     * never filled.
     */
    function fc_report_ot_code_sql(string $loginUsernameSql): string
    {
        return '(SELECT NULLIF(TRIM(ot_sm.generated_OT_code), \'\') FROM user_credentials ot_uc'
            .' JOIN student_master ot_sm ON ot_sm.pk = ot_uc.user_id'
            ." WHERE ot_uc.user_category = 'S'"
            .' AND ot_uc.user_name = '.$loginUsernameSql
            .' LIMIT 1)';
    }
}

if (! function_exists('fc_report_pk_username_sql')) {
    /**
     * The login username for an FC row whose id is ALSO joined as `uc` (user_credentials.pk),
     * `frm` (fc_registration_master.pk) and `s1`. That id is a credentials pk or a roster pk,
     * so it is resolved roster-first, the same rule as fc_report_login_username_sql().
     */
    function fc_report_pk_username_sql(): string
    {
        return fc_schema_has_table('fc_registration_master')
            ? 'COALESCE('.fc_report_roster_username_case('frm').", NULLIF(TRIM(uc.user_name),''), NULLIF(TRIM(frm.user_id),''))"
            : "NULLIF(TRIM(uc.user_name),'')";
    }
}

if (! function_exists('fc_report_ot_code_for_id')) {
    /** OT code of the trainee an FC report id (student_master_firsts' user key) names, or null. */
    function fc_report_ot_code_for_id($id): ?string
    {
        if ($id === null || (string) $id === '') {
            return null;
        }

        $query = DB::query()->fromSub(DB::query()->selectRaw('? as id', [(string) $id]), 'x')
            ->leftJoin('student_master_firsts as s1', 's1.'.fc_user_col('student_master_firsts'), '=', 'x.id')
            ->leftJoin('user_credentials as uc', 'uc.pk', '=', 'x.id');
        if (fc_schema_has_table('fc_registration_master')) {
            $query->leftJoin('fc_registration_master as frm', 'frm.pk', '=', 'x.id');
        }

        $code = $query->value(DB::raw(fc_report_ot_code_sql(fc_report_pk_username_sql())));

        return $code !== null && $code !== '' ? (string) $code : null;
    }
}


if (! function_exists('fc_archive_entry_stem')) {
    /**
     * The ONE archive naming rule: <username>_<rank>_<exam year>.
     *
     * Every FC download that names something after a trainee — ZIP folders, per-trainee PDFs,
     * exported photos — goes through this, because five call sites previously each rolled their
     * own and drifted: two used the full name instead of the username, and two disagreed on
     * whether the name or the username came first.
     *
     * Blank parts are dropped rather than left as stray underscores ("lbs0999", not "lbs0999__"),
     * and $fallback is used when the username reduces to nothing — a folder called "_154_2026"
     * identifies nobody.
     *
     * Collisions get a numeric suffix and are tracked case-insensitively, because Windows and
     * macOS treat "Ravi_Kumar" and "ravi_kumar" as the same entry when the archive is unpacked.
     *
     * @param  array<string,int>  $used  by reference — the collision ledger for this archive
     */
    function fc_archive_entry_stem(
        ?string $username,
        ?string $rank,
        ?string $examYear,
        string $fallback,
        array &$used
    ): string {
        $clean = static fn ($v) => trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', (string) $v), '_');

        $name = $clean($username);
        if ($name === '') {
            $name = $clean($fallback);
        }
        if ($name === '') {
            $name = 'trainee_'.(count($used) + 1);
        }

        $stem = implode('_', array_filter(
            [$name, $clean($rank), $clean($examYear)],
            static fn ($v) => $v !== ''
        ));

        $key = strtolower($stem);
        if (isset($used[$key])) {
            $stem .= '_'.(++$used[$key]);
        } else {
            $used[$key] = 1;
        }

        return $stem;
    }
}

if (! function_exists('fc_report_roster_username_case')) {
    /**
     * SQL deciding when the ROSTER username is the right one for a tracker row.
     *
     * The tracker's user_id is either a user_credentials.pk or an fc_registration_master.pk,
     * and both tables number from 1 — so one integer can be a live credentials pk AND a live
     * roster pk belonging to two different people. fc_user_val() stores the CREDENTIALS pk from
     * the moment a trainee is migrated, so a roster row whose username owns no credentials
     * record proves this id is still a roster pk and the roster username is the correct one.
     *
     * Returns an expression usable as the FIRST arm of a COALESCE; NULL when it does not apply.
     */
    function fc_report_roster_username_case(string $frmAlias = 'frm', ?string $identityAlias = 's1'): string
    {
        $f = $frmAlias;

        // IDENTITY CORROBORATION.
        //
        // A roster row sitting at the same number proves nothing on its own. The migration test
        // below establishes that the roster PERSON has no login — it does not establish that the
        // roster person is the trainee on this row. Because the two pk spaces overlap, the row
        // may belong to somebody else entirely, and preferring their username would be the same
        // wrong-identity bug this CASE exists to fix, running in the other direction.
        //
        // So where the trainee's own profile carries a mobile or an email, require it to match
        // the roster row before trusting the roster username. Where it carries neither there is
        // nothing to compare against and the migration test stands alone — that residue is the
        // only case this cannot decide, and it is the one where no evidence exists either way.
        $corroborated = '1 = 1';
        if ($identityAlias !== null) {
            $s = $identityAlias;
            $checks = [];

            if (fc_schema_has_column('student_master_firsts', 'mobile_no')
                && fc_schema_has_column('fc_registration_master', 'contact_no')) {
                $checks[] = "NULLIF(TRIM(`{$s}`.`mobile_no`), '') IS NULL";
                $checks[] = "NULLIF(TRIM(`{$f}`.`contact_no`), '') IS NULL";
                $checks[] = "TRIM(`{$s}`.`mobile_no`) = TRIM(`{$f}`.`contact_no`)";
            }

            if (fc_schema_has_column('student_master_firsts', 'email')
                && fc_schema_has_column('fc_registration_master', 'email')) {
                $checks[] = "(NULLIF(TRIM(`{$s}`.`email`), '') IS NOT NULL
                              AND LOWER(TRIM(`{$s}`.`email`)) = LOWER(TRIM(`{$f}`.`email`)))";
            }

            if ($checks !== []) {
                $corroborated = '('.implode("\n                           OR ", $checks).')';
            }
        }

        return "CASE WHEN `{$f}`.`pk` IS NOT NULL
                      AND NULLIF(TRIM(`{$f}`.`user_id`), '') IS NOT NULL
                      AND NOT EXISTS (
                            SELECT 1 FROM user_credentials uc_chk
                             WHERE uc_chk.user_name = `{$f}`.`user_id`
                      )
                      AND {$corroborated}
                     THEN TRIM(`{$f}`.`user_id`) END";
    }
}

if (! function_exists('fc_report_roster_alias_joined')) {
    /**
     * Is the `frm` roster alias part of this query?
     *
     * fc_report_apply_tracker_user_resolution() joins it only for user_id-keyed trackers, and
     * the search builders have no $form to re-derive that from, so the query's own join list is
     * the authority — naming frm.user_id without the join is an unknown-column error.
     *
     * @param  \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder  $query
     */
    function fc_report_roster_alias_joined($query): bool
    {
        if (! fc_schema_has_table('fc_registration_master')) {
            return false;
        }

        $inner = method_exists($query, 'getQuery') ? $query->getQuery() : $query;

        foreach ($inner->joins ?? [] as $join) {
            $table = $join->table ?? null;
            if (is_string($table) && preg_match('/\bas\s+frm\b/i', $table)) {
                return true;
            }
        }

        return false;
    }
}

if (! function_exists('fc_report_route_user_id_sql')) {
    function fc_report_route_user_id_sql(string $trackerTable, ?string $alias = null): string
    {
        $t = $alias ?? $trackerTable;

        if (fc_schema_has_table('fc_registration_master')) {
            return "COALESCE(uc.pk, uc_frm.pk, `{$t}`.`user_id`)";
        }

        return "COALESCE(uc.pk, `{$t}`.`user_id`)";
    }
}

if (! function_exists('fc_report_join_student_master_firsts')) {
    /**
     * @param  \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder  $query
     */
    function fc_report_join_student_master_firsts($query, string $trackerTable, ?string $alias = null): void
    {
        $t = $alias ?? $trackerTable;
        $u = fc_user_col($trackerTable);
        $s1Col = fc_user_col('student_master_firsts');

        $query->leftJoin('student_master_firsts as s1', function ($join) use ($t, $u, $s1Col) {
            if ($u !== 'user_id') {
                $join->on("s1.{$s1Col}", '=', "{$t}.{$u}");

                return;
            }

            $join->on(function ($join) use ($t, $s1Col) {
                $join->on("s1.{$s1Col}", '=', "{$t}.user_id");

                if (fc_schema_has_column('student_master_firsts', 'user_id')) {
                    $join->orOn('s1.user_id', '=', 'uc.pk');
                    if (fc_schema_has_table('fc_registration_master')) {
                        $join->orOn('s1.user_id', '=', 'uc_frm.pk');
                    }
                }

                if (fc_schema_has_table('fc_registration_master')
                    && fc_schema_has_column('student_master_firsts', 'username')) {
                    $join->orOn('s1.username', '=', 'frm.user_id');
                }
            });
        });
    }
}

if (! function_exists('build_memo_notice_template_snapshot')) {
    /**
     * Freeze a memo/notice/discipline-memo template's display fields into a JSON
     * blob at send time, so editing the template afterwards doesn't change what
     * an OT already sees for something already sent to them.
     *
     * @param int|string|null $templatePk
     * @return string|null
     */
    function build_memo_notice_template_snapshot($templatePk)
    {
        if (empty($templatePk)) {
            return null;
        }

        $template = DB::table('memo_notice_templates')->where('pk', $templatePk)->first();
        if (! $template) {
            return null;
        }

        return json_encode([
            'title' => $template->title,
            'director_name' => $template->director_name,
            'director_designation' => $template->director_designation,
            'content' => $template->content,
            'signature_image' => $template->signature_image,
        ]);
    }
}

if (! function_exists('apply_memo_notice_template_snapshot')) {
    /**
     * Overlay a stored template_snapshot onto a live-joined template_details row
     * (as used by CourseAttendanceNoticeMapController's notice/memo viewers), so
     * an already-sent notice/memo keeps showing what was frozen at send time.
     * Rows sent before this feature existed have no snapshot yet, so they keep
     * showing the live-joined (current) template — the old behaviour.
     *
     * @param object|null $row
     * @return object|null
     */
    function apply_memo_notice_template_snapshot($row)
    {
        if (! $row || empty($row->template_snapshot)) {
            return $row;
        }

        $snapshot = json_decode($row->template_snapshot, true);
        if (! is_array($snapshot)) {
            return $row;
        }

        foreach (['title', 'director_name', 'director_designation', 'content', 'signature_image'] as $field) {
            if (array_key_exists($field, $snapshot)) {
                $row->$field = $snapshot[$field];
            }
        }

        return $row;
    }
}

if (! function_exists('resolve_default_memo_notice_template_pk')) {
    /**
     * The same "latest active template for this course + type" fallback used by
     * the live COALESCE joins in CourseAttendanceNoticeMapController, extracted so
     * it can also run at send time (to pin + snapshot a template for sends that
     * don't let the user pick one explicitly, e.g. a direct notice).
     *
     * @param int|string $coursePk
     * @param string $type 'Notice' or 'Memo'
     * @return int|null
     */
    function resolve_default_memo_notice_template_pk($coursePk, string $type)
    {
        if (empty($coursePk)) {
            return null;
        }

        return DB::table('memo_notice_templates')
            ->where('course_master_pk', $coursePk)
            ->where('memo_notice_type', $type)
            ->where('active_inactive', 1)
            ->whereNull('deleted_at')
            ->orderByDesc('pk')
            ->value('pk');
    }
}

if (! function_exists('resolve_default_discipline_memo_template_pk')) {
    /**
     * Discipline Memo template fallback: discipline-specific template for this
     * course first, else the course-wide one (discipline_master_pk null). Same
     * precedence as MemoDisciplineController's getTemplatesByDiscipline()/update().
     *
     * @param int|string $coursePk
     * @param int|string|null $disciplinePk
     * @return int|null
     */
    function resolve_default_discipline_memo_template_pk($coursePk, $disciplinePk = null)
    {
        if (empty($coursePk)) {
            return null;
        }

        return DB::table('memo_notice_templates')
            ->where('course_master_pk', $coursePk)
            ->where('memo_notice_type', 'Discipline Memo')
            ->where('active_inactive', 1)
            ->whereNull('deleted_at')
            ->where(function ($q) use ($disciplinePk) {
                $q->whereNull('discipline_master_pk');
                if ($disciplinePk) {
                    $q->orWhere('discipline_master_pk', $disciplinePk);
                }
            })
            ->orderByRaw('discipline_master_pk IS NULL')
            ->orderBy('title')
            ->value('pk');
    }
}

if (! function_exists('fc_document_date')) {
    /**
     * Batch-frozen ceremony date for FC joining documents (single source:
     * config('fc.document_declaration_date')).
     *
     * @param  string  $format  'iso' → Y-m-d (for <input type="date">);
     *                          'display' → d-m-Y (the form the PDFs print).
     */
    function fc_document_date(string $format = 'display'): string
    {
        $iso = (string) config('fc.document_declaration_date');

        if ($format === 'iso') {
            return $iso;
        }

        try {
            return \Carbon\Carbon::parse($iso)->format('d-m-Y');
        } catch (\Throwable $e) {
            return $iso;
        }
    }
}

if (! function_exists('sanitize_export_cell')) {
    /**
     * Neutralise CSV/XLSX formula injection: a cell whose first character is one
     * Excel/LibreOffice/Sheets treats as a formula prefix (= + - @) or a leading
     * tab/CR gets a leading single quote, forcing spreadsheet apps to treat it as
     * text instead of evaluating it. Use for any exported column sourced from
     * free text an unprivileged user typed (description, remarks, comments, ...).
     *
     * @param  mixed  $value
     */
    function sanitize_export_cell($value): string
    {
        $value = (string) $value;

        if ($value !== '' && preg_match('/^[=+\-@\t\r]/', $value)) {
            return "'" . $value;
        }

        return $value;
    }
}

if (! function_exists('fc_kra_sn_img')) {
    /**
     * Return an inline <img> for the Devanagari "क्र.सं." label, as a base64 data URI.
     *
     * mPDF's Indic shaper renders the "क्र" rakaar conjunct as a faint/near-invisible
     * stroke at small header sizes, so the document-form PDFs embed this pre-rendered
     * (Chrome/HarfBuzz-shaped) image instead — only this one label is an image, the rest
     * of every form stays plain mPDF text. Cached per request.
     *
     * @param  string  $height  CSS height for the label (match the surrounding font).
     */
    function fc_kra_sn_img(string $height = '9pt'): string
    {
        static $data = null;
        if ($data === null) {
            $path = resource_path('images/fc/kra_sn.png');
            $data = (is_file($path) && is_readable($path))
                ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($path))
                : '';
        }
        if ($data === '') {
            return 'क्र.सं.'; // asset missing → fall back to text
        }

        return '<img src="'.$data.'" alt="क्र.सं." style="height:'.$height.'; vertical-align:middle;">';
    }
}

if (! function_exists('safe_upload_extension')) {
    /**
     * The extension an uploaded file should be STORED under.
     *
     * Always derived from the file's content, never from the name the client sent.
     * getClientOriginalExtension() is attacker-controlled: Laravel's mimes:/image
     * rules validate guessExtension() (content), so the two are independent, and
     * naming a stored file from the client value lets a genuine PNG called
     * "payload.html" land as .html on a public disk, where the browser reads it back
     * as markup rather than as an image. Laravel's own upload guard blocks only
     * php/php3/php4/php5/php7/php8/phtml/phar, so .html, .htm, .svg and .xhtml are
     * not covered by it.
     *
     * Safe wherever the field carries a mimes:, mimetypes: or image rule, because
     * validateMimes() then guarantees guessExtension() is a member of the allow-list.
     * On an UNVALIDATED field guessExtension() is unconstrained and may return null,
     * which is what $fallback is for - but an unvalidated upload field is itself the
     * thing to fix.
     *
     * @param  \Illuminate\Http\UploadedFile|null  $file
     */
    function safe_upload_extension($file, string $fallback = 'dat'): string
    {
        if (! $file || ! is_object($file) || ! method_exists($file, 'guessExtension')) {
            return $fallback;
        }

        return strtolower((string) $file->guessExtension() ?: $fallback);
    }
}
