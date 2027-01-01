<?php

namespace App\Services\Peer;

use App\Support\PeerEvaluationForm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The Peer Evaluation slide on an OT's dashboard drive banner.
 *
 * One slide, for one group whose form is open right now: the unsubmitted one that
 * closes first, or else one already submitted. Nothing open, no slide.
 */
class OtPeerBanner
{
    public static function forLogin(int $userPk): ?object
    {
        try {
            $open = PeerEvaluationForm::groupsFor($userPk)
                ->filter(fn ($group) => PeerEvaluationForm::closedReason($group) === null)
                ->each(fn ($group) => $group->submitted = PeerEvaluationForm::hasSubmitted((int) $group->id, $userPk))
                // Unsubmitted first, then the nearest end date; no end date goes last.
                ->sortBy(fn ($group) => ($group->submitted ? '1' : '0') . ($group->end_date ?: '9999-12-31'));

            foreach ($open as $group) {
                $membership = PeerEvaluationForm::membershipOf((int) $group->id, $userPk);
                $peers = PeerEvaluationForm::peersFor($group, $membership?->id)->count();

                // Alone in the group: there is nobody to rate.
                if ($peers > 0) {
                    return self::slide($group, $userPk, $peers);
                }
            }

            return null;
        } catch (\Throwable $e) {
            // The dashboard must open even if this card cannot be worked out.
            Log::warning('peer.dashboard_banner_failed', ['user_pk' => $userPk, 'error' => $e->getMessage()]);

            return null;
        }
    }

    private static function slide(object $group, int $userPk, int $peers): object
    {
        $closeAt = filled($group->end_date) ? Carbon::parse($group->end_date)->setTime(23, 59) : null;
        $until = $closeAt ? ' before the window closes' : '';
        $scope = collect([$group->event_name, $group->group_name])->filter()->implode(' · ');

        if ($group->submitted) {
            $submittedAt = DB::table('peer_scores')
                ->where('group_id', $group->id)->where('evaluator_id', $userPk)->max('updated_at');

            return (object) [
                'tone' => 'is-peer-submitted',
                'badge' => 'Submitted',
                'scope' => $scope . ($submittedAt ? ' · submitted on ' . Carbon::parse($submittedAt)->format('d/m/Y') : ''),
                'text' => 'Your ratings have been submitted. You can view them, or change them' . $until . '. Thank you for taking part.',
                'action' => 'View My Ratings',
                'url' => route('peer.user_report', ['groupId' => $group->id]),
                'closeAt' => $closeAt,
            ];
        }

        $draft = PeerEvaluationForm::draftAnswers((int) $group->id, $userPk);
        $rated = $draft ? PeerEvaluationForm::ratedInDraft($draft['scores']) : 0;
        $closesToday = $closeAt && $closeAt->isToday();

        return (object) [
            'tone' => $closesToday ? 'is-peer-closing' : '',
            'badge' => $closesToday ? 'Closes today' : ($draft ? 'In progress' : 'Window Open'),
            'scope' => "{$scope} · {$rated} of {$peers} peers rated" . ($draft ? ' · draft saved' : ''),
            'text' => 'The peer evaluation window is open. Rate each member of your group and add your reflections' . $until . '.',
            'action' => $closesToday ? 'Complete Now' : ($draft ? 'Continue Rating' : 'Rate Peers'),
            'url' => route('peer.index', ['group_id' => $group->id]),
            'closeAt' => $closeAt,
        ];
    }
}
