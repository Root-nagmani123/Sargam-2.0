<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Course Coordinator approves an examination drive component by component (Exam Drive Date
 * Confirmation: "Save Draft and Approve selected"). A component row records when and by whom its
 * slot was approved; the drive is approved once every component is. Components of drives approved
 * before this are marked approved with the drive's own approval.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('examination_drive_component_maps', function (Blueprint $table) {
            if (! Schema::hasColumn('examination_drive_component_maps', 'cc_approved_at')) {
                $table->dateTime('cc_approved_at')->nullable()->after('proposed_end_at');
            }
            if (! Schema::hasColumn('examination_drive_component_maps', 'cc_approved_by')) {
                $table->unsignedBigInteger('cc_approved_by')->nullable()->after('cc_approved_at');
            }
        });

        DB::table('examination_drive_component_maps as m')
            ->join('examination_drives as d', 'd.id', '=', 'm.examination_drive_id')
            ->where('d.cc_status', 'approved')
            ->whereNull('m.cc_approved_at')
            ->update([
                'm.cc_approved_at' => DB::raw('COALESCE(d.cc_action_at, d.modified_date, NOW())'),
                'm.cc_approved_by' => DB::raw('d.cc_action_by'),
            ]);
    }

    public function down(): void
    {
        Schema::table('examination_drive_component_maps', function (Blueprint $table) {
            foreach (['cc_approved_by', 'cc_approved_at'] as $column) {
                if (Schema::hasColumn('examination_drive_component_maps', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
