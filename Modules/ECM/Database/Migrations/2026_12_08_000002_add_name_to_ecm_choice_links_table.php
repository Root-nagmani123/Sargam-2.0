<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A name for each choice link, for administrators only (lists, filters, exports);
 * students never see it. Nullable so links made before this column still load:
 * they show their slug until someone names them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecm_choice_links', function (Blueprint $table) {
            $table->string('name', 150)->nullable()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('ecm_choice_links', function (Blueprint $table) {
            $table->dropColumn('name');
        });
    }
};
