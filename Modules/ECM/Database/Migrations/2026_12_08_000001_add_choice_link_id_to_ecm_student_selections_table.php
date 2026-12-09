<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Records the choice link (ecm_choice_links.id) a selection was made through, so the
 * admin knows that link's rules (single / multiple) when changing a student's activities.
 * Null for rows saved before this column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecm_student_selections', function (Blueprint $table) {
            $table->unsignedBigInteger('choice_link_id')->nullable()->index()->after('group_map_pk');
        });
    }

    public function down(): void
    {
        Schema::table('ecm_student_selections', function (Blueprint $table) {
            $table->dropIndex(['choice_link_id']);
            $table->dropColumn('choice_link_id');
        });
    }
};
