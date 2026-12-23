<?php

namespace App\Models\COE;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * COE → Master Data → Component Exam Type Master (2026-12-23): the Exam Type a component of an
 * examination drive takes on the faculty setup (MCQs, Descriptive, Presentation, …). Not the
 * drive's Examination Type (`examination_type_master`, e.g. Director Assessment).
 *
 * The component row keeps the type's **name** in `examination_drive_component_maps.exam_type`
 * (a rename here is carried to those rows). Exam Mode (Online / Offline / both) is separate and
 * no longer limits the types offered.
 *
 * Rules that read the type (decided 2026-12-23), always through this class:
 *   - Answer key with the question paper: MCQs only (takesAnswerKey()).
 *   - Venue Allocation: Offline + MCQs takes no invigilators, Online + MCQs no Assistant
 *     Invigilator (takesNoInvigilators(), rolesNotTaken()).
 * So the MCQs row cannot be renamed.
 */
class ComponentExamType extends Model
{
    protected $table = 'coe_component_exam_type_master';

    protected $primaryKey = 'pk';

    public $timestamps = false;

    protected $fillable = ['exam_type_name', 'active_inactive', 'created_date', 'modified_date'];

    protected $casts = ['active_inactive' => 'integer'];

    public const MCQS = 'MCQs';

    /** The types the migration creates, in this order. */
    public const DEFAULTS = ['MCQs', 'Descriptive', 'Presentation', 'Group work/exercise', 'MCQs and Descriptive'];

    /** Old fixed types (Exam Type tied to Exam Mode, before 2026-12-23) => the new type. */
    public const OLD_TYPES = [
        'Online Objective'    => 'MCQs',
        'Offline Objective'   => 'MCQs',
        'Online Descriptive'  => 'Descriptive',
        'Offline Descriptive' => 'Descriptive',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active_inactive', 1);
    }

    /**
     * Active type names in master order (the order they were added). Before the migration has
     * run, the default list.
     *
     * @return list<string>
     */
    public static function activeNames(): array
    {
        if (! Schema::hasTable('coe_component_exam_type_master')) {
            return self::DEFAULTS;
        }

        return static::active()->orderBy('pk')->pluck('exam_type_name')
            ->map(fn ($n) => trim((string) $n))->filter()->values()->all();
    }

    /** Whether a component of this type is written with an answer key (A–D per question). */
    public static function takesAnswerKey(?string $type): bool
    {
        return trim((string) $type) === self::MCQS;
    }

    /** An offline MCQs paper (OMR) takes no invigilators. */
    public static function takesNoInvigilators(?string $mode, ?string $type): bool
    {
        return trim((string) $mode) === 'Offline' && trim((string) $type) === self::MCQS;
    }

    /**
     * Invigilator roles a room of this paper does not take: online MCQs, no Assistant Invigilator.
     *
     * @return list<string>
     */
    public static function rolesNotTaken(?string $mode, ?string $type): array
    {
        return trim((string) $mode) === 'Online' && trim((string) $type) === self::MCQS ? ['assistant'] : [];
    }
}
