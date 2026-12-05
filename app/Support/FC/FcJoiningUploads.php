<?php

namespace App\Support\FC;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * fc_joining_documents_user_uploads can hold MORE THAN ONE row per user_id.
 *
 * The table has no unique key on user_id, and the trainee's save paths used to "read, then
 * insert if missing" as two steps. Several documents uploaded in the same second each found no
 * row and each inserted one (seen on production: up to 7 rows for one trainee, 6 in one second).
 * After that, single-file uploads updated EVERY row while the fill-in forms (updateOrInsert →
 * LIMIT 1) updated only the first, so the first row holds every document and the extra rows lack
 * the fill-in PDFs. Anything that kept "one row per user" (keyBy) showed whichever row came last:
 * the Document Checklist reported nine mandatory documents missing for trainees whose step is
 * genuinely complete, and Export Docs left those PDFs out of the ZIP.
 *
 * mergedByUser() is the read side: one row per user, combining all of that user's rows.
 * withUserLock() is the write side: serialises a user's saves so no new duplicate is created.
 * Neither changes any stored data.
 */
class FcJoiningUploads
{
    public const TABLE = 'fc_joining_documents_user_uploads';

    /**
     * One combined row per user_id, keyed by (string) user_id.
     *
     * For every column the value comes from the most recently updated row that has one (ties:
     * the lowest pk — the row the fill-in forms write to). On production data that is the newest
     * file in every case where two rows disagree. A user with a single row gets that row as is.
     *
     * @param  iterable<int|string>  $userIds
     * @return Collection<string, object>
     */
    public static function mergedByUser(iterable $userIds): Collection
    {
        $ids = collect($userIds)->filter(fn ($id) => $id !== null && $id !== '')->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return DB::table(self::TABLE)
            ->whereIn('user_id', $ids->all())
            ->get()
            ->groupBy(fn ($row) => (string) $row->user_id)
            ->map(fn (Collection $rows) => self::merge($rows));
    }

    /** @param  Collection<int, object>  $rows */
    private static function merge(Collection $rows): object
    {
        if ($rows->count() === 1) {
            return $rows->first();
        }

        // Newest first; on equal updated_at, lowest pk first.
        $ordered = $rows->sort(function ($a, $b) {
            $byTime = strcmp((string) ($b->updated_at ?? ''), (string) ($a->updated_at ?? ''));

            return $byTime !== 0 ? $byTime : ((int) $a->pk <=> (int) $b->pk);
        })->values();

        $merged = clone $ordered->first();
        foreach (array_keys(get_object_vars($merged)) as $col) {
            foreach ($ordered as $row) {
                $value = $row->{$col} ?? null;
                if ($value !== null && $value !== '') {
                    $merged->{$col} = $value;
                    break;
                }
            }
        }
        // Identity of the combined row: the earliest row's pk and created_at.
        $earliest = $rows->sortBy('pk')->first();
        $merged->pk = $earliest->pk;
        $merged->created_at = $earliest->created_at;

        return $merged;
    }

    /**
     * Run $write while holding a per-trainee database lock, so two saves for the same trainee
     * cannot both find "no row" and both insert one. Keyed by the logged-in trainee id (one lock
     * for all of their registration writes), so it also covers a save that writes several tables
     * inside one transaction — wrap the WHOLE transaction, or a second save could read before the
     * first one commits.
     *
     * A MySQL named lock (GET_LOCK), not a cache lock: shared by every web server using this
     * database, no schema change. If it cannot be taken within 10 s the write still runs — the
     * old, unlocked behaviour — rather than failing the trainee's upload.
     *
     * @template T
     * @param  callable(): T  $write
     * @return T
     */
    public static function withUserLock(int|string $userId, callable $write)
    {
        $name = 'fcreg-save:'.$userId;
        $locked = false;
        try {
            $locked = (int) (DB::selectOne('SELECT GET_LOCK(?, 10) AS l', [$name])->l ?? 0) === 1;
        } catch (\Throwable $e) {
            // A driver without GET_LOCK (e.g. SQLite in tests): fall through unlocked.
        }

        try {
            return $write();
        } finally {
            if ($locked) {
                DB::selectOne('SELECT RELEASE_LOCK(?) AS r', [$name]);
            }
        }
    }
}
