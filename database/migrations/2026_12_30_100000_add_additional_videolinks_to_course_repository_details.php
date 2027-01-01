<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Course Repository: more than one video per session.
 *
 * videolink stays the session's first video, so search and every existing row keep
 * working without a backfill. This column holds the second and later links as a JSON
 * array, and is null when there are none.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('course_repository_details', 'additional_videolinks')) {
            return;
        }

        Schema::table('course_repository_details', function (Blueprint $table) {
            $table->longText('additional_videolinks')->nullable()->after('videolink');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('course_repository_details', 'additional_videolinks')) {
            return;
        }

        Schema::table('course_repository_details', function (Blueprint $table) {
            $table->dropColumn('additional_videolinks');
        });
    }
};
