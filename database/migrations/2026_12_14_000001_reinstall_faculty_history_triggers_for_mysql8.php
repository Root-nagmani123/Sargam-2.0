<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Re-installs the faculty_master_history triggers with the MySQL 8 fix.
 *
 * 2026_12_04_000001 / 000002 declared the trigger variable v_gcl as BIGINT UNSIGNED. On MySQL 8,
 * GREATEST(v_gcl, 16777216) then returns DECIMAL and `SET SESSION group_concat_max_len = ...`
 * fails with error 1232, so every Faculty edit save failed once the triggers were installed.
 * Both files now raise the limit without GREATEST() (an integer literal, only when the session
 * value is below 16777216) and declare v_gcl as signed BIGINT, which works on MariaDB 10.x and
 * MySQL 8.0 alike. Laravel does not re-run a migration that has already
 * run, so this one re-runs their up() on every database where they ran with the old trigger body.
 *
 * Safe to run on any environment:
 *   - not MySQL/MariaDB, or faculty_master_history missing: does nothing;
 *   - the history table and its field_changes column already exist, so neither up() alters data;
 *     they only DROP TRIGGER IF EXISTS and CREATE TRIGGER again (and 000002 re-applies
 *     `MODIFY changed_fields TEXT NULL`, which the column already is);
 *   - 000001 installs the narrow trg_faculty_master_history and 000002 immediately replaces it
 *     with the all-fields version, which is exactly the state after both originally ran.
 *
 * down() is deliberately a no-op: putting the BIGINT UNSIGNED triggers back would break Faculty
 * saves on MySQL 8 again, and the fixed triggers behave identically on MariaDB.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql' || ! Schema::hasTable('faculty_master_history')) {
            return;
        }

        (require __DIR__.'/2026_12_04_000001_create_faculty_master_history_table.php')->up();
        (require __DIR__.'/2026_12_04_000002_track_all_faculty_form_fields_in_history.php')->up();
    }

    public function down(): void
    {
        // Intentionally empty — see the class comment.
    }
};
