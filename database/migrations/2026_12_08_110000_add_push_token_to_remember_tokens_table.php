<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Android app's push token (Firebase Cloud Messaging) on the phone's remembered
 * sign-in (App\Services\PushService): signing out or a password change deletes the
 * row, and with it the phone's pushes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('remember_tokens', function (Blueprint $table) {
            $table->string('push_token', 255)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('remember_tokens', function (Blueprint $table) {
            $table->dropIndex(['push_token']);
            $table->dropColumn('push_token');
        });
    }
};
