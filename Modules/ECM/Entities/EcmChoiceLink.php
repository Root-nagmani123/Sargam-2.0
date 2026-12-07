<?php

namespace Modules\ECM\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ECM\Entities\Concerns\HasStatus;

/**
 * A configurable entry link for the student ECM page.
 * Maps a URL slug (/ecm/choose-ecm/{slug}) to a course_group_type_master.pk,
 * so the page knows which group type to show for that link.
 */
class EcmChoiceLink extends Model
{
    use HasStatus;

    protected $table = 'ecm_choice_links';

    protected $fillable = [
        'slug',
        'group_type_pk',
        'status',
    ];
}
