<?php

namespace App\Services\ClubSociety;

use App\Services\Messaging\EmailService;
use App\Services\NotificationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Club/ Society Election, BRD Addendum v1.1 Feature F (CR-02): join requests and
 * auto-approval for Society Activities.
 *
 *  BR-F1  only a published, not hidden, upcoming activity with "Let OTs ask to join"
 *         ticked, and only until "Join requests close".
 *  BR-F2  auto-approval: the OT joins at once (AUTO_JOINED); otherwise a PENDING request
 *         the creator approves or declines (E-11: only the creator).
 *  BR-F3  approved and auto-joined OTs count towards Maximum participants; when full,
 *         no new request. Approving beyond the limit is refused (F-05).
 *  BR-F4  requests still pending at the close are AUTO_DECLINED and the OT is told,
 *         with no reason (expireDue, from the screens and the 15-minute sweep).
 *  BR-F5  an OT cancels a pending request, and leaves an activity until it starts.
 *  BR-F6  who may ask: all OTs of the course, or the creator's House.
 *  BR-F7  an approved OT becomes a participant with the source JOIN_REQUEST or AUTO_JOINED.
 *
 * Every write locks the activity row, so two approvals or two joins cannot overfill it.
 * One PENDING or APPROVED request per OT per activity (active_key), one live
 * participant row (live_key).
 */
class SocietyActivityJoinService
{
    public const MODULE          = 'SocietyActivity';
    public const MODULE_REQUESTS = 'SocietyActivityRequests';
    public const MESSAGE_MAX     = 250;

    /** What an OT sees of an activity, in the order a change names it (§15). */
    private const CHANGE_LABELS = [
        'title' => 'Title', 'category' => 'Category', 'start_at' => 'Start', 'end_at' => 'End',
        'venue' => 'Venue', 'description' => 'Description',
    ];

    /** Participant sources that count towards Maximum participants (BR-F3). */
    public const JOINED = ['JOIN_REQUEST', 'AUTO_JOINED'];

    /** I-05: OTs added on the spot count towards the limit too. */
    public const COUNTED = ['JOIN_REQUEST', 'AUTO_JOINED', 'ON_THE_SPOT'];

    // ------------------------------------------------------------------ reads

    /** @return array<int, int> activity pk => OTs joined through Explore */
    public static function joinedCounts(array $pks): array
    {
        if (! $pks) {
            return [];
        }

        return DB::table('society_activity_participant')->whereIn('society_activity_pk', $pks)->whereNull('removed_at')
            ->whereIn('source', self::COUNTED)->groupBy('society_activity_pk')
            ->selectRaw('society_activity_pk, COUNT(*) as n')->pluck('n', 'society_activity_pk')
            ->mapWithKeys(fn ($n, $k) => [(int) $k => (int) $n])->all();
    }

    /** @return array<int, int> activity pk => pending requests */
    public static function pendingCounts(array $pks): array
    {
        if (! $pks) {
            return [];
        }

        return DB::table('society_activity_join_request')->whereIn('society_activity_pk', $pks)->where('status', 'PENDING')
            ->groupBy('society_activity_pk')->selectRaw('society_activity_pk, COUNT(*) as n')->pluck('n', 'society_activity_pk')
            ->mapWithKeys(fn ($n, $k) => [(int) $k => (int) $n])->all();
    }

    /**
     * F-02: what the Explore card shows this OT, for each card. Adds to every card:
     * joined, spotsLeft and join (object: state, label, request pk, sent/decided time).
     *
     * States: ORGANISER, TAKING_PART (added by the organiser), PENDING, APPROVED, JOINED
     * (auto), DECLINED, FULL, CLOSED, NOT_OPEN (not for this OT), JOIN, REQUEST, or null
     * when the activity takes no requests.
     */
    public static function decorate(Collection $cards, int $studentPk): Collection
    {
        if ($cards->isEmpty()) {
            return $cards;
        }
        $pks      = $cards->pluck('pk')->all();
        $joined   = self::joinedCounts($pks);
        $now      = NominationService::now();
        $requests = DB::table('society_activity_join_request')->whereIn('society_activity_pk', $pks)->where('student_pk', $studentPk)
            ->orderByDesc('pk')->get()->groupBy('society_activity_pk')->map(fn ($g) => $g->first());
        $live     = DB::table('society_activity_participant')->whereIn('society_activity_pk', $pks)->where('student_pk', $studentPk)->whereNull('removed_at')
            ->get()->keyBy('society_activity_pk');
        $orgs     = DB::table('society_activity_organiser')->whereIn('society_activity_pk', $pks)->where('student_pk', $studentPk)->pluck('society_activity_pk')->map(fn ($p) => (int) $p)->all();
        $houseOf  = [];

        return $cards->map(function ($c) use ($joined, $now, $requests, $live, $orgs, $studentPk, &$houseOf) {
            $c->joined    = $joined[$c->pk] ?? 0;
            $c->spotsLeft = $c->maxParticipants !== null ? max(0, $c->maxParticipants - $c->joined) : null;
            $req  = $requests[$c->pk] ?? null;
            $part = $live[$c->pk] ?? null;

            $state = null;
            if ($c->creatorPk === $studentPk || in_array($c->pk, $orgs, true)) {
                $state = 'ORGANISER';
            } elseif ($part && in_array($part->source, self::JOINED, true)) {
                $state = $part->source === 'AUTO_JOINED' ? 'JOINED' : 'APPROVED';
            } elseif ($part) {
                $state = 'TAKING_PART';
            } elseif ($req && $req->status === 'PENDING') {
                $state = 'PENDING';
            } elseif ($c->allowJoin && $c->state === SocietyActivityService::STATE_UPCOMING) {
                if ($req && in_array($req->status, ['DECLINED', 'AUTO_DECLINED'], true)) {
                    $state = 'DECLINED';
                } elseif ($c->joinCloseAt && $now->gte($c->joinCloseAt)) {
                    $state = 'CLOSED';
                } elseif (! self::mayAsk($c, $studentPk, $houseOf)) {
                    $state = 'NOT_OPEN';
                } elseif ($c->spotsLeft === 0) {
                    $state = 'FULL';
                } else {
                    $state = $c->autoApprove ? 'JOIN' : 'REQUEST';
                }
            }

            $c->join = (object) [
                'state'     => $state,
                'requestPk' => $req ? (int) $req->pk : null,
                'sentAt'    => $req ? NominationService::at((string) $req->requested_at) : null,
                'canLeave'  => in_array($state, ['JOINED', 'APPROVED'], true) && $c->start && $now->lt($c->start),
            ];

            return $c;
        });
    }

    /**
     * F-05: one activity's requests for its creator: the summary, the three tabs and
     * whether auto-approval is on.
     */
    public static function board(int $activityPk): object
    {
        $card = SocietyActivityService::detail($activityPk, false);
        $card->joined    = self::joinedCounts([$activityPk])[$activityPk] ?? 0;
        $card->spotsLeft = $card->maxParticipants !== null ? max(0, $card->maxParticipants - $card->joined) : null;

        $rows   = DB::table('society_activity_join_request')->where('society_activity_pk', $activityPk)
            ->whereIn('status', ['PENDING', 'APPROVED', 'DECLINED', 'AUTO_DECLINED'])->orderBy('requested_at')->orderBy('pk')->get();
        $pks    = $rows->pluck('student_pk')->map(fn ($p) => (int) $p)->unique()->values()->all();
        $people = NominationService::students($pks);
        $houses = SocietyActivityService::courseStudents($card->coursePk, '', 0, $pks)->keyBy('pk');
        // An approved OT who left later is shown as approved, with the date they left.
        $left   = DB::table('society_activity_participant')->where('society_activity_pk', $activityPk)->whereIn('student_pk', $pks)
            ->whereIn('source', self::JOINED)->whereNotNull('removed_at')->pluck('removed_at', 'student_pk');

        $list = $rows->map(function ($r) use ($people, $houses, $left) {
            $p = $people[(int) $r->student_pk] ?? null;

            return (object) [
                'pk'      => (int) $r->pk,
                'student' => (int) $r->student_pk,
                'name'    => $p->name ?? '',
                'code'    => $p->code ?? '',
                'photo'   => $p->photo ?? null,
                'house'   => $houses[(int) $r->student_pk]->house ?? '',
                'message' => (string) $r->message,
                'status'  => (string) $r->status,
                'at'      => NominationService::at((string) $r->requested_at),
                'decided' => $r->decided_at ? NominationService::at((string) $r->decided_at) : null,
                'left'    => $r->status === 'APPROVED' && isset($left[$r->student_pk]) ? NominationService::at((string) $left[$r->student_pk]) : null,
            ];
        });

        return (object) [
            'activity' => $card,
            'pending'  => $list->where('status', 'PENDING')->values(),
            'approved' => $list->where('status', 'APPROVED')->values(),
            'declined' => $list->whereIn('status', ['DECLINED', 'AUTO_DECLINED'])->values(),
        ];
    }

    // ------------------------------------------------------------------ OT actions

    /** F-02, F-03: Join (auto-approval) or Request to Join. Returns the request. */
    public static function ask(int $activityPk, int $studentPk, ?string $message): object
    {
        self::expireDue();
        $message = trim((string) $message);
        if (mb_strlen($message) > self::MESSAGE_MAX) {
            self::fail('message', 'The message can be at most ' . self::MESSAGE_MAX . ' characters.');
        }

        $result = DB::transaction(function () use ($activityPk, $studentPk, $message) {
            $a   = self::lock($activityPk);
            $now = NominationService::now();

            if ($a->status !== 'PUBLISHED' || $a->hidden_at || ! $a->allow_join) {
                self::fail('activity', 'This activity does not take join requests.');
            }
            if (! $a->start_at || $now->gte(NominationService::at($a->start_at))) {
                self::fail('activity', 'This activity has already started.');
            }
            if ($a->join_close_at && $now->gte(NominationService::at($a->join_close_at))) {
                self::fail('activity', 'Join requests for this activity have closed.');
            }
            if ((int) $a->created_by_student_pk === $studentPk
                || DB::table('society_activity_organiser')->where('society_activity_pk', $a->pk)->where('student_pk', $studentPk)->exists()) {
                self::fail('activity', 'You are organising this activity.');
            }
            $houses = [];
            $card = (object) ['coursePk' => (int) $a->course_master_pk, 'creatorPk' => (int) $a->created_by_student_pk, 'whoCanJoin' => $a->who_can_join];
            if (! self::mayAsk($card, $studentPk, $houses)) {
                self::fail('activity', $a->who_can_join === 'HOUSE'
                    ? 'This activity is open to the OTs of the organiser\'s House only.'
                    : 'This activity is open to the OTs of its course only.');
            }
            if (self::liveParticipant($a->pk, $studentPk)) {
                self::fail('activity', 'You are already taking part in this activity.');
            }
            if (DB::table('society_activity_join_request')->where('society_activity_pk', $a->pk)->where('student_pk', $studentPk)->where('status', 'PENDING')->exists()) {
                self::fail('activity', 'You have already asked to join. Wait for the organiser.');
            }
            if (DB::table('society_activity_join_request')->where('society_activity_pk', $a->pk)->where('student_pk', $studentPk)->whereIn('status', ['DECLINED', 'AUTO_DECLINED'])->exists()) {
                self::fail('activity', 'Your request to join this activity was declined.');
            }
            if (self::isFull($a)) {
                self::fail('activity', 'This activity is full.');
            }

            $auto = (bool) $a->auto_approve;
            $pk = (int) DB::table('society_activity_join_request')->insertGetId([
                'society_activity_pk' => $a->pk,
                'student_pk'          => $studentPk,
                'message'             => $message !== '' ? $message : null,
                'status'              => $auto ? 'APPROVED' : 'PENDING',
                'requested_at'        => $now,
                'decided_at'          => $auto ? $now : null,
                'active_key'          => "{$a->pk}:{$studentPk}",
            ], 'pk');
            if ($auto) {
                self::addParticipant($a->pk, $studentPk, 'AUTO_JOINED', null, $now);
            }

            return (object) ['pk' => $pk, 'auto' => $auto, 'activity' => $a];
        });

        if (! $result->auto) {
            // The creator and the co-organisers can decide on it.
            $organisers = collect([(int) $result->activity->created_by_student_pk])
                ->merge(DB::table('society_activity_organiser')->where('society_activity_pk', $result->activity->pk)->pluck('student_pk')->map(fn ($p) => (int) $p))
                ->unique();
            foreach ($organisers as $to) {
                self::notify($to, 'Join request', self::name($studentPk) . " asked to join \"{$result->activity->title}\".", (int) $result->activity->pk, self::MODULE_REQUESTS, true);
            }
        }

        return $result;
    }

    /** BR-F5: cancel a pending request. */
    public static function cancel(int $requestPk, int $studentPk): object
    {
        return DB::transaction(function () use ($requestPk, $studentPk) {
            $r = DB::table('society_activity_join_request')->where('pk', $requestPk)->where('student_pk', $studentPk)->lockForUpdate()->first();
            if (! $r || $r->status !== 'PENDING') {
                self::fail('request', 'Only a pending request can be cancelled.');
            }
            DB::table('society_activity_join_request')->where('pk', $r->pk)->update(['status' => 'CANCELLED', 'decided_at' => NominationService::now(), 'active_key' => null]);

            return $r;
        });
    }

    /** BR-F5: leave an activity joined through Explore, until it starts. */
    public static function leave(int $activityPk, int $studentPk): void
    {
        DB::transaction(function () use ($activityPk, $studentPk) {
            $a   = self::lock($activityPk);
            $now = NominationService::now();
            if ($a->start_at && $now->gte(NominationService::at($a->start_at))) {
                self::fail('activity', 'The activity has started; you can no longer leave it here.');
            }
            $p = DB::table('society_activity_participant')->where('society_activity_pk', $a->pk)->where('student_pk', $studentPk)->whereNull('removed_at')->first();
            if (! $p || ! in_array($p->source, self::JOINED, true)) {
                self::fail('activity', 'You did not join this activity from Explore. Ask the organiser.');
            }
            DB::table('society_activity_participant')->where('pk', $p->pk)->update(['removed_at' => $now, 'live_key' => null]);
            // The request stays APPROVED in the record; it no longer blocks a new one.
            DB::table('society_activity_join_request')->where('society_activity_pk', $a->pk)->where('student_pk', $studentPk)->where('status', 'APPROVED')
                ->update(['active_key' => null]);
            DB::table('society_activity_change_log')->insert(['society_activity_pk' => $a->pk, 'changed_by_student_pk' => $studentPk, 'changed_at' => $now,
                'field' => 'participant_left', 'old_value' => (string) $studentPk, 'new_value' => null]);
        });
    }

    // ------------------------------------------------------------------ creator actions

    /**
     * F-05, F-06: approve requests of one activity (one, or every pending one). All or
     * nothing: refused if they do not fit in the spots left.
     *
     * @param  int[]|null  $requestPks  null: every pending request
     * @return int approved
     */
    public static function approve(int $activityPk, ?array $requestPks, int $creatorPk): int
    {
        self::expireDue();

        $approved = DB::transaction(function () use ($activityPk, $requestPks, $creatorPk) {
            $a = self::lockForCreator($activityPk, $creatorPk);
            $q = DB::table('society_activity_join_request')->where('society_activity_pk', $a->pk)->where('status', 'PENDING')->lockForUpdate();
            if ($requestPks !== null) {
                $q->whereIn('pk', $requestPks);
            }
            $rows = $q->orderBy('requested_at')->orderBy('pk')->get();
            if ($rows->isEmpty()) {
                self::fail('request', 'There is no pending request to approve.');
            }
            if ($requestPks !== null && $rows->count() !== count(array_unique($requestPks))) {
                self::fail('request', 'This request is no longer pending.');
            }

            $now   = NominationService::now();
            $fresh = $rows->reject(fn ($r) => self::liveParticipant($a->pk, (int) $r->student_pk));
            if ($a->max_participants !== null) {
                $left = max(0, (int) $a->max_participants - self::joined($a->pk));
                if ($fresh->count() > $left) {
                    self::fail('request', $left === 0
                        ? 'The activity is full (' . $a->max_participants . ' of ' . $a->max_participants . '). Raise Maximum participants to approve more.'
                        : "Only {$left} " . ($left === 1 ? 'spot is' : 'spots are') . " left; {$fresh->count()} requests were chosen. Approve them one by one or raise Maximum participants.");
                }
            }

            foreach ($rows as $r) {
                DB::table('society_activity_join_request')->where('pk', $r->pk)->update(['status' => 'APPROVED', 'decided_by_student_pk' => $creatorPk, 'decided_at' => $now]);
                if (! self::liveParticipant($a->pk, (int) $r->student_pk)) {
                    self::addParticipant($a->pk, (int) $r->student_pk, 'JOIN_REQUEST', $creatorPk, $now);
                }
            }

            // Full now: the requests still waiting cannot be approved, so they are declined.
            $full = collect();
            if (self::isFull($a)) {
                $full = DB::table('society_activity_join_request')->where('society_activity_pk', $a->pk)->where('status', 'PENDING')->lockForUpdate()->get(['pk', 'student_pk']);
                if ($full->isNotEmpty()) {
                    DB::table('society_activity_join_request')->whereIn('pk', $full->pluck('pk'))
                        ->update(['status' => 'AUTO_DECLINED', 'decided_at' => $now, 'active_key' => null]);
                }
            }

            return (object) ['activity' => $a, 'rows' => $rows, 'full' => $full];
        });

        foreach ($approved->rows as $r) {
            self::notify((int) $r->student_pk, 'Join request approved', "You're in: your request to join \"{$approved->activity->title}\" was approved.", (int) $approved->activity->pk, self::MODULE, true);
        }
        foreach ($approved->full as $r) {
            self::notify((int) $r->student_pk, 'Join request closed', "\"{$approved->activity->title}\" is full, so your request to join could not be approved.", (int) $approved->activity->pk, self::MODULE, true);
        }

        return $approved->rows->count();
    }

    /** F-06: decline; the OT is told, without a reason. */
    public static function decline(int $activityPk, int $requestPk, int $creatorPk): void
    {
        $r = DB::transaction(function () use ($activityPk, $requestPk, $creatorPk) {
            $a = self::lockForCreator($activityPk, $creatorPk);
            $r = DB::table('society_activity_join_request')->where('pk', $requestPk)->where('society_activity_pk', $a->pk)->lockForUpdate()->first();
            if (! $r || $r->status !== 'PENDING') {
                self::fail('request', 'This request is no longer pending.');
            }
            DB::table('society_activity_join_request')->where('pk', $r->pk)
                ->update(['status' => 'DECLINED', 'decided_by_student_pk' => $creatorPk, 'decided_at' => NominationService::now(), 'active_key' => null]);
            $r->title = $a->title;

            return $r;
        });

        self::notify((int) $r->student_pk, 'Join request not approved', "Your request to join \"{$r->title}\" was not approved.", (int) $activityPk, self::MODULE, true);
    }

    /** F-05: switch auto-approval for new requests. Pending ones stay for the creator. */
    public static function setAutoApprove(int $activityPk, bool $on, int $creatorPk, ?int $userPk): void
    {
        DB::transaction(function () use ($activityPk, $on, $creatorPk, $userPk) {
            $a = self::lockForCreator($activityPk, $creatorPk);
            if ((bool) $a->auto_approve === $on) {
                return;
            }
            DB::table('society_activity')->where('pk', $a->pk)->update(['auto_approve' => $on ? 1 : 0, 'updated_by' => $userPk]);
            DB::table('society_activity_change_log')->insert(['society_activity_pk' => $a->pk, 'changed_by' => $userPk, 'changed_by_student_pk' => $creatorPk,
                'changed_at' => NominationService::now(), 'field' => 'auto_approve', 'old_value' => (string) (int) $a->auto_approve, 'new_value' => (string) (int) $on]);
        });
    }

    /** I-06: tell the OTs added on the spot. */
    public static function notifyAddedOnTheSpot(int $activityPk, array $studentPks): void
    {
        $title = (string) DB::table('society_activity')->where('pk', $activityPk)->value('title');
        foreach ($studentPks as $pk) {
            self::notify((int) $pk, 'Added to an activity', "You were added to \"{$title}\" as a participant on the spot.", $activityPk, self::MODULE);
        }
    }

    /**
     * BRD v1.2 §15 "Activity changed after publishing": the OTs taking part get a bell and
     * an email naming what changed, e.g. "Blood Donation Camp" has changed: Start, Venue.
     * Only what an OT sees counts (main goal, set-up and joining settings do not), only
     * until the activity ends, and not the OT who made the change.
     *
     * @param  list<string>  $fields  society_activity columns that changed
     * @param  list<int>     $skip    OTs not to tell
     */
    public static function notifyChanged(int $activityPk, array $fields, ?int $byStudentPk, array $skip = []): void
    {
        $labels = array_values(array_intersect_key(self::CHANGE_LABELS, array_flip($fields)));
        if (! $labels) {
            return;
        }
        try {
            $a = DB::table('society_activity')->where('pk', $activityPk)->first(['title', 'end_at', 'status']);
            if (! $a || $a->status !== 'PUBLISHED' || ($a->end_at && NominationService::at((string) $a->end_at)->lte(NominationService::now()))) {
                return;
            }
            $who = DB::table('society_activity_participant')->where('society_activity_pk', $activityPk)->whereNull('removed_at')
                ->pluck('student_pk')->map(fn ($p) => (int) $p)->unique()->reject(fn ($p) => $p === $byStudentPk || in_array($p, array_map('intval', $skip), true));
        } catch (\Throwable $e) {
            Log::warning('club_society.activity_change_notify_failed', ['activity' => $activityPk, 'error' => class_basename($e)]);

            return;
        }

        $message = "\"{$a->title}\" has changed: " . implode(', ', $labels) . '.';
        foreach ($who as $pk) {
            self::notify($pk, 'Activity changed', $message, $activityPk, self::MODULE, true);
        }
    }

    // ------------------------------------------------------------------ BR-F4

    /**
     * Decline the requests still pending when their activity's requests closed, and tell
     * each OT. Safe to run often; the screens run it before they read.
     *
     * Each row is claimed with its own conditional update, and only a call whose update
     * moved the row tells the OT: concurrent calls (screens, ask/approve, the sweep) that
     * read the same pending rows, or an approval that got there first, send nothing more.
     *
     * @return int declined
     */
    public static function expireDue(): int
    {
        try {
            $now  = NominationService::now();
            $rows = DB::table('society_activity_join_request as q')
                ->join('society_activity as a', 'a.pk', '=', 'q.society_activity_pk')
                ->where('q.status', 'PENDING')
                ->where(fn ($w) => $w->where('a.join_close_at', '<=', $now->format('Y-m-d H:i:s'))
                    ->orWhere('a.start_at', '<=', $now->format('Y-m-d H:i:s')))
                ->get(['q.pk', 'q.student_pk', 'a.pk as activity', 'a.title']);
            if ($rows->isEmpty()) {
                return 0;
            }

            $done = 0;
            foreach ($rows as $r) {
                $moved = DB::table('society_activity_join_request')->where('pk', $r->pk)->where('status', 'PENDING')
                    ->update(['status' => 'AUTO_DECLINED', 'decided_at' => $now, 'active_key' => null]);
                if ($moved !== 1) {
                    continue;
                }
                $done++;
                self::notify((int) $r->student_pk, 'Join request closed', "Join requests for \"{$r->title}\" closed before your request was approved.", (int) $r->activity, self::MODULE, true);
            }

            return $done;
        } catch (\Throwable $e) {
            Log::warning('club_society.activity_join_expiry_failed', ['error' => $e->getMessage()]);

            return 0;
        }
    }

    // ------------------------------------------------------------------ internals

    /** BR-F6: an OT of the course, and of the creator's House when it is limited to it. */
    private static function mayAsk(object $c, int $studentPk, array &$houseOf): bool
    {
        $house = function (int $pk) use ($c, &$houseOf) {
            $key = $c->coursePk . ':' . $pk;
            if (! array_key_exists($key, $houseOf)) {
                $houseOf[$key] = NominationService::houseOf($pk, $c->coursePk)->house_group_pk ?? null;
            }

            return $houseOf[$key];
        };
        $mine = $house($studentPk);
        if ($mine === null) {
            return false;
        }

        return ($c->whoCanJoin ?? 'COURSE') !== 'HOUSE' || $mine === $house($c->creatorPk);
    }

    private static function lock(int $activityPk): object
    {
        $a = DB::table('society_activity')->where('pk', $activityPk)->lockForUpdate()->first();
        if (! $a) {
            self::fail('activity', 'This activity was not found.');
        }

        return $a;
    }

    /** E-11: the creator and the co-organisers decide on requests. */
    private static function lockForCreator(int $activityPk, int $creatorPk): object
    {
        $a = self::lock($activityPk);
        if ((int) $a->created_by_student_pk !== $creatorPk && ! SocietyActivityService::isCoOrganiser((int) $a->pk, $creatorPk)) {
            self::fail('activity', 'Only the organisers of this activity can decide on its requests.');
        }
        if ($a->status !== 'PUBLISHED') {
            self::fail('activity', 'This activity is not published.');
        }

        return $a;
    }

    private static function joined(int $activityPk): int
    {
        return DB::table('society_activity_participant')->where('society_activity_pk', $activityPk)->whereNull('removed_at')->whereIn('source', self::COUNTED)->count();
    }

    private static function isFull(object $a): bool
    {
        return $a->max_participants !== null && self::joined((int) $a->pk) >= (int) $a->max_participants;
    }

    private static function liveParticipant(int $activityPk, int $studentPk): bool
    {
        return DB::table('society_activity_participant')->where('society_activity_pk', $activityPk)->where('student_pk', $studentPk)->whereNull('removed_at')->exists();
    }

    private static function addParticipant(int $activityPk, int $studentPk, string $source, ?int $byStudentPk, $now): void
    {
        DB::table('society_activity_participant')->insert([
            'society_activity_pk' => $activityPk,
            'student_pk'          => $studentPk,
            'source'              => $source,
            'added_by_student_pk' => $byStudentPk,
            'added_at'            => $now,
            'live_key'            => "{$activityPk}:{$studentPk}",
        ]);
    }

    private static function name(int $studentPk): string
    {
        return NominationService::students([$studentPk])->first()->name ?? 'An OT';
    }

    /**
     * Bell for an OT (receiver is the student pk, as for nominations), and with $email an
     * email to the OT's address after the response (BRD v1.2 §15: join request sent, and
     * approved / declined / auto-declined, go "In-app, email"). Never throws.
     */
    private static function notify(int $studentPk, string $title, string $message, int $activityPk, string $module, bool $email = false): void
    {
        try {
            app(NotificationService::class)->create($studentPk, NominationNotifier::TYPE, $module, $activityPk, $title, $message);
        } catch (\Throwable $e) {
            Log::warning('club_society.activity_bell_failed', ['student' => $studentPk, 'error' => class_basename($e)]);
        }

        if (! $email) {
            return;
        }
        try {
            $address = DB::table('student_master')->where('pk', $studentPk)->value('email');
        } catch (\Throwable $e) {
            $address = null;
        }
        if (! $address) {
            return;
        }

        $where = $module === self::MODULE_REQUESTS
            ? 'Open Sargam > Club/ Society > My Society Activities to approve or decline it.'
            : 'Open Sargam > Club/ Society > Explore Activities to see the activity.';
        $send = function () use ($address, $title, $message, $where) {
            (new EmailService("Sargam: {$title}"))->sendBulk(collect([$address]), $message . "

" . $where);
        };
        // A web request sends after the response, so the OT does not wait on the mail server;
        // the 15-minute sweep (console) has no response to wait for and sends at once.
        if (app()->runningInConsole()) {
            $send();
        } else {
            dispatch($send)->afterResponse();
        }
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
