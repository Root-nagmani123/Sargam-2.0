<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Read-only view of employee_master_history. Rows are written by the MariaDB triggers in
 * 2026_11_27_000001_create_employee_master_history_table — never insert from PHP.
 */
class EmployeeMasterHistory extends Model
{
    protected $table = 'employee_master_history';

    protected $primaryKey = 'pk';

    public $timestamps = false;

    protected $guarded = ['*'];

    protected $casts = [
        'changed_at' => 'datetime',
        'basic_pay' => 'decimal:2',
    ];

    /** changed_fields value => column heading on the Change History card. */
    public const FIELD_LABELS = [
        'emp_id' => 'Employee ID',
        'designation' => 'Designation',
        'department' => 'Department',
        'current_address' => 'Current Address',
        'grade_pay' => 'Grade Pay',
        'employee_category' => 'Employee Category',
        'basic_pay' => 'Basic Pay',
        'status' => 'Status',
    ];

    /**
     * The record as it was BEFORE this change, keyed like FIELD_LABELS. Filled by
     * MemberController::memberHistory(). Not a database column.
     *
     * @var array<string, string|null>
     */
    public array $beforeValues = [];

    /**
     * Changed fields whose value before the change was never recorded (rows written before
     * 2026-12-16 stored only the value after the change). Not a database column.
     *
     * @var list<string>
     */
    public array $unknownFields = [];

    /**
     * The tracked fields as shown on the Change History card, keyed like FIELD_LABELS.
     *
     * @return array<string, string|null>
     */
    public function displayValues(): array
    {
        return [
            'emp_id' => $this->emp_id,
            'designation' => $this->designation_name,
            'department' => $this->department_name,
            'current_address' => $this->current_address,
            'grade_pay' => $this->grade_pay,
            'employee_category' => $this->employee_category,
            'basic_pay' => $this->basic_pay,
            'status' => $this->statusLabel(),
        ];
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by', 'pk');
    }

    /** Name of the user who made the change; login ID when the account has no name; null when unknown. */
    public function changedByName(): ?string
    {
        $user = $this->changedBy;
        if (! $user) {
            return null;
        }

        $name = trim(trim((string) $user->first_name).' '.trim((string) $user->last_name));

        return $name !== '' ? $name : $user->user_name;
    }

    /** @return list<string> */
    public function changedFieldList(): array
    {
        return array_values(array_filter(explode(',', (string) $this->changed_fields)));
    }

    public function statusLabel(): ?string
    {
        if ($this->status === null) {
            return null;
        }

        return (int) $this->status === 1 ? 'Active' : 'Inactive';
    }
}
