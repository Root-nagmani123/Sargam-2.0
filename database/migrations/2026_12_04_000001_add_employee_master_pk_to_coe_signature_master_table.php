<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ties each Signature Master row to its person (employee_master.pk), so only that
 * person signs marksheets with it (tester 2026-12-04: a UDC could verify with another
 * UDC's signature). A login is that person when user_credentials.user_id = this pk.
 *
 * Existing rows are filled from person_name + designation_name, only where exactly one
 * employee of that designation has that full name (first middle last). Others stay NULL
 * and sign for nobody until edited and saved again. Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('coe_signature_master')) {
            return;
        }
        if (! Schema::hasColumn('coe_signature_master', 'employee_master_pk')) {
            Schema::table('coe_signature_master', function (Blueprint $table) {
                $table->unsignedBigInteger('employee_master_pk')->nullable()->after('person_name');
                $table->index('employee_master_pk', 'coe_signature_master_employee_idx');
            });
        }

        $fullName = "TRIM(CONCAT_WS(' ', NULLIF(TRIM(e.first_name), ''), NULLIF(TRIM(e.middle_name), ''), NULLIF(TRIM(e.last_name), '')))";
        foreach (DB::table('coe_signature_master')->whereNull('employee_master_pk')->get(['pk', 'designation_name', 'person_name']) as $row) {
            $pks = DB::table('employee_master as e')
                ->join('designation_master as d', 'd.pk', '=', 'e.designation_master_pk')
                ->whereRaw('TRIM(d.designation_name) = ?', [trim((string) $row->designation_name)])
                ->whereRaw("{$fullName} = ?", [trim((string) $row->person_name)])
                ->distinct()->pluck('e.pk');
            if ($pks->count() === 1) {
                DB::table('coe_signature_master')->where('pk', $row->pk)->update(['employee_master_pk' => (int) $pks->first()]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('coe_signature_master', 'employee_master_pk')) {
            Schema::table('coe_signature_master', function (Blueprint $table) {
                $table->dropIndex('coe_signature_master_employee_idx');
                $table->dropColumn('employee_master_pk');
            });
        }
    }
};
