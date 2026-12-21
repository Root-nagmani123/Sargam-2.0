<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nomination Randomisation: the Chief Steward draw no longer requires a venue or who
 * ran it, so election_draw_run.venue and run_by_employee_pk accept NULL.
 *
 * A re-run keeps the earlier run on record with its stage prefixed "X" (XSTAGE1,
 * XCHIEF, XSTAGE2); `stage` (8 characters) already fits that, so no change is needed.
 *
 * Raw ALTER on MySQL only: the project has no doctrine/dbal for ->change(). Fresh
 * installs get the nullable columns from the create migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('election_draw_run') || DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE election_draw_run MODIFY venue VARCHAR(255) NULL');
        DB::statement('ALTER TABLE election_draw_run MODIFY run_by_employee_pk BIGINT UNSIGNED NULL');
    }

    public function down(): void
    {
        if (! Schema::hasTable('election_draw_run') || DB::getDriverName() !== 'mysql') {
            return;
        }
        if (DB::table('election_draw_run')->whereNull('venue')->orWhereNull('run_by_employee_pk')->exists()) {
            throw new \RuntimeException(
                'Refusing to roll back: election_draw_run has runs without a venue or run by. Back it up with the DBA first.'
            );
        }

        DB::statement('ALTER TABLE election_draw_run MODIFY venue VARCHAR(255) NOT NULL');
        DB::statement('ALTER TABLE election_draw_run MODIFY run_by_employee_pk BIGINT UNSIGNED NOT NULL');
    }
};
