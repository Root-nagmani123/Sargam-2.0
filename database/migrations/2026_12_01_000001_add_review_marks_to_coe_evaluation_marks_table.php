<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * COE Director Assessment: the Training Section's own marks and remarks on a Director paper
 * the faculty evaluate (Evaluation Through = Faculty). The faculty's marks / remarks stay in
 * `marks` / `remarks`; the reviewer's go here, so neither overwrites the other (2026-12-01).
 * A result counts the reviewer's marks once given (EvaluationMark::resultSource()).
 *
 *   ALTER TABLE coe_evaluation_marks
 *     ADD COLUMN review_marks decimal(6,2) NULL DEFAULT NULL AFTER remarks,
 *     ADD COLUMN review_remarks varchar(500) NULL DEFAULT NULL AFTER review_marks;
 *
 * Idempotent: columns already added by the DBA are left as they are.
 */
return new class extends Migration
{
    private const TABLE = 'coe_evaluation_marks';

    public function up(): void
    {
        $after = Schema::hasColumn(self::TABLE, 'remarks') ? 'remarks' : 'is_absent';
        if (! Schema::hasColumn(self::TABLE, 'review_marks')) {
            Schema::table(self::TABLE, function (Blueprint $table) use ($after) {
                $table->decimal('review_marks', 6, 2)->nullable()->after($after);
            });
        }
        if (! Schema::hasColumn(self::TABLE, 'review_remarks')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->string('review_remarks', 500)->nullable()->after('review_marks');
            });
        }
    }

    /** Left in place: the reviewers' marks must not be dropped by a rollback. Drop by hand if ever needed. */
    public function down(): void
    {
    }
};
