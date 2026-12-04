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
    ];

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
