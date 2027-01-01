<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gtc_claims', function (Blueprint $table) {
            $table->string('faculty_category_other', 64)->nullable();
        });

        Schema::table('gtc_claim_travelling_allowances', function (Blueprint $table) {
            $table->decimal('price_per_km', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('gtc_claim_travelling_allowances', function (Blueprint $table) {
            $table->dropColumn('price_per_km');
        });

        Schema::table('gtc_claims', function (Blueprint $table) {
            $table->dropColumn('faculty_category_other');
        });
    }
};
