<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecm_masters', function (Blueprint $table) {
            // course_group_type_master.pk this ECM belongs to (legacy table, no FK).
            // Nullable only for ECMs saved before this column; the form requires it.
            $table->unsignedBigInteger('group_type_pk')->nullable()->index()->after('ecm_name');

            // The same ECM name may now exist once per group type.
            $table->dropUnique(['ecm_name']);
            $table->unique(['group_type_pk', 'ecm_name']);
        });
    }

    public function down(): void
    {
        Schema::table('ecm_masters', function (Blueprint $table) {
            $table->dropUnique(['group_type_pk', 'ecm_name']);
            $table->unique('ecm_name');
            $table->dropIndex(['group_type_pk']);
            $table->dropColumn('group_type_pk');
        });
    }
};
