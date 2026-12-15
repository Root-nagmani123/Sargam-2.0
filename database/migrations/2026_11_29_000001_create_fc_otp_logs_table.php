<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per FC OTP message per channel (A1 registration, A4 forgot password,
 * A5 password change): the SMS and the email of one trigger share a request_id.
 * Written by FcOtpLogger; a failed write never blocks the OTP itself.
 *
 * `otp` holds the OTP in plain text on purpose (business decision, 2026-11-29):
 * anyone who can read this table can read live OTPs, so keep access to it narrow.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fc_otp_logs')) {
            return;
        }

        Schema::create('fc_otp_logs', function (Blueprint $table) {
            $table->id();
            $table->char('request_id', 36);
            $table->unsignedBigInteger('registration_pk')->nullable()->index();
            $table->string('purpose', 40)->index();
            $table->string('dlt_name', 20)->nullable();
            $table->string('dlt_template_id', 30)->nullable();
            $table->string('channel', 10);
            $table->string('sender', 191)->nullable();
            $table->string('sender_account', 191)->nullable();
            $table->string('recipient', 191)->nullable()->index();
            $table->string('otp', 10)->nullable();
            $table->dateTime('otp_expires_at')->nullable();
            $table->string('subject', 255)->nullable();
            $table->text('message')->nullable();
            $table->string('status', 10);
            $table->smallInteger('http_status')->nullable();
            $table->string('provider_ref', 191)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->nullable()->index();

            $table->index('request_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fc_otp_logs');
    }
};
