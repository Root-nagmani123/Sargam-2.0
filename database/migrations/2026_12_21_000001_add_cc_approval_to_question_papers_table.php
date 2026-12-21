<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Question Paper Approval (CC), 2026-12-21: an objective paper whose faculty ticked who may see it
 * goes, once frozen, to the course's Course Coordinator; only after the CC approves do the ticked
 * users see the paper and its answer key (App\Support\COE\AnswerKeyAccess).
 *
 *   cc_status      null (not asked yet / not frozen) | pending | approved | rejected
 *   cc_remarks     the CC's reason for a Reject
 *   cc_decided_by  user_credentials.pk of the CC who approved / rejected
 *   cc_decided_at  when
 *
 * Idempotent: a column already there is left as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('question_papers', function (Blueprint $table) {
            if (! Schema::hasColumn('question_papers', 'cc_status')) {
                $table->string('cc_status', 20)->nullable()->after('answer_key_viewers');
            }
            if (! Schema::hasColumn('question_papers', 'cc_remarks')) {
                $table->string('cc_remarks', 500)->nullable()->after('cc_status');
            }
            if (! Schema::hasColumn('question_papers', 'cc_decided_by')) {
                $table->unsignedBigInteger('cc_decided_by')->nullable()->after('cc_remarks');
            }
            if (! Schema::hasColumn('question_papers', 'cc_decided_at')) {
                $table->dateTime('cc_decided_at')->nullable()->after('cc_decided_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('question_papers', function (Blueprint $table) {
            foreach (['cc_decided_at', 'cc_decided_by', 'cc_remarks', 'cc_status'] as $column) {
                if (Schema::hasColumn('question_papers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
