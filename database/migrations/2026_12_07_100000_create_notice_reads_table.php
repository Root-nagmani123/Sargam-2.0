<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which login has opened which notice, so the dashboard can grey out read
 * notices on every device. user_id is user_credentials.pk (Auth::id()).
 */
return new class extends Migration
{
    public function up(): void
    {
        // No hasTable() guard: if a foreign key fails after CREATE, the next run must
        // fail on the existing table too, not record a half-built one as migrated.
        Schema::create('notice_reads', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('notice_pk');
            $table->timestamp('read_at')->useCurrent();

            $table->primary(['user_id', 'notice_pk']);
            $table->foreign('notice_pk')->references('pk')->on('notices_notification')->cascadeOnDelete();
            $table->foreign('user_id')->references('pk')->on('user_credentials')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notice_reads');
    }
};
