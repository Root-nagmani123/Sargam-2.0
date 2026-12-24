<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only view of faculty_master_history. Rows are written by the MariaDB triggers in
 * 2026_12_04_000001_create_faculty_master_history_table — never insert from PHP.
 */
class FacultyMasterHistory extends Model
{
    protected $table = 'faculty_master_history';

    protected $primaryKey = 'pk';

    public $timestamps = false;

    protected $guarded = ['*'];

    protected $casts = [
        'changed_at' => 'datetime',
        'experience' => 'array',
        'field_changes' => 'array',
    ];

    /**
     * Fields recorded in `field_changes` (old => new) by migration 2026_12_04_000002, in display
     * order. Keys match that migration's EXTRA_FIELDS.
     */
    public const EXTRA_FIELD_LABELS = [
        'faculty_type' => 'Faculty Type',
        'salutation' => 'Salutation',
        'first_name' => 'First Name',
        'middle_name' => 'Middle Name',
        'last_name' => 'Last Name',
        'abbreviation' => 'Abbreviation',
        'gender' => 'Gender',
        'landline' => 'Landline Number',
        'mobile' => 'Mobile Number',
        'email' => 'Email',
        'alternate_email' => 'Alternate Email',
        'residence_address' => 'Residence Address',
        'faculty_pa' => 'Faculty (PA)',
        'service' => 'Service',
        'joining_date' => 'Joining Date',
        'bank_name' => 'Bank Name',
        'account_number' => 'Account Number',
        'ifsc_code' => 'IFSC Code',
        'pan_number' => 'PAN Number',
        'photo' => 'Photo',
        'document' => 'Document',
        'research_publications' => 'Research Publications',
        'professional_memberships' => 'Professional Memberships',
        'reference_recommendation' => 'Reference / Recommendation',
        'status' => 'Status',
    ];

    /** Uploaded-file fields: the stored path means nothing to a reader, so only "updated" is shown. */
    private const FILE_FIELDS = ['photo', 'document', 'research_publications', 'professional_memberships', 'reference_recommendation'];

    /** changed_fields value => column heading on the Change History card, in display order. */
    public const FIELD_LABELS = [
        'current_designation' => 'Current Designation',
        'organisation' => 'Organisation',
        'country' => 'Country',
        'state' => 'State',
        'district' => 'District',
        'city' => 'City',
        'permanent_address' => 'Permanent Address',
        'years_of_experience' => 'Years of Experience',
        'specialization' => 'Area of Specialization',
        'position_held' => 'Position Held',
        'duration' => 'Duration',
        'nature_of_work' => 'Nature of Work',
        'current_sector' => 'Current Sector',
    ];

    /** Experience field key => key inside each `experience` JSON row (set by the triggers). */
    public const EXPERIENCE_FIELDS = [
        'years_of_experience' => 'years',
        'specialization' => 'specialization',
        'position_held' => 'position',
        'duration' => 'duration',
        'nature_of_work' => 'nature_of_work',
    ];

    /**
     * The record as it was BEFORE this change, keyed like FIELD_LABELS (experience fields are
     * lists). Filled by FacultyController::facultyHistory(). Not a database column.
     *
     * @var array<string, string|list<string|null>|null>
     */
    public array $beforeValues = [];

    /**
     * Changed fields whose value before the change was never recorded (rows written before
     * 2026-12-16 stored only the value after the change). Not a database column.
     *
     * @var list<string>
     */
    public array $unknownFields = [];

    private static ?bool $tableExists = null;

    public static function tableExists(): bool
    {
        return self::$tableExists ??= Schema::hasTable('faculty_master_history');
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

    /**
     * Display value of one FIELD_LABELS key, null when empty. Experience fields give one value
     * per experience row, in row order, so the cell lines up with the Experience Details table.
     *
     * @return string|list<string|null>|null
     */
    public function displayValue(string $key)
    {
        if (isset(self::EXPERIENCE_FIELDS[$key])) {
            $rowKey = self::EXPERIENCE_FIELDS[$key];

            return array_map(fn ($row) => self::clean($row[$rowKey] ?? null), $this->experience ?? []);
        }

        return self::clean(match ($key) {
            'current_designation' => $this->current_designation,
            'organisation' => $this->organisation,
            'country' => $this->country_name,
            'state' => $this->state_name,
            'district' => $this->district_name,
            'city' => $this->city_name,
            'permanent_address' => $this->permanent_address,
            'current_sector' => $this->current_sector,
            default => null,
        });
    }

    /**
     * Every FIELD_LABELS value of this row as stored, via displayValue().
     *
     * @return array<string, string|list<string|null>|null>
     */
    public function displayValues(): array
    {
        $values = [];
        foreach (array_keys(self::FIELD_LABELS) as $key) {
            $values[$key] = $this->displayValue($key);
        }

        return $values;
    }

    /**
     * The faculty's CURRENT values, keyed and formatted like displayValues(), so the newest
     * history entry can show what its change led to. Expects $faculty with countryMaster,
     * stateMaster, districtMaster, cityMaster and facultyExperienceMap loaded; experience rows are
     * taken in pk order, the order the triggers store them in. $sectorName is
     * faculty_sector_master.name, resolved by the caller. Read only — writes nothing.
     *
     * @return array<string, string|list<string|null>|null>
     */
    public static function currentValuesOf(FacultyMaster $faculty, ?string $sectorName): array
    {
        $experience = $faculty->facultyExperienceMap->sortBy('pk')->values();
        $experienceColumns = [
            'years_of_experience' => 'Years_Of_Experience',
            'specialization' => 'Specialization',
            'position_held' => 'Position_hold',
            'duration' => 'duration',
            'nature_of_work' => 'Nature_of_Work',
        ];

        $values = [];
        foreach (array_keys(self::FIELD_LABELS) as $key) {
            if (isset($experienceColumns[$key])) {
                $column = $experienceColumns[$key];
                $values[$key] = $experience->map(fn ($row) => self::clean($row->{$column}))->all();

                continue;
            }

            $values[$key] = self::clean(match ($key) {
                'current_designation' => $faculty->current_designation,
                'organisation' => $faculty->current_department,
                'country' => $faculty->countryMaster->country_name ?? null,
                'state' => $faculty->stateMaster->state_name ?? null,
                'district' => $faculty->districtMaster->district_name ?? null,
                'city' => $faculty->cityMaster->city_name ?? null,
                'permanent_address' => $faculty->Permanent_Address,
                'current_sector' => $sectorName,
                default => null,
            });
        }

        return $values;
    }

    /**
     * The changes kept in `field_changes`, in EXTRA_FIELD_LABELS order, as
     * [['label' => ..., 'old' => ?string, 'new' => ?string, 'file' => bool], ...].
     *
     * @return list<array{label: string, old: ?string, new: ?string, file: bool}>
     */
    public function extraChanges(): array
    {
        $changes = is_array($this->field_changes) ? $this->field_changes : [];
        $out = [];

        foreach (self::EXTRA_FIELD_LABELS as $key => $label) {
            if (! array_key_exists($key, $changes) || ! is_array($changes[$key])) {
                continue;
            }

            $out[] = [
                'label' => $label,
                'old' => self::formatExtra($key, $changes[$key]['old'] ?? null),
                'new' => self::formatExtra($key, $changes[$key]['new'] ?? null),
                'file' => in_array($key, self::FILE_FIELDS, true),
            ];
        }

        return $out;
    }

    private static function formatExtra(string $key, $value): ?string
    {
        $value = self::clean(is_scalar($value) ? (string) $value : null);
        if ($value === null) {
            return null;
        }

        if ($key === 'status') {
            return $value === '1' ? 'Active' : 'Inactive';
        }

        if ($key === 'joining_date') {
            $time = strtotime($value);

            return $time ? date('d-m-Y', $time) : $value;
        }

        return $value;
    }

    /**
     * Trimmed text, or null for empty and for the JS junk values the faculty form can post for a
     * missing field ("undefined", "null", "NaN") — the same values the View page shows as "-".
     */
    private static function clean($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return in_array(strtolower($value), ['', 'undefined', 'null', 'nan'], true) ? null : $value;
    }
}
