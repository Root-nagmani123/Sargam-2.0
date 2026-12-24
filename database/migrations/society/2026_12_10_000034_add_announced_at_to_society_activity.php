<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * BRD v1.2 §15 "Activity published -> all OTs of the course (optional digest)": when the
 * OTs of the course were told of a published activity, so each is announced once.
 *
 * Activities already published count as announced: the OTs are not told of old ones.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('society_activity')) {
            return;
        }
        if (! Schema::hasColumn('society_activity', 'announced_at')) {
            Schema::table('society_activity', function (Blueprint $table) {
                $table->timestamp('announced_at')->nullable()->after('published_at');
            });
        }

        DB::table('society_activity')->where('status', 'PUBLISHED')->whereNull('announced_at')
            ->update(['announced_at' => DB::raw('COALESCE(published_at, CURRENT_TIMESTAMP)')]);
    }

    public function down(): void
    {
        if (Schema::hasTable('society_activity') && Schema::hasColumn('society_activity', 'announced_at')) {
            Schema::table('society_activity', function (Blueprint $table) {
                $table->dropColumn('announced_at');
            });
        }
    }
};
