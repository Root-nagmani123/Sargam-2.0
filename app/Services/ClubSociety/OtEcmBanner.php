<?php

namespace App\Services\ClubSociety;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\ECM\Repositories\EcmSelectionRepository;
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
        // alert_title is read here: linkBySlug() does not select it.
        $alertTitles = DB::table('ecm_choice_links as link')
            ->join('course_group_type_master as t', 't.pk', '=', 'link.group_type_pk')
            ->where('link.status', 1)
            ->where('t.active_inactive', 1)
            ->orderBy('link.id')
            ->pluck('link.alert_title', 'link.slug');

        $service    = app(EcmSelectionService::class);
        $repository = app(EcmSelectionRepository::class);

        foreach ($alertTitles as $slug => $alertTitle) {
            // Read the link the same way the ECM choice page does, so the banner and the
            // page agree on the group type, course, and choice rules of the drive.
            $link = $repository->linkBySlug((string) $slug);
            if (! $link || ! $link->is_open) {
                continue;
            }
            $link->alert_title = $alertTitle;

            $canUpdate = (bool) ($link->can_update ?? false);
            $courses   = $service->coursesFor(
                $studentPk,
                (int) $link->pk,
                (int) $link->id,
                $canUpdate,
                (bool) ($link->allow_repeat ?? true),
            );

            // A link set to one course is for that course only.
            if (! empty($link->course_pk)) {
                $courses = $courses->where('course_pk', (int) $link->course_pk)->values();
            }
            if ($courses->isEmpty()) {
                continue;
            }

            // A course still to choose for comes first; else the one already chosen.
            $course = $courses->first(fn ($c) => collect($c['selections'])->isEmpty()) ?? $courses->first();

            return self::card((string) $slug, $link, $course, $canUpdate);
        }

        return null;
    }

    private static function card(string $slug, object $link, array $course, bool $canUpdate): object
    {
        $selections = collect($course['selections']);
        $chosen     = $selections->isNotEmpty();
        $url        = Route::has('ecm.choice.index') ? route('ecm.choice.index', ['slug' => $slug]) : null;

        // Display-only drive details from config/.env (ECM_DRIVE_ENDS_AT, ECM_MAX_PER_HOUSE).
        $limit   = max(0, (int) config('ecm.max_per_house'));
        $closeAt = self::configDate(config('ecm.drive_ends_at'));

        $card = (object) [
            'state'      => $chosen ? self::STATE_CHOSEN : self::STATE_OPEN,
            // Fixed wording from the design; the link's alert title / title / subtitle are not used.
            'badge'      => $chosen ? 'ECM Drive · Chosen' : 'ECM Drive · Choices Open',
            'title'      => 'ECM – Choose Your Activities',
            'iconUrl'    => ! empty($link->icon) && Route::has('ecm.icon') ? route('ecm.icon', ['file' => basename($link->icon)]) : null,
            // Course / group line beside the badge: left out, as in the design.
            'courseName' => '',
            'groupName'  => '',
            'text'       => '',
            'limit'      => $limit,
            'chosen'     => null,
            'openAt'     => null,
            'closeAt'    => $closeAt,
            'action'     => $chosen ? ($canUpdate ? 'Change My ECM' : 'View My ECM') : 'Choose Activities',
            'url'        => $url,
            'note'       => null,
        ];

        // e.g. "Each Tutor group can pick up to 5 in this drive." (group type name in sentence case)
        $groupLabel  = ucfirst(mb_strtolower(trim((string) ($link->type_name ?? '')))) ?: 'Group';
        $defaultText = 'Choose your ECM list released by the Academy.'
            . ($limit > 0 ? " Each {$groupLabel} can pick up to {$limit} in this drive." : '');

        if ($chosen) {
            $names = $selections->map(fn ($s) => $s->ecmMaster?->ecm_name)->filter()->unique()->implode(', ');
            $name  = $names !== '' ? $names : 'your ECM';
            $card->text = $canUpdate
                ? "You have chosen {$name}. You can change it while the drive is open."
                : "You have chosen {$name}. Only the administrator can change it.";
        } elseif ($course['error']) {
            $card->text = $course['error'];
        } elseif (! collect($course['options'])->contains('available', true)) {
            $card->text = 'No ECM has a seat left right now. Please contact the administrator.';
        } else {
            $card->text = $defaultText;
        }

        return $card;
    }

    /** A configured date and time ("2026-12-09 23:59"), or null when empty or unreadable. */
    private static function configDate($value): ?Carbon
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::parse((string) $value);
        } catch (\Throwable) {
            return null;
        }
    }
}
