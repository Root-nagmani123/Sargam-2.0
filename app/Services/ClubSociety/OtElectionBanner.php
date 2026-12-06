<?php

namespace App\Services\ClubSociety;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * The Club/ Society election card on an OT's dashboard ("OT View – Election and Club
 * and Society", page 1). It follows where the OT's course is in the flow:
 *
 *  UPCOMING   nominations open on a date               -> View posts
 *  OPEN       nominate yourself or another OT           -> Nominate Yourself
 *             (Review requests when other OTs nominated the OT and wait for an
 *             answer; My Nominations once every nomination is used)
 *  CLOSED     the draw selects the members              -> My Nominations
 *  ANNOUNCED  the appointment order is published        -> View Office Bearers
 *
 * A course whose nominations closed more than 30 days ago shows nothing, so a past
 * election does not sit on the dashboard. The course is the one the Nominations
 * screen opens on: one whose window is open now, else the newest.
 */
class OtElectionBanner
{
    public const STATE_ANNOUNCED = 'ANNOUNCED';

    /** How long after nominations close the card stays. */
    private const KEEP_DAYS = 30;

    public static function forStudent(?int $studentPk): ?object
    {
        if (! $studentPk || ! Schema::hasTable('election_rule') || ! Schema::hasTable('election_nomination')) {
            return null;
        }
        if (function_exists('hasMenuPermission') && ! hasMenuPermission('ot_club_society_nominations')) {
            return null;
        }

        try {
            return self::build($studentPk);
        } catch (\Throwable $e) {
            // The dashboard must open even if this card cannot be worked out.
            Log::warning('club_society.dashboard_banner_failed', ['student_pk' => $studentPk, 'error' => $e->getMessage()]);

            return null;
        }
    }

    private static function build(int $studentPk): ?object
    {
        $courses = NominationService::coursesFor($studentPk);
        if ($courses->isEmpty()) {
            return null;
        }

        $membership = $courses->first(function ($c) {
            $rule = DB::table('election_rule')->where('course_master_pk', $c->course_master_pk)->first();

            return NominationService::windowState($rule) === NominationService::STATE_OPEN;
        }) ?? $courses->first();

        $board = NominationBoard::forOt($studentPk, $membership);
        $state = $board->state;
        $now   = NominationService::now();

        if ($state === NominationService::STATE_NOT_SCHEDULED) {
            return null;
        }
        if ($state === NominationService::STATE_CLOSED && $board->closeAt && $board->closeAt->copy()->addDays(self::KEEP_DAYS)->lt($now)) {
            return null;
        }

        $published = $state === NominationService::STATE_CLOSED && Schema::hasTable('appointment_order')
            && DB::table('appointment_order')->where('course_master_pk', $board->coursePk)->where('status', 'PUBLISHED')->exists();
        if ($published) {
            $state = self::STATE_ANNOUNCED;
        }

        $nominations = route('club.society.nominations.index', ['course' => $board->coursePk]);
        $card = (object) [
            'state'       => $state,
            'courseName'  => self::courseName($board->coursePk),
            'houseName'   => $board->house->house_name ?? '',
            'openAt'      => $board->openAt,
            'closeAt'     => $board->closeAt,
            'used'        => (int) $board->used,
            'limit'       => (int) $board->limit,
            'pending'     => (int) $board->pendingForMe,
            'badge'       => '',
            'text'        => '',
            'action'      => '',
            'url'         => $nominations,
            'note'        => null,
        ];

        $whom = NominationService::peerNominationsOn() ? 'yourself or another OT of your house' : 'yourself';

        switch ($state) {
            case NominationService::STATE_UPCOMING:
                $card->badge  = 'Election Drive · Upcoming';
                $card->text   = "Nominations open soon. You can then nominate {$whom}.";
                $card->action = 'View Posts';
                $card->note   = 'Opens in ' . self::span($now, $board->openAt);
                break;

            case NominationService::STATE_OPEN:
                $card->badge = 'Election Drive · Open';
                if ($card->pending > 0) {
                    $card->text   = $card->pending === 1
                        ? 'An OT of your house has nominated you. Accept or decline before the drive closes.'
                        : "{$card->pending} OTs of your house have nominated you. Accept or decline before the drive closes.";
                    $card->action = 'Review Requests';
                    $card->url    = route('club.society.nominations.index', ['course' => $board->coursePk, 'tab' => 'for-me']);
                } elseif ($card->limit > 0 && $card->used >= $card->limit) {
                    $card->text   = "You have used all {$card->limit} of your nominations. To nominate yourself for another post, withdraw one first.";
                    $card->action = 'My Nominations';
                    $card->url    = route('club.society.nominations.index', ['course' => $board->coursePk, 'tab' => 'mine']);
                } else {
                    $card->text   = 'Nominations are open. Nominate ' . $whom . ' before the drive closes.';
                    $card->action = 'Nominate Yourself';
                }
                $card->note = $board->closesIn ? "Closes in {$board->closesIn}" : null;
                break;

            case NominationService::STATE_CLOSED:
                $card->badge  = 'Election Drive · Closed';
                $card->text   = 'Nominations have closed. Members are now selected by a draw in each house; you will be notified of the result.';
                $card->action = 'My Nominations';
                $card->url    = route('club.society.nominations.index', ['course' => $board->coursePk, 'tab' => 'mine']);
                break;

            case self::STATE_ANNOUNCED:
                $card->badge  = 'Office Bearers · Announced';
                $card->text   = 'The appointment order for Houses, Clubs & Societies is published. See who holds each post.';
                $card->action = 'View Office Bearers';
                $card->url    = (function_exists('hasMenuPermission') && hasMenuPermission('ot_club_society_office_bearers'))
                    ? route('club.society.office.bearers.index')
                    : route('club.society.nominations.index', ['course' => $board->coursePk, 'tab' => 'mine']);
                break;
        }

        return $card;
    }

    private static function courseName(int $coursePk): string
    {
        $c = DB::table('course_master')->where('pk', $coursePk)->first(['course_name', 'couse_short_name']);

        return $c ? (string) ($c->course_name ?: $c->couse_short_name) : '';
    }

    private static function span($from, $to): string
    {
        $minutes = max(0, $from->diffInMinutes($to, false));
        $days    = intdiv($minutes, 1440);
        $hours   = intdiv($minutes % 1440, 60);

        if ($days > 0) {
            return "{$days} day" . ($days > 1 ? 's' : '');
        }

        return $hours > 0 ? "{$hours} hr" . ($hours > 1 ? 's' : '') : ($minutes % 60) . ' min';
    }
}
