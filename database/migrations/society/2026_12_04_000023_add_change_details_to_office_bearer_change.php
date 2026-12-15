<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Club/ Society Election, Phase 4: changes after publishing (BRD Feature B).
 *
 * office_bearer_change gains:
 *  in_revised_order  B-16 "Prepare a revised appointment order"; a change with 0 is
 *                    recorded but never goes into a corrigendum
 *  change_group      the first change pk of a swap (ROLE_CHANGE writes one row per seat)
 *  draw_run_pk,      B-13: the Stage 1 run and rank the replacement was taken from
 *  draw_rank
 *  rule_check        the gender rule result shown when the change was saved
 */
return new class extends Migration
{
    private const COLUMNS = ['in_revised_order', 'change_group', 'draw_run_pk', 'draw_rank', 'rule_check'];

    public function up(): void
    {
        if (! Schema::hasTable('office_bearer_change')) {
            return;
        }

        Schema::table('office_bearer_change', function (Blueprint $table) {
            if (! Schema::hasColumn('office_bearer_change', 'in_revised_order')) {
                $table->boolean('in_revised_order')->default(1);
            }
            if (! Schema::hasColumn('office_bearer_change', 'change_group')) {
                $table->unsignedBigInteger('change_group')->nullable();
            }
            if (! Schema::hasColumn('office_bearer_change', 'draw_run_pk')) {
                $table->unsignedBigInteger('draw_run_pk')->nullable();
            }
            if (! Schema::hasColumn('office_bearer_change', 'draw_rank')) {
                $table->unsignedSmallInteger('draw_rank')->nullable();
            }
            if (! Schema::hasColumn('office_bearer_change', 'rule_check')) {
                $table->string('rule_check', 255)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('office_bearer_change')) {
            return;
        }
        if (DB::table('office_bearer_change')->where('change_type', '!=', 'PUBLISH')->exists()) {
            throw new \RuntimeException(
                'Refusing to roll back: office_bearer_change holds Phase 4 changes. Back it up with the DBA first.'
            );
        }

        foreach (self::COLUMNS as $column) {
            if (Schema::hasColumn('office_bearer_change', $column)) {
                Schema::table('office_bearer_change', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
