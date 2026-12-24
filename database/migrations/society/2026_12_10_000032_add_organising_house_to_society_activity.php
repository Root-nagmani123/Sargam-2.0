<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * BRD v1.2 Feature M (Activity Participation), BR-M3: the organising house of an activity is
 * the House of the office bearer who created it, taken when it is published, so a later
 * House change does not rewrite past reports.
 *
 * Activities already published get their creator's House in the course now.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('society_activity')) {
            return;
        }
        if (! Schema::hasColumn('society_activity', 'organising_house_group_pk')) {
            Schema::table('society_activity', function (Blueprint $table) {
                $table->unsignedBigInteger('organising_house_group_pk')->nullable()->after('created_by_student_pk');
            });
        }

        $rows = DB::table('society_activity')->where('status', 'PUBLISHED')->whereNull('organising_house_group_pk')
            ->get(['pk', 'course_master_pk', 'created_by_student_pk']);
        foreach ($rows as $a) {
            $house = DB::table('student_course_group_map as m')
                ->join('group_type_master_course_master_map as g', 'g.pk', '=', 'm.group_type_master_course_master_map_pk')
                ->join('course_group_type_master as t', 't.pk', '=', 'g.type_name')
                ->where('g.course_name', $a->course_master_pk)
                ->where('m.student_master_pk', $a->created_by_student_pk)
                ->where('m.active_inactive', 1)
                ->whereRaw('LOWER(t.type_name) LIKE ?', ['%house%'])
                ->value('g.pk');
            if ($house) {
                DB::table('society_activity')->where('pk', $a->pk)->update(['organising_house_group_pk' => $house]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('society_activity') && Schema::hasColumn('society_activity', 'organising_house_group_pk')) {
            Schema::table('society_activity', function (Blueprint $table) {
                $table->dropColumn('organising_house_group_pk');
            });
        }
    }
};
