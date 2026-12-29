<?php

namespace App\Http\Controllers\Admin\COE\Concerns;

use App\Support\DataTableRedisCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Redis cache for a COE list page whose index() renders every row (client-side CoeGrid).
 *
 * The cache key holds:
 *  - an epoch per page (`coe:<page>:list_epoch`), bumped after every non-GET request of
 *    the controllers that write that page's data (see bumpIndexCacheOnWrite());
 *  - a fingerprint of the source tables (COUNT, MAX(pk), MAX(modified_date)), so a change
 *    made on another screen shows on the next load as well.
 * An edit that moves none of those (e.g. a raw update without modified_date) shows once
 * the TTL runs out. Any cache failure falls back to the database
 * (DataTableRedisCache::remember), so the page works without Redis.
 *
 * Per page: COE_<PAGE>_CACHE_ENABLED (default true) and COE_<PAGE>_CACHE_SECONDS
 * (default 300), e.g. COE_ROLL_NUMBER_CACHE_ENABLED.
 */
trait CachesIndexPage
{
    private static int $indexCacheDefaultSeconds = 300;

    /**
     * After any write request of this controller, mark the given pages' cached lists stale.
     *
     * @param  array<int, string>  $pages  e.g. ['roll_number', 'ot_laptop_status']
     * @param  array<int, string>  $except  methods whose POST changes no list (autosaved draft, OTP, export)
     */
    protected function bumpIndexCacheOnWrite(array $pages, array $except = []): void
    {
        $this->middleware(function (Request $request, \Closure $next) use ($pages, $except) {
            $response = $next($request);
            if (! $request->isMethodSafe() && ! in_array($request->route()?->getActionMethod(), $except, true)) {
                foreach ($pages as $page) {
                    self::bumpIndexCache($page);
                }
            }

            return $response;
        });
    }

    public static function bumpIndexCache(string $page): void
    {
        DataTableRedisCache::bumpListEpoch("coe:{$page}:list_epoch", "COE {$page} list");
    }

    /**
     * @param  array<string, mixed>  $keyParts  what the data depends on (scope, date, …)
     * @param  array<string, string|array{0: string, 1: string|null}|null>  $tables  table => its
     *         modified-date column (null = none; key `pk`), or [key column, modified column]
     * @param  callable(): array<string, mixed>  $build  plain arrays / scalars / stdClass only
     * @return array<string, mixed>
     */
    protected function cachedIndexData(string $page, array $keyParts, array $tables, callable $build): array
    {
        $env = strtoupper("COE_{$page}_CACHE");
        $ttl = (int) env("{$env}_SECONDS", self::$indexCacheDefaultSeconds);

        $key = "coe:{$page}:index:v1:" . md5(json_encode([
            'parts' => $keyParts,
            'epoch' => DataTableRedisCache::readListEpoch("coe:{$page}:list_epoch"),
            'source' => $this->sourceFingerprint($tables),
        ]));

        return DataTableRedisCache::remember(
            $key,
            ['enabled' => "{$env}_ENABLED", 'seconds' => "{$env}_SECONDS"],
            "COE {$page} list",
            $build,
            $ttl > 0 ? $ttl : self::$indexCacheDefaultSeconds
        );
    }

    /**
     * @param  array<string, string|array{0: string, 1: string|null}|null>  $tables
     * @return array<string, array<int, mixed>>
     */
    private function sourceFingerprint(array $tables): array
    {
        $out = [];
        foreach ($tables as $table => $spec) {
            [$key, $modified] = is_array($spec) ? $spec : ['pk', $spec];
            $row = DB::table($table)
                ->selectRaw("COUNT(*) as n, MAX({$key}) as m" . ($modified ? ", MAX({$modified}) as d" : ''))
                ->first();
            $out[$table] = [(int) $row->n, (int) $row->m, $row->d ?? null];
        }

        return $out;
    }
}
