<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gives every Discipline Memo created before the template became optional an explicit
 * template pin, so the display code no longer needs a course-level fallback.
 *
 * Until 2a34c9df2 (2026-12-16 15:44:43 +0530) every memo was meant to carry a template.
 * A memo with neither memo_notice_template_pk nor template_snapshot — one from before
 * pinning existed, or one whose store-time default lookup found nothing — was shown
 * through MemoDiscipline::template(), a hasOne on course_master_pk alone: the first
 * Discipline Memo template of the course, of any discipline. From that commit on, a
 * memo without a template means "no template" and must show no template body, so the
 * fallback is removed. The two cases cannot be told apart by their columns, only by
 * when the row was created; this migration records the legacy case in the data.
 *
 * Each legacy row is pinned to the template the fallback showed: the lowest-pk,
 * not-soft-deleted "Discipline Memo" template of its course. The hasOne had no ORDER BY,
 * so MIN(pk) is the closest stable reading of "the first row MySQL returned"; it is not
 * guaranteed to be the exact row a given page showed. Only the pin is written, not a
 * template_snapshot, so these memos keep showing the template live, as they did. A row
 * whose course has no such template stays unpinned and shows none, as before.
 *
 * Cutoff: UNIX_TIMESTAMP() on the TIMESTAMP column compares in UTC whatever the session
 * time zone. A row created after the cutoff by a server still running the older build
 * (whose default lookup found nothing) is left unpinned and now shows no template;
 * that build only got there when no active template existed for the discipline.
 *
 * Update-only and idempotent: a row that already has a pin or a snapshot is not touched.
 */
return new class extends Migration
{
    /** 2026-12-16 10:14:43 UTC — commit 2a34c9df2, "make Template optional". */
    private const TEMPLATE_OPTIONAL_SINCE = 1797416083;

    public function up(): void
    {
        if (! Schema::hasTable('discipline_memo_status')
            || ! Schema::hasColumn('discipline_memo_status', 'memo_notice_template_pk')
            || ! Schema::hasColumn('discipline_memo_status', 'template_snapshot')) {
            return;
        }

        DB::update(
            "UPDATE discipline_memo_status d
                SET d.memo_notice_template_pk = (
                    SELECT MIN(t.pk) FROM memo_notice_templates t
                     WHERE t.course_master_pk = d.course_master_pk
                       AND t.memo_notice_type = 'Discipline Memo'
                       AND t.deleted_at IS NULL
                )
              WHERE d.memo_notice_template_pk IS NULL
                AND d.template_snapshot IS NULL
                AND (d.created_date IS NULL OR UNIX_TIMESTAMP(d.created_date) < ?)",
            [self::TEMPLATE_OPTIONAL_SINCE]
        );
    }

    public function down(): void
    {
        // Not reversed: after up() a backfilled pin is indistinguishable from one an
        // incharge has since chosen in the Edit modal, and clearing it would remove a
        // template a user picked.
    }
};
