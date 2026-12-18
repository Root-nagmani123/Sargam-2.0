<?php

use App\Support\FeedbackReportCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The first topic_feedback rows are developer test submissions from May-June 2025 ("fdhgfjgfjf",
 * "test error msg"), filed under student_master_pk 1, which is no student. Timetable pks have been
 * reused since, so the rows now sit on real sessions and show in the feedback reports of the
 * faculty they name, some on sessions those faculty did not teach. Most of them also carry
 * ratings that do not follow their stars.
 *
 * They are copied to a backup table and deleted; down() puts them back and drops the backup.
 * Nothing references topic_feedback rows by key. Where a student 1 exists, nothing is deleted.
 */
return new class extends Migration
{
    private const BACKUP = 'topic_feedback_removed_test_rows';

    private const TEST_ROWS = "student_master_pk = 1 AND created_date < '2025-07-01'";

    public function up(): void
    {
        if (Schema::hasTable(self::BACKUP) || DB::table('student_master')->where('pk', 1)->exists()) {
            return;
        }

        if (! DB::table('topic_feedback')->whereRaw(self::TEST_ROWS)->exists()) {
            return;
        }

        DB::statement('CREATE TABLE ' . self::BACKUP . ' LIKE topic_feedback');
        DB::transaction(function () {
            DB::statement('INSERT INTO ' . self::BACKUP . ' SELECT * FROM topic_feedback WHERE ' . self::TEST_ROWS);
            DB::statement('DELETE FROM topic_feedback WHERE ' . self::TEST_ROWS);
        });

        // Report lookups are cached; retire them so the deleted rows stop showing at once.
        FeedbackReportCache::bust();
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::BACKUP)) {
            return;
        }

        DB::statement('INSERT INTO topic_feedback SELECT * FROM ' . self::BACKUP);
        Schema::drop(self::BACKUP);
        FeedbackReportCache::bust();
    }
};
