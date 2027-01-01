<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gtc_claims', function (Blueprint $table) {
            $table->string('bank_name', 200)->nullable();
            $table->string('account_no', 100)->nullable();
            $table->string('ifsc_code', 20)->nullable();
            $table->string('pan_no', 20)->nullable();
            $table->string('faculty_city', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('gtc_claims', function (Blueprint $table) {
            $table->dropColumn(['bank_name', 'account_no', 'ifsc_code', 'pan_no', 'faculty_city']);
        });
    }
};
