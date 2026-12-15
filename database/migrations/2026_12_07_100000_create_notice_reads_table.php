<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which login has opened which notice, so the dashboard can grey out read
 * notices on every device. user_id is user_credentials.pk (Auth::id()).
 */
return new class extends Migration
{
    public function up(): void
    {
        // One statement, not Schema::create(): Laravel 9 adds the primary key in a
        // later ALTER, which fails with 1068 where sql_generate_invisible_primary_key
        // is on (Azure MySQL default). One statement also means a failing foreign key
        // leaves no half-built table behind.
        DB::statement(<<<'SQL'
            CREATE TABLE notice_reads (
                user_id BIGINT UNSIGNED NOT NULL,
                notice_pk BIGINT UNSIGNED NOT NULL,
                read_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id, notice_pk),
                CONSTRAINT notice_reads_notice_pk_foreign FOREIGN KEY (notice_pk)
                    REFERENCES notices_notification (pk) ON DELETE CASCADE,
                CONSTRAINT notice_reads_user_id_foreign FOREIGN KEY (user_id)
                    REFERENCES user_credentials (pk) ON DELETE CASCADE
            ) DEFAULT CHARACTER SET utf8mb4
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('notice_reads');
    }
};
