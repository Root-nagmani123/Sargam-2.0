<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecm_choice_links', function (Blueprint $table) {
            // course_master.pk this link is for (legacy table, no FK). Null = every active course.
            $table->unsignedBigInteger('course_pk')->nullable()->index()->after('group_type_pk');
            // What the OT dashboard's ECM slide shows for this link.
            $table->string('alert_title', 100)->nullable()->after('course_pk');
            $table->string('title', 150)->nullable()->after('alert_title');
            $table->string('subtitle', 255)->nullable()->after('title');
            // Path on the public disk (ecm/icons/...). Null = the default trophy icon.
            $table->string('icon', 255)->nullable()->after('subtitle');
        });
    }

    public function down(): void
    {
        Schema::table('ecm_choice_links', function (Blueprint $table) {
            $table->dropIndex(['course_pk']);
            $table->dropColumn(['course_pk', 'alert_title', 'title', 'subtitle', 'icon']);
        });
    }
};
