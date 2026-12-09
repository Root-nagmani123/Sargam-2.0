<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per ERP user (user_credentials) that has tried to activate their
 * Gyan (Active Directory) account: outcome, the AD object created, and the
 * activation password ENCRYPTED with GYAN_PASSWORD_KEY (never plain text).
 *
 * A separate table so the legacy user_credentials table is not altered.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ldap_user_sync')) {
            return;
        }

        Schema::create('ldap_user_sync', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_credentials_pk')->unique();
            $table->string('user_name', 64)->unique();
            // pending | activated | exists | failed
            $table->string('status', 20)->default('pending')->index();
            $table->string('ldap_dn', 255)->nullable();
            $table->string('object_guid', 36)->nullable();
            $table->integer('error_code')->nullable();
            $table->string('error_category', 120)->nullable();
            $table->text('error_message')->nullable();
            $table->text('password_enc')->nullable();
            $table->timestamp('password_stored_at')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->string('last_attempt_ip', 45)->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ldap_user_sync');
    }
};
