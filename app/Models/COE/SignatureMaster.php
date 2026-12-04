<?php

namespace App\Models\COE;

use Illuminate\Database\Eloquent\Model;

/**
 * One signature on COE → Document Management → Signature Master.
 *
 * signature_path is relative to the private `local` disk (DISK); the image is
 * only ever served through SignatureMasterController::file().
 *
 * employee_master_pk is the person the row belongs to: only the login with
 * user_credentials.user_id = it signs marksheets with this signature (2026-12-04).
 * NULL (an older row whose name did not match one employee) signs for nobody.
 */
class SignatureMaster extends Model
{
    public const DISK = 'local';

    public const DIR = 'coe/signatures';

    protected $table = 'coe_signature_master';

    protected $primaryKey = 'pk';

    public $timestamps = false;

    protected $fillable = [
        'designation_name',
        'person_name',
        'employee_master_pk',
        'signature_path',
        'active_inactive',
    ];

    /** Whether the employee_master_pk migration has run (signing by person needs it). */
    public static function hasPersonColumn(): bool
    {
        static $has = null;

        return $has ??= \Illuminate\Support\Facades\Schema::hasColumn('coe_signature_master', 'employee_master_pk');
    }

    protected $casts = [
        'active_inactive' => 'boolean',
        'created_date' => 'datetime',
        'modified_date' => 'datetime',
    ];
}
