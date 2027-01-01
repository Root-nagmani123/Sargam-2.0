<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One remember token per signed-in device (App\Support\DeviceSessionGuard), so a
 * sign-out on one device no longer ends the Android app's sign-in on another.
 * token is a SHA-256 of the cookie's token; user_id is user_credentials.pk.
 */
return new class extends Migration
{
    public function up(): void
    {
        // One statement, not Schema::create(): see create_notice_reads_table (Azure
        // MySQL's sql_generate_invisible_primary_key refuses Laravel 9's later ALTER).
        DB::statement(<<<'SQL'
            CREATE TABLE remember_tokens (
                token CHAR(64) NOT NULL,
                user_id BIGINT UNSIGNED NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                last_used_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (token),
                KEY remember_tokens_user_id_index (user_id),
                CONSTRAINT remember_tokens_user_id_foreign FOREIGN KEY (user_id)
                    REFERENCES user_credentials (pk) ON DELETE CASCADE
            ) DEFAULT CHARACTER SET utf8mb4
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('remember_tokens');
    }
};
