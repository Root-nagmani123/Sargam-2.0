<?php

namespace App\Services\ClubSociety;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\ECM\Services\EcmSelectionService;

/**
 * The ECM slide on an OT's dashboard drive banner (Figma "Drive Banner Slider", Slide/ECM).
 * It reads the ECM module's own data and follows its flow:
 *
 *  - The drive is open while an entry link (ecm_choice_links) is active. The link's
 *    group type (e.g. Tutor Group) decides which of the OT's groups the choice is for;
 *    the Super Admin closes the drive by deactivating the link.
 *  - OPEN     the OT has a group of that type in an active course and has not chosen yet
 *             -> Choose Activities
 *  - CHOSEN   the OT has chosen for that course; only the administrator can change it
 *             -> View My ECM
 *
 * An OT with no group of the link's type sees nothing. The ECM module keeps no drive
 * dates and no per-house maximum, so the slide shows neither.
 */
class OtEcmBanner
{
    public const STATE_OPEN = 'OPEN';

    public const STATE_CHOSEN = 'CHOSEN';

    public static function forStudent(?int $studentPk): ?object
    {
        if (! $studentPk || ! class_exists(EcmSelectionService::class)
            || ! Schema::hasTable('ecm_choice_links') || ! Schema::hasTable('ecm_student_selections')) {
            return null;
        }

        try {
            return self::build($studentPk);
        } catch (\Throwable $e) {
            // The dashboard must open even if this card cannot be worked out.
            Log::warning('ecm.dashboard_banner_failed', ['student_pk' => $studentPk, 'error' => $e->getMessage()]);

            return null;
        }
    }

    private static function build(int $studentPk): ?object
    {
        $links = DB::table('ecm_choice_links as link')
            ->join('course_group_type_master as t', 't.pk', '=', 'link.group_type_pk')
            ->where('link.status', 1)
            ->where('t.active_inactive', 1)
            ->orderBy('link.id')
            ->get(['link.slug', 't.pk as group_type_pk', 't.type_name']);

        $service = app(EcmSelectionService::class);

        foreach ($links as $link) {
            $courses = $service->coursesFor($studentPk, (int) $link->group_type_pk);
            if ($courses->isEmpty()) {
                continue;
            }

            // A course still to choose for comes first; else the one already chosen.
            $course = $courses->first(fn ($c) => $c['selection'] === null) ?? $courses->first();

            return self::card($link, $course);
        }

        return null;
    }

    private static function card(object $link, array $course): object
    {
        $chosen = $course['selection'];
        $url    = Route::has('ecm.choice.index') ? route('ecm.choice.index', ['slug' => $link->slug]) : null;

        $card = (object) [
            'state'      => $chosen ? self::STATE_CHOSEN : self::STATE_OPEN,
            'badge'      => $chosen ? 'ECM Drive · Chosen' : 'ECM Drive · Choices Open',
            'courseName' => (string) $course['course_name'],
            'groupName'  => $course['group_name'] ? $link->type_name . ': ' . $course['group_name'] : '',
            'text'       => '',
            'limit'      => 0,
            'chosen'     => null,
            'openAt'     => null,
            'closeAt'    => null,
            'action'     => $chosen ? 'View My ECM' : 'Choose Activities',
            'url'        => $url,
            'note'       => null,
        ];

        if ($chosen) {
            $name       = $chosen->ecmMaster?->ecm_name ?? 'your ECM';
            $card->text = "You have chosen {$name}. Only the administrator can change it.";
        } elseif ($course['error']) {
            $card->text = $course['error'];
        } elseif (! collect($course['options'])->contains('available', true)) {
            $card->text = 'No ECM has a seat left right now. Please contact the administrator.';
        } else {
            $card->text = 'Choose your ECM from the list released by the Academy. You can choose only once.';
        }

        return $card;
    }
}
