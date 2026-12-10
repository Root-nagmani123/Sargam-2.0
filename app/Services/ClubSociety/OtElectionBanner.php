<?php

namespace App\Services\ClubSociety;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * The Drive Banner Slider on an OT's dashboard (BRD v1.2 Feature J, screen D1).
 *
 * One slide per drive that is open for the OT now (J-03). Today the only drive is the
 * Club/ Society election: one slide for each course whose nomination window is open
 * and in which the OT belongs to a House (J-04: anyone else is not eligible). A drive
 * that has not opened yet, or has closed, has no slide, and with no slide the slider
 * is hidden. Dates and the countdown come from the window the Super Admin set in
 * Create Nomination Drive (J-05).
 *
 * A new kind of drive adds its slides in slides() with the same fields.
 */
class OtElectionBanner
{
    public const TYPE_ELECTION = 'ELECTION';

    /**
     * @return list<object> the slides, in order; empty when no drive is open
     */
    public static function slides(?int $studentPk): array
    {
        if (! $studentPk) {
            return [];
        }

        try {
            return self::electionSlides($studentPk);
        } catch (\Throwable $e) {
            // The dashboard must open even if a slide cannot be worked out.
            Log::warning('club_society.dashboard_banner_failed', ['student_pk' => $studentPk, 'error' => $e->getMessage()]);

            return [];
        }
    }

    /** @return list<object> */
    private static function electionSlides(int $studentPk): array
    {
        if (! Schema::hasTable('election_rule') || ! Schema::hasTable('election_nomination')) {
            return [];
        }
        if (function_exists('hasMenuPermission') && ! hasMenuPermission('ot_club_society_nominations')) {
            return [];
        }

        $open = NominationService::coursesFor($studentPk)->filter(function ($c) {
            $rule = DB::table('election_rule')->where('course_master_pk', $c->course_master_pk)->first();

            return NominationService::windowState($rule) === NominationService::STATE_OPEN;
        })->values();

        $slides = [];
        foreach ($open as $membership) {
            $board = NominationBoard::forOt($studentPk, $membership);
            if (! $board->open) {
                continue; // closed between the two reads
            }
            $slides[] = self::electionSlide($board, $open->count() > 1);
        }

        return $slides;
    }

    private static function electionSlide(object $board, bool $several): object
    {
        $course  = self::course($board->coursePk);
        $whom    = NominationService::peerNominationsOn() ? 'yourself or another OT of your house' : 'yourself';
        $pending = (int) $board->pendingForMe;
        $used    = (int) $board->used;
        $limit   = (int) $board->limit;

        // J-02 text; the two cases where the OT has something else to do first say so.
        if ($pending > 0) {
            $text = $pending === 1
                ? 'An OT of your house has nominated you. Accept or decline before the drive closes.'
                : "{$pending} OTs of your house have nominated you. Accept or decline before the drive closes.";
            $url = route('club.society.nominations.index', ['course' => $board->coursePk, 'tab' => 'for-me']);
        } elseif ($limit > 0 && $used >= $limit) {
            $text = "You have used all {$limit} of your nominations. To nominate yourself for another post, withdraw one first.";
            $url  = route('club.society.nominations.index', ['course' => $board->coursePk, 'tab' => 'mine']);
        } else {
            $text = "Nominations are open. Nominate {$whom} before the drive closes.";
            $url  = route('club.society.nominations.index', ['course' => $board->coursePk]);
        }

        return (object) [
            'key'        => 'election-' . $board->coursePk,
            'type'       => self::TYPE_ELECTION,
            'label'      => 'Election Drive' . ($several && $course['short'] !== '' ? ' · ' . $course['short'] : ''),
            'icon'       => 'bi-person-check',
            'badge'      => 'Election Drive · Open',
            'chip'       => $limit > 0 ? "Your nominations: {$used} of {$limit}" : null,
            'courseName' => $course['name'],
            'houseName'  => $board->house->house_name ?? '',
            'title'      => 'Election for Houses, Clubs & Societies',
            'text'       => $text,
            'openAt'     => $board->openAt,
            'closeAt'    => $board->closeAt,
            'note'       => $board->closesIn ? "Closes in {$board->closesIn}" : null,
            'action'     => 'Go to Nominations',
            'url'        => $url,
            'used'       => $used,
            'limit'      => $limit,
            'pending'    => $pending,
        ];
    }

    /** @return array{name: string, short: string} */
    private static function course(int $coursePk): array
    {
        $c     = DB::table('course_master')->where('pk', $coursePk)->first(['course_name', 'couse_short_name']);
        $name  = $c ? (string) ($c->course_name ?: $c->couse_short_name) : '';
        $short = $c ? (string) ($c->couse_short_name ?: $c->course_name) : '';

        return ['name' => $name, 'short' => $short];
    }
}
