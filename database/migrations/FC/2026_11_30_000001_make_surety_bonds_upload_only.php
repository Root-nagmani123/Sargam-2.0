<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Turns the two Surety Bond joining documents into plain file uploads, the same way
 * 2026_07_26_000001_make_accounts_documents_upload_only did for the Accounts documents:
 *
 *   - Surety Bond for IAS / IPS / IFoS             (doc_surety_bond_ias)
 *   - Surety Bond for other services (if applicable) (doc_surety_bond_others)
 *
 * Clearing `form_template` switches the checklist row from "Fill Form" to the upload
 * control. Both already have active sample PDFs in fc_joining_sample_documents, so the
 * "View Sample" link is unaffected. Already-submitted bonds are untouched: their PDF path
 * stays in the target column and the row still shows as done.
 *
 * The PDF templates in App\Support\FC\DocumentFormTemplates are left in place so this
 * can be rolled back. Idempotent: safe to run more than once.
 */
return new class extends Migration
{
    private const FIELDS = [
        'doc_surety_bond_ias',
        'doc_surety_bond_others',
    ];

    /** Restores the pre-migration state on rollback. */
    private const TEMPLATES = [
        'doc_surety_bond_ias'    => 'surety_bond_ias',
        'doc_surety_bond_others' => 'surety_bond_others',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('fc_form_fields') || ! Schema::hasColumn('fc_form_fields', 'form_template')) {
            return;
        }

        DB::table('fc_form_fields')
            ->whereIn('field_name', self::FIELDS)
            ->where('field_type', 'file')
            ->update(['form_template' => null]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('fc_form_fields') || ! Schema::hasColumn('fc_form_fields', 'form_template')) {
            return;
        }

        // One UPDATE per template key, so wrapped in a transaction: a partial rollback
        // would leave one bond as "Fill Form" and the other as "Upload".
        DB::transaction(function () {
            foreach (self::TEMPLATES as $fieldName => $templateKey) {
                DB::table('fc_form_fields')
                    ->where('field_name', $fieldName)
                    ->where('field_type', 'file')
                    ->update(['form_template' => $templateKey]);
            }
        });
    }
};
