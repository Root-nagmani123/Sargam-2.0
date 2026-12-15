<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gtc_claims', function (Blueprint $table) {
            $table->string('faculty_email', 254)->nullable();
            $table->string('faculty_phone', 10)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('gtc_claims', function (Blueprint $table) {
            $table->dropIndex(['faculty_phone']);
            $table->dropColumn(['faculty_email', 'faculty_phone']);
        });
    }
};
