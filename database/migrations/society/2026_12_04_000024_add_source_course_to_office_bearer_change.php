<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Club/ Society Election, Phase 5: carry forward to Phase I / Phase II (BRD Feature C).
 *
 * office_bearer_change gains source_course_pk: on a COPY entry, the course the office
 * bearers were copied from ("Copied from <course> on <date> by <user>", C-08, C-11).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('office_bearer_change') && ! Schema::hasColumn('office_bearer_change', 'source_course_pk')) {
            Schema::table('office_bearer_change', function (Blueprint $table) {
                $table->unsignedBigInteger('source_course_pk')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('office_bearer_change') || ! Schema::hasColumn('office_bearer_change', 'source_course_pk')) {
            return;
        }
        if (DB::table('office_bearer_change')->where('change_type', 'COPY')->exists()) {
            throw new \RuntimeException(
                'Refusing to roll back: office_bearer_change holds COPY entries. Back it up with the DBA first.'
            );
        }

        Schema::table('office_bearer_change', fn (Blueprint $table) => $table->dropColumn('source_course_pk'));
    }
};
