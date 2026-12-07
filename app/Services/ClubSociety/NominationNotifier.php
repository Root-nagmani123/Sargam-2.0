<?php

namespace App\Services\ClubSociety;

use App\Services\Messaging\EmailService;
use App\Services\NotificationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * BRD section 11 notifications for OT nominations: a bell for the other party on
 * every status change, and an email where the BRD asks for one (sent, accepted,
 * declined, reminder).
 *
 * Called after the transaction that made the change has committed, so a bell is
 * never sent for a change that rolled back. A notification failure is logged and
 * never undoes the change. Email is sent after the response, so a slow mail server
 * cannot hold up the OT's screen.
 *
 * A student's bell receiver is their student pk (user_credentials.user_id for
 * user_category 'S'), as elsewhere in Sargam.
 */
class NominationNotifier
{
    public const TYPE   = 'club_society';
    public const MODULE = 'ElectionNomination';

    /** Peer nomination sent: nominee, bell + email. */
    public static function requestSent(int $requestPk): void
    {
        self::forRequest($requestPk, function (object $r, object $names) {
            $message = "{$names->nominator} nominated you for {$r->post_title}. Respond by {$names->closes}.";
            self::send($r->nominee_student_pk, 'You have been nominated', $message, $r->pk, true);
        });
    }

    public static function requestAccepted(int $requestPk): void
    {
        self::forRequest($requestPk, function (object $r, object $names) {
            self::send($r->nominator_student_pk, 'Nomination accepted', "{$names->nominee} accepted your nomination for {$r->post_title}.", $r->pk, true);
        });
    }

    /** No reason is sent to the nominator (BR-D9). */
    public static function requestDeclined(int $requestPk): void
    {
        self::forRequest($requestPk, function (object $r, object $names) {
            self::send($r->nominator_student_pk, 'Nomination declined', "{$names->nominee} declined your nomination for {$r->post_title}.", $r->pk, true);
        });
    }

    public static function requestWithdrawn(int $requestPk): void
    {
        self::forRequest($requestPk, function (object $r, object $names) {
            self::send($r->nominee_student_pk, 'Nomination withdrawn', "{$names->nominator} withdrew their nomination of you for {$r->post_title}.", $r->pk, false);
        });
    }

    /** Request expired: both sides, bell only. */
    public static function requestsExpired(Collection $requests): void
    {
        foreach ($requests as $request) {
            self::forRequest((int) $request->pk, function (object $r, object $names) {
                self::send($r->nominee_student_pk, 'Nomination expired', "The nomination by {$names->nominator} for {$r->post_title} expired when nominations closed.", $r->pk, false);
                self::send($r->nominator_student_pk, 'Nomination expired', "{$names->nominee} did not respond to your nomination for {$r->post_title} before nominations closed.", $r->pk, false);
            });
        }
    }

    /** Reminder before the close: nominee, bell + email. */
    public static function requestsReminded(Collection $requests): void
    {
        foreach ($requests as $request) {
            self::forRequest((int) $request->pk, function (object $r, object $names) {
                self::send($r->nominee_student_pk, 'Respond to your nomination', "Reminder: {$names->nominator} nominated you for {$r->post_title}. Accept or decline before {$names->closes}.", $r->pk, true);
            });
        }
    }

    /** An accepted nominee withdrew: tell the nominator (bell only). */
    public static function nominationWithdrawn(object $nomination): void
    {
        if ($nomination->source !== 'PEER' || ! $nomination->election_nomination_request_pk) {
            return;
        }

        self::forRequest((int) $nomination->election_nomination_request_pk, function (object $r, object $names) {
            self::send($r->nominator_student_pk, 'Nomination withdrawn', "{$names->nominee} withdrew the nomination for {$r->post_title} that you made.", $r->pk, false);
        });
    }

    // ------------------------------------------------------------------ helpers

    private static function forRequest(int $requestPk, callable $build): void
    {
        try {
            $r = DB::table('election_nomination_request as q')
                ->join('election_post as p', 'p.pk', '=', 'q.election_post_pk')
                ->join('election_rule as r', 'r.course_master_pk', '=', 'q.course_master_pk')
                ->where('q.pk', $requestPk)
                ->first(['q.*', 'p.title as post_title', 'r.nomination_close_at']);

            if (! $r) {
                return;
            }

            $people = NominationService::students([(int) $r->nominator_student_pk, (int) $r->nominee_student_pk]);
            $names  = (object) [
                'nominator' => optional($people->get((int) $r->nominator_student_pk))->name ?: 'An OT',
                'nominee'   => optional($people->get((int) $r->nominee_student_pk))->name ?: 'The OT',
                'closes'    => $r->nomination_close_at
                    ? NominationService::at($r->nomination_close_at)->format('d/m/Y, h:i A')
                    : 'the close of nominations',
            ];

            $build($r, $names);
        } catch (\Throwable $e) {
            Log::warning('club_society.nomination_notify_failed', ['request' => $requestPk, 'error' => class_basename($e)]);
        }
    }

    private static function send($studentPk, string $title, string $message, $referencePk, bool $email): void
    {
        $studentPk = (int) $studentPk;

        try {
            app(NotificationService::class)->create($studentPk, self::TYPE, self::MODULE, (int) $referencePk, $title, $message);
        } catch (\Throwable $e) {
            Log::warning('club_society.nomination_bell_failed', ['student' => $studentPk, 'error' => class_basename($e)]);
        }

        if (! $email) {
            return;
        }

        $address = DB::table('student_master')->where('pk', $studentPk)->value('email');
        if (! $address) {
            return;
        }

        dispatch(function () use ($address, $title, $message) {
            (new EmailService("Sargam: {$title}"))->sendBulk(collect([$address]), $message . "\n\nOpen Sargam > Club/ Society > Nominations to respond.");
        })->afterResponse();
    }
}
