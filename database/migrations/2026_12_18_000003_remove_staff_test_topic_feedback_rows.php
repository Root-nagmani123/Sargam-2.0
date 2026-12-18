<?php

use App\Support\FeedbackReportCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Before the trainee-only rule on session feedback (PR #334 F-074, 2026-10-12), staff logins could
 * submit it, and CalendarController stored their user_id as student_master_pk. A staff user_id
 * counts employees, so those rows point at no student. On testsargam10 there are three, from
 * December 2025, with remarks "ok", "test" and "qwerty" (one topic is "END to END testing"), on
 * real sessions of real faculty, so they show in those faculty's feedback reports.
 *
 * Staff and trainee ids overlap, so a row only counts as a staff row when its student is missing,
 * a non-trainee login has that user_id, no trainee login does, and the id has no course enrolment
 * and no attendance: the trainees whose student rows were deleted all have both.
 *
 * They are copied to a backup table and deleted; down() puts them back and drops the backup.
 */
return new class extends Migration
{
    private const BACKUP = 'topic_feedback_removed_staff_rows';

    private const STAFF_ROWS = "
        tf.created_date < '2026-10-12'
        AND NOT EXISTS (SELECT 1 FROM student_master s WHERE s.pk = tf.student_master_pk)
        AND EXISTS (SELECT 1 FROM user_credentials u WHERE u.user_id = tf.student_master_pk AND IFNULL(u.user_category, '') <> 'S')
        AND NOT EXISTS (SELECT 1 FROM user_credentials u WHERE u.user_id = tf.student_master_pk AND u.user_category = 'S')
        AND NOT EXISTS (SELECT 1 FROM student_master_course__map m WHERE m.student_master_pk = tf.student_master_pk)
        AND NOT EXISTS (SELECT 1 FROM course_student_attendance a WHERE a.Student_master_pk = tf.student_master_pk)";

    public function up(): void
    {
        if (Schema::hasTable(self::BACKUP)) {
            return;
        }

        $pks = DB::table('topic_feedback as tf')->whereRaw(self::STAFF_ROWS)->pluck('tf.pk')->all();
        if ($pks === []) {
            return;
        }

        $in = implode(',', array_map('intval', $pks));
        DB::statement('CREATE TABLE ' . self::BACKUP . ' LIKE topic_feedback');
        DB::transaction(function () use ($in) {
            DB::statement('INSERT INTO ' . self::BACKUP . " SELECT * FROM topic_feedback WHERE pk IN ({$in})");
            DB::statement("DELETE FROM topic_feedback WHERE pk IN ({$in})");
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
