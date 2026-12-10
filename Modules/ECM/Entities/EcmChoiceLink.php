<?php

namespace Modules\ECM\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Modules\ECM\Entities\Concerns\HasStatus;

/**
 * A configurable entry link for the student ECM page.
 * Maps a URL slug (/group-selection/{slug}) to a course_group_type_master.pk
 * (and optionally one course_master.pk), holds what the OT dashboard's ECM slide
 * shows for it (alert title, title, subtitle, icon) and the choice rules:
 *  - can_update      whether a student may change their choice while the link is active
 *  - selection_mode  single (one ECM per course) or multiple (several ECMs per course)
 *  - allow_repeat    Enable: activities chosen through an earlier link of the same group type
 *                    and course may be chosen again; Disable: those are blocked on this link
 */
class EcmChoiceLink extends Model
{
    use HasStatus;

    public const MODE_SINGLE = 'single';

    public const MODE_MULTIPLE = 'multiple';

    public const MODES = [
        self::MODE_SINGLE => 'Single',
        self::MODE_MULTIPLE => 'Multiple',
    ];

    public const CAN_UPDATE_OPTIONS = [
        1 => 'Yes',
        0 => 'No',
    ];

    /** allow_repeat: may activities chosen through an earlier link (same group type + course) be chosen again? */
    public const ALLOW_REPEAT_OPTIONS = [
        1 => 'Enable',
        0 => 'Disable',
    ];

    public const DEFAULT_ALERT_TITLE = 'Activity Drive · Choices Open';

    public const DEFAULT_TITLE = 'Choose Your Activities';

    public const DEFAULT_SUBTITLE = 'Choose your activity from the list released by the Academy. You can choose only once.';

    public const ICON_DIR = 'ecm/icons';

    protected $table = 'ecm_choice_links';

    protected $fillable = [
        'name',
        'slug',
        'group_type_pk',
        'course_pk',
        'alert_title',
        'title',
        'subtitle',
        'icon',
        'can_update',
        'selection_mode',
        'allow_repeat',
        'status',
    ];

    protected $casts = [
        'can_update' => 'boolean',
        'allow_repeat' => 'boolean',
    ];

    /**
     * URL of the uploaded icon (through the ecm.icon route, see EcmIconController),
     * or null when none is set.
     */
    public static function iconUrlFor(?string $path): ?string
    {
        return $path ? route('ecm.icon', ['file' => basename($path)]) : null;
    }

    public function iconUrl(): ?string
    {
        return self::iconUrlFor($this->icon);
    }

    /** The student entry link built from the slug. */
    public function choiceUrl(): string
    {
        return route('ecm.choice.index', ['slug' => $this->slug]);
    }

    /** The admin-facing name; links made before names existed fall back to their slug. */
    public function displayName(): string
    {
        return $this->name ?: $this->slug;
    }

    public function allowsMultiple(): bool
    {
        return $this->selection_mode === self::MODE_MULTIPLE;
    }
}
