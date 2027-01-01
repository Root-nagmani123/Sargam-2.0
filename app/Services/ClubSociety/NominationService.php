<?php

namespace App\Services\ClubSociety;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Club/ Society Election, Phase 1: OT nominations with peer nomination and consent
 * (BRD Feature D, rules BR-D1 to BR-D10).
 *
 * Every rule lives here; the controllers validate input shape, pass the acting OT's
 * own student pk (never one from the request) and audit.
 *
 * A course's nomination window, limit N and posts come from Election Rules (Phase 0).
 * An OT's House is their active House Group membership for that course.
 *
 * Concurrency (NF-03): every write that could break the limit or a "one live row"
 * rule runs in a transaction that first locks the course's election_rule row, so two
 * accepts racing for an OT's last slot are serialised; the unique live_key and
 * pending_key indexes back this up at the database.
 */
class NominationService
{
    public const MAX_MESSAGE = 250;

    public const DECLINE_REASONS = [
        'FOCUS' => 'I want to focus on the post I already nominated for',
        'TIME'  => "I don't have the time for this post",
        'OTHER' => 'Other',
    ];

    /** Hours before the window closes when a nominee with a pending request is reminded (BR-D7). */
    public const REMINDER_HOURS = 12;

    public const STATE_NOT_SCHEDULED = 'NOT_SCHEDULED';
    public const STATE_UPCOMING      = 'UPCOMING';
    public const STATE_OPEN          = 'OPEN';
    public const STATE_CLOSED        = 'CLOSED';

    // ------------------------------------------------------------------ window

    /** Server time in IST (NF-03). The app timezone is Asia/Kolkata; this does not rely on it. */
    /** Whether an OT may nominate another OT (config club_society.ot_peer_nominations). */
    public static function peerNominationsOn(): bool
    {
        return (bool) config('club_society.ot_peer_nominations', false);
    }

    public static function now(): Carbon
    {
        return Carbon::now('Asia/Kolkata');
    }

    /** @param  object|null  $rule  an election_rule row */
    public static function windowState(?object $rule): string
    {
        if (! $rule || ! $rule->nomination_open_at || ! $rule->nomination_close_at) {
            return self::STATE_NOT_SCHEDULED;
        }

        $now = self::now();
        if ($now->lt(self::at($rule->nomination_open_at))) {
            return self::STATE_UPCOMING;
        }

        return $now->lt(self::at($rule->nomination_close_at)) ? self::STATE_OPEN : self::STATE_CLOSED;
    }

    /** A stored window time, read as IST. */
    public static function at(string $value): Carbon
    {
        return Carbon::parse($value, 'Asia/Kolkata');
    }

    // ------------------------------------------------------------------ reads

    /**
     * The courses this OT can nominate in: every course with Election Rules in which
     * the OT has an active House membership. Newest window first.
     *
     * @return Collection<int, object{course_master_pk:int, house_group_pk:int, house_name:string}>
     */
    public static function coursesFor(int $studentPk): Collection
    {
        return DB::table('election_rule as r')
            ->join('group_type_master_course_master_map as g', 'g.course_name', '=', 'r.course_master_pk')
            ->join('course_group_type_master as t', 't.pk', '=', 'g.type_name')
            ->join('student_course_group_map as m', 'm.group_type_master_course_master_map_pk', '=', 'g.pk')
            ->where('m.student_master_pk', $studentPk)
            ->where('m.active_inactive', 1)
            ->where('g.active_inactive', 1)
            ->whereRaw('LOWER(t.type_name) LIKE ?', ['%house%'])
            ->orderByDesc('r.nomination_open_at')
            ->orderByDesc('r.course_master_pk')
            ->get(['r.course_master_pk', 'g.pk as house_group_pk', 'g.group_name as house_name'])
            ->unique('course_master_pk')
            ->values()
            ->map(fn ($r) => (object) [
                'course_master_pk' => (int) $r->course_master_pk,
                'house_group_pk'   => (int) $r->house_group_pk,
                'house_name'       => (string) $r->house_name,
            ]);
    }

    /** K-02: the name of the OT's House in a course (else in their first course), or null. */
    public static function houseNameFor(?int $studentPk, ?int $coursePk = null): ?string
    {
        if (! $studentPk) {
            return null;
        }
        try {
            $courses = self::coursesFor($studentPk);
        } catch (\Throwable) {
            return null; // no election tables on this database
        }
        $m = ($coursePk ? $courses->firstWhere('course_master_pk', $coursePk) : null) ?? $courses->first();

        return $m->house_name ?? null;
    }

    /** The OT's active House in a course, or null. */
    public static function houseOf(int $studentPk, int $coursePk): ?object
    {
        return self::coursesFor($studentPk)->firstWhere('course_master_pk', $coursePk);
    }

    /**
     * Active members of a House, with what the screens show of them.
     *
     * @return Collection<int, object> keyed by student pk
     */
    public static function houseMembers(int $housePk): Collection
    {
        return DB::table('student_course_group_map as m')
            ->join('student_master as s', 's.pk', '=', 'm.student_master_pk')
            ->where('m.group_type_master_course_master_map_pk', $housePk)
            ->where('m.active_inactive', 1)
            ->orderBy('s.first_name')
            ->orderBy('s.last_name')
            ->get(['s.pk', 's.first_name', 's.middle_name', 's.last_name', 's.generated_OT_code', 's.photo_path', DrawService::genderSql('s')])
            ->keyBy(fn ($s) => (int) $s->pk);
    }

    /** People to show, by student pk: name, OT code, photo URL. */
    public static function students(array $pks): Collection
    {
        if (! $pks) {
            return collect();
        }

        return DB::table('student_master as s')
            ->whereIn('s.pk', array_unique($pks))
            ->get(['s.pk', 's.first_name', 's.middle_name', 's.last_name', 's.generated_OT_code', 's.photo_path', DrawService::genderSql('s')])
            ->keyBy(fn ($s) => (int) $s->pk)
            ->map(fn ($s) => self::person($s));
    }

    public static function person(object $s): object
    {
        return (object) [
            'pk'    => (int) $s->pk,
            'name'  => self::fullName($s),
            'code'  => (string) ($s->generated_OT_code ?? ''),
            'photo' => OfficeBearerService::photoUrl($s->photo_path ?? null),
            'gender' => DrawService::genderCode($s->gender ?? null),
        ];
    }

    public static function fullName(object $s): string
    {
        return trim(preg_replace('/\s+/', ' ', implode(' ', [$s->first_name ?? '', $s->middle_name ?? '', $s->last_name ?? ''])));
    }

    /** Submitted nominations an OT holds in a course; self and accepted both count (BR-D2). */
    public static function liveCount(int $coursePk, int $studentPk): int
    {
        return DB::table('election_nomination')
            ->where('course_master_pk', $coursePk)
            ->where('nominee_student_pk', $studentPk)
            ->where('status', 'SUBMITTED')
            ->count();
    }

    /** @return array<int, int> student pk => submitted nominations, for the given students */
    public static function liveCounts(int $coursePk, array $studentPks): array
    {
        if (! $studentPks) {
            return [];
        }

        return DB::table('election_nomination')
            ->where('course_master_pk', $coursePk)
            ->whereIn('nominee_student_pk', $studentPks)
            ->where('status', 'SUBMITTED')
            ->groupBy('nominee_student_pk')
            ->select('nominee_student_pk', DB::raw('COUNT(*) as c'))
            ->pluck('c', 'nominee_student_pk')
            ->map(fn ($c) => (int) $c)
            ->all();
    }

    /**
     * Why an OT cannot be nominated for a post by this nominator (BR-D5), or null
     * when they can. Pending requests do not count towards the limit (BR-D2).
     */
    public static function ineligibleReason(int $coursePk, int $postPk, int $nomineePk, int $nominatorPk, int $limit): ?string
    {
        return self::ineligibleReasons($coursePk, $postPk, [$nomineePk], $nominatorPk, $limit)[$nomineePk] ?? null;
    }

    /**
     * BR-D5 for many nominees at once (the Nominate an OT list).
     *
     * @return array<int, string> nominee pk => reason, for the ineligible ones only
     */
    public static function ineligibleReasons(int $coursePk, int $postPk, array $nomineePks, int $nominatorPk, int $limit): array
    {
        $counts = self::liveCounts($coursePk, $nomineePks);

        $holdsPost = DB::table('election_nomination')
            ->where('course_master_pk', $coursePk)
            ->where('election_post_pk', $postPk)
            ->where('status', 'SUBMITTED')
            ->whereIn('nominee_student_pk', $nomineePks)
            ->pluck('nominee_student_pk')->map(fn ($p) => (int) $p)->flip();

        $pending = DB::table('election_nomination_request')
            ->where('course_master_pk', $coursePk)
            ->where('election_post_pk', $postPk)
            ->where('status', 'PENDING')
            ->whereIn('nominee_student_pk', $nomineePks)
            ->pluck('nominee_student_pk')->map(fn ($p) => (int) $p)->flip();

        $declinedMe = DB::table('election_nomination_request')
            ->where('course_master_pk', $coursePk)
            ->where('election_post_pk', $postPk)
            ->where('nominator_student_pk', $nominatorPk)
            ->where('status', 'DECLINED')
            ->whereIn('nominee_student_pk', $nomineePks)
            ->pluck('nominee_student_pk')->map(fn ($p) => (int) $p)->flip();

        $reasons = [];
        foreach ($nomineePks as $pk) {
            $pk = (int) $pk;
            $has = $counts[$pk] ?? 0;

            if ($pk === $nominatorPk) {
                $reasons[$pk] = 'This is you. Use "Nominate Myself".';
            } elseif ($holdsPost->has($pk)) {
                $reasons[$pk] = 'Already nominated for this post';
            } elseif ($pending->has($pk)) {
                $reasons[$pk] = 'Already has a request pending for this post';
            } elseif ($declinedMe->has($pk)) {
                $reasons[$pk] = 'Declined your nomination for this post';
            } elseif ($has >= $limit) {
                $reasons[$pk] = "Already has {$has} of {$limit} nominations";
            }
        }

        return $reasons;
    }

    // ------------------------------------------------------------------ OT actions

    /** BR-D1, BR-D2, BR-D3: submit a self-nomination. Returns the nomination pk. */
    public static function nominateSelf(int $studentPk, int $coursePk, int $postPk): int
    {
        $house = self::requireHouse($studentPk, $coursePk);

        return DB::transaction(function () use ($studentPk, $coursePk, $postPk, $house) {
            $rule = self::lockOpenRule($coursePk);
            $post = self::requirePost($coursePk, $postPk);

            if (self::holdsPost($coursePk, $postPk, $studentPk)) {
                self::fail('post', "You are already nominated for {$post->title}.");
            }
            if (self::pendingRequestFor($coursePk, $postPk, $studentPk)) {
                self::fail('post', "An OT has already nominated you for {$post->title}. Accept that request in \"Requests for Me\" instead.");
            }
            self::assertUnderLimit($coursePk, $studentPk, (int) $rule->max_nominations_per_ot, 'post', 'You');

            $now = self::now();

            return self::insertNomination([
                'course_master_pk'   => $coursePk,
                'election_post_pk'   => $postPk,
                'house_group_pk'     => $house->house_group_pk,
                'nominee_student_pk' => $studentPk,
                'source'             => 'SELF',
                'consent_at'         => $now,
                'submitted_at'       => $now,
            ]);
        });
    }

    /**
     * BR-D3, BR-D4, BR-D5: send a peer nomination request. The nominator's own limit
     * is not used (BR-D4). Returns the request pk.
     */
    public static function sendRequest(int $nominatorPk, int $coursePk, int $postPk, int $nomineePk, ?string $message): int
    {
        if (! self::peerNominationsOn()) {
            self::fail('nominee', 'OTs can nominate only themselves. Use "Nominate Myself".');
        }

        $house = self::requireHouse($nominatorPk, $coursePk);

        if ($nomineePk === $nominatorPk) {
            self::fail('nominee', 'To nominate yourself, use "Nominate Myself".');
        }

        $nomineeHouse = self::houseOf($nomineePk, $coursePk);
        if (! $nomineeHouse || $nomineeHouse->house_group_pk !== $house->house_group_pk) {
            self::fail('nominee', 'You can nominate only OTs of your own House.');
        }

        $message = trim((string) $message);
        if (mb_strlen($message) > self::MAX_MESSAGE) {
            self::fail('message', 'The message can be at most ' . self::MAX_MESSAGE . ' characters.');
        }

        return DB::transaction(function () use ($nominatorPk, $coursePk, $postPk, $nomineePk, $message, $house) {
            $rule = self::lockOpenRule($coursePk);
            self::requirePost($coursePk, $postPk);

            $reason = self::ineligibleReason($coursePk, $postPk, $nomineePk, $nominatorPk, (int) $rule->max_nominations_per_ot);
            if ($reason !== null) {
                self::fail('nominee', "This OT can't be nominated: {$reason}.");
            }

            return (int) DB::table('election_nomination_request')->insertGetId([
                'course_master_pk'     => $coursePk,
                'election_post_pk'     => $postPk,
                'house_group_pk'       => $house->house_group_pk,
                'nominator_student_pk' => $nominatorPk,
                'nominee_student_pk'   => $nomineePk,
                'message'              => $message !== '' ? $message : null,
                'status'               => 'PENDING',
                'pending_key'          => self::key($coursePk, $postPk, $nomineePk),
                'sent_at'              => self::now(),
            ], 'pk');
        });
    }

    /**
     * BR-D2, BR-D6, BR-D10: the nominee accepts. The limit check and the insert run in
     * one transaction under the course lock, so the limit can never be exceeded (NF-03).
     * Returns the nomination pk.
     */
    public static function accept(int $nomineePk, int $requestPk): int
    {
        return DB::transaction(function () use ($nomineePk, $requestPk) {
            $request = self::lockRequest($requestPk, 'nominee_student_pk', $nomineePk);
            $rule    = self::lockOpenRule((int) $request->course_master_pk);
            $coursePk = (int) $request->course_master_pk;
            $postPk   = (int) $request->election_post_pk;
            $post     = self::requirePost($coursePk, $postPk);

            if (self::holdsPost($coursePk, $postPk, $nomineePk)) {
                self::fail('request', "You are already nominated for {$post->title}.");
            }

            $limit = (int) $rule->max_nominations_per_ot;
            $has   = self::liveCount($coursePk, $nomineePk);
            if ($has >= $limit) {
                self::fail('request', "You already have {$has} of {$limit} nominations. Withdraw one nomination first, then accept this one.");
            }

            $now = self::now();
            $nominationPk = self::insertNomination([
                'course_master_pk'               => $coursePk,
                'election_post_pk'               => $postPk,
                'house_group_pk'                 => (int) $request->house_group_pk,
                'nominee_student_pk'             => $nomineePk,
                'source'                         => 'PEER',
                'nominated_by_student_pk'        => (int) $request->nominator_student_pk,
                'election_nomination_request_pk' => (int) $request->pk,
                'consent_at'                     => $now,
                'submitted_at'                   => $now,
            ]);

            DB::table('election_nomination_request')->where('pk', $request->pk)->update([
                'status'                 => 'ACCEPTED',
                'pending_key'            => null,
                'responded_at'           => $now,
                'election_nomination_pk' => $nominationPk,
            ]);

            return $nominationPk;
        });
    }

    /** BR-D9: the nominee declines; the reason is optional and private. */
    public static function decline(int $nomineePk, int $requestPk, ?string $reasonCode, ?string $comment): void
    {
        if ($reasonCode !== null && $reasonCode !== '' && ! array_key_exists($reasonCode, self::DECLINE_REASONS)) {
            self::fail('reason', 'Choose a reason from the list.');
        }
        $comment = trim((string) $comment);
        if (mb_strlen($comment) > 500) {
            self::fail('comment', 'Comments can be at most 500 characters.');
        }

        DB::transaction(function () use ($nomineePk, $requestPk, $reasonCode, $comment) {
            $request = self::lockRequest($requestPk, 'nominee_student_pk', $nomineePk);
            self::lockOpenRule((int) $request->course_master_pk);

            DB::table('election_nomination_request')->where('pk', $request->pk)->update([
                'status'              => 'DECLINED',
                'pending_key'         => null,
                'responded_at'        => self::now(),
                'decline_reason_code' => $reasonCode ?: null,
                'decline_comment'     => $comment !== '' ? $comment : null,
            ]);
        });
    }

    /** BR-D8: the nominator withdraws a request while it is pending. */
    public static function withdrawRequest(int $nominatorPk, int $requestPk): void
    {
        DB::transaction(function () use ($nominatorPk, $requestPk) {
            $request = self::lockRequest($requestPk, 'nominator_student_pk', $nominatorPk);
            self::lockOpenRule((int) $request->course_master_pk);

            DB::table('election_nomination_request')->where('pk', $request->pk)->update([
                'status'       => 'WITHDRAWN',
                'pending_key'  => null,
                'responded_at' => self::now(),
            ]);
        });
    }

    /** BR-D8: an OT withdraws their own submitted nomination (self or accepted) until the window closes. */
    public static function withdrawNomination(int $studentPk, int $nominationPk): object
    {
        return DB::transaction(function () use ($studentPk, $nominationPk) {
            $nomination = DB::table('election_nomination')
                ->where('pk', $nominationPk)
                ->where('nominee_student_pk', $studentPk)
                ->lockForUpdate()
                ->first();

            if (! $nomination || $nomination->status !== 'SUBMITTED') {
                self::fail('nomination', 'This nomination is not yours to withdraw, or is already withdrawn.');
            }
            if ($nomination->source === 'DN_ADN') {
                self::fail('nomination', 'A DN/ADN nomination can only be changed by the Super Admin.');
            }

            self::lockOpenRule((int) $nomination->course_master_pk);

            DB::table('election_nomination')->where('pk', $nomination->pk)->update([
                'status'       => 'WITHDRAWN',
                'live_key'     => null,
                'withdrawn_at' => self::now(),
            ]);

            return $nomination;
        });
    }

    // ------------------------------------------------------------------ admin

    /**
     * A DN/ADN nomination on shortfall (Election Rules card 2: "DN/ADN nominate"),
     * entered by the Super Admin after the window has closed and before the House's
     * Stage 1 draw, for a post and House that got fewer nominations than seats, or too
     * few of one gender for the Stage 1 rule (decision D-2). The nominating DN/ADN must
     * be staff of that House in Election Rules. The OT's limit still applies.
     */
    public static function addStaffNomination(int $coursePk, int $housePk, int $postPk, int $studentPk, int $employeePk, ?int $userPk): int
    {
        return DB::transaction(function () use ($coursePk, $housePk, $postPk, $studentPk, $employeePk, $userPk) {
            $rule = DB::table('election_rule')->where('course_master_pk', $coursePk)->lockForUpdate()->first();
            if (! $rule) {
                self::fail('course', 'This course has no Election Rules.');
            }
            if (self::windowState($rule) !== self::STATE_CLOSED) {
                self::fail('post', 'DN/ADN nominations are added after the nomination window closes.');
            }
            if ($rule->shortfall_mode !== 'DN_ADN') {
                self::fail('post', 'Election Rules leave a short post vacant; DN/ADN nominations are switched off for this course.');
            }

            $post = self::requirePost($coursePk, $postPk);
            $house = ElectionSetupService::houseGroups($coursePk)->firstWhere('pk', $housePk);
            if (! $house) {
                self::fail('house', 'Choose a House of this course.');
            }

            $member = self::houseOf($studentPk, $coursePk);
            if (! $member || $member->house_group_pk !== $housePk) {
                self::fail('student', 'Choose an OT of this House.');
            }

            $staff = DB::table('office_bearer_assignment as a')
                ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
                ->join('election_body as b', 'b.pk', '=', 'r.election_body_pk')
                ->where('a.course_master_pk', $coursePk)
                ->where('b.house_group_pk', $housePk)
                ->where('a.person_type', 'STAFF')
                ->where('r.title', 'like', '%Nominee%') // DN and ADN, not the clerk
                ->whereIn('a.status', ['DRAFT', 'ACTIVE'])
                ->where('a.employee_pk', $employeePk)
                ->exists();
            if (! $staff) {
                self::fail('employee', "Choose the DN or ADN of {$house->group_name}, as set in Election Rules.");
            }

            if (DrawService::hasStage1($coursePk, $housePk)) {
                self::fail('post', "Stage 1 has been run for {$house->group_name}, so its nominations are locked. An open seat is filled from Club and Society Result Drive.");
            }

            $submitted = DB::table('election_nomination as n')
                ->join('student_master as s', 's.pk', '=', 'n.nominee_student_pk')
                ->where('n.course_master_pk', $coursePk)
                ->where('n.house_group_pk', $housePk)
                ->where('n.election_post_pk', $postPk)
                ->where('n.status', 'SUBMITTED')
                ->get([DrawService::genderSql('s')])->pluck('gender')
                ->map(fn ($g) => DrawService::genderCode($g));
            $filled = $submitted->count();

            // A full post still takes a DN/ADN nomination of a gender the Stage 1 rule
            // is short of (decision D-2): without it the draw cannot meet the rule.
            if ($filled >= (int) $post->seats_per_house) {
                $min    = DrawService::stage1Minimum($rule, $post);
                $gender = DrawService::genderOf($studentPk);
                $has    = $submitted->filter(fn ($g) => $g === $gender)->count();

                if (! $min || $gender === '' || $has >= $min) {
                    self::fail('post', "{$post->title} already has {$filled} nominations for {$post->seats_per_house} seats in {$house->group_name}; there is no shortfall"
                        . ($min && $gender !== '' ? " and {$has} " . DrawService::genderWord($gender, $has !== 1) . ' already meet the ' . DrawService::ruleLabel($rule) : '')
                        . '.');
                }
            }

            if (self::holdsPost($coursePk, $postPk, $studentPk)) {
                self::fail('student', "This OT is already nominated for {$post->title}.");
            }
            self::assertUnderLimit($coursePk, $studentPk, (int) $rule->max_nominations_per_ot, 'student', 'This OT');

            $now = self::now();

            return self::insertNomination([
                'course_master_pk'         => $coursePk,
                'election_post_pk'         => $postPk,
                'house_group_pk'           => $housePk,
                'nominee_student_pk'       => $studentPk,
                'source'                   => 'DN_ADN',
                'nominated_by_employee_pk' => $employeePk,
                'submitted_at'             => $now,
                'created_by'               => $userPk,
            ]);
        });
    }

    // ------------------------------------------------------------------ sweeps

    /**
     * BR-D7: pending requests of courses whose window has closed become EXPIRED.
     * Run by the scheduler and before any screen reads requests, so a request is never
     * shown as pending after the close even if the scheduler is late.
     *
     * @return Collection<int, object> the requests expired now (for notifications)
     */
    public static function expireDue(?int $coursePk = null): Collection
    {
        $now = self::now();

        $courses = DB::table('election_rule')
            ->whereNotNull('nomination_close_at')
            ->where('nomination_close_at', '<=', $now->format('Y-m-d H:i:s'))
            ->when($coursePk, fn ($q) => $q->where('course_master_pk', $coursePk))
            ->pluck('course_master_pk');

        if ($courses->isEmpty()) {
            return collect();
        }

        $due = DB::table('election_nomination_request')
            ->whereIn('course_master_pk', $courses)
            ->where('status', 'PENDING')
            ->get();

        if ($due->isNotEmpty()) {
            DB::table('election_nomination_request')
                ->whereIn('pk', $due->pluck('pk'))
                ->where('status', 'PENDING')
                ->update(['status' => 'EXPIRED', 'pending_key' => null, 'responded_at' => $now]);
        }

        return $due;
    }

    /**
     * Pending requests whose window closes within REMINDER_HOURS and that have not been
     * reminded yet; marks them reminded and returns them.
     *
     * @return Collection<int, object>
     */
    public static function remindDue(): Collection
    {
        $now = self::now();

        $courses = DB::table('election_rule')
            ->whereNotNull('nomination_close_at')
            ->where('nomination_close_at', '>', $now->format('Y-m-d H:i:s'))
            ->where('nomination_close_at', '<=', $now->copy()->addHours(self::REMINDER_HOURS)->format('Y-m-d H:i:s'))
            ->pluck('course_master_pk');

        if ($courses->isEmpty()) {
            return collect();
        }

        $due = DB::table('election_nomination_request')
            ->whereIn('course_master_pk', $courses)
            ->where('status', 'PENDING')
            ->whereNull('reminded_at')
            ->get();

        if ($due->isNotEmpty()) {
            DB::table('election_nomination_request')->whereIn('pk', $due->pluck('pk'))->update(['reminded_at' => $now]);
        }

        return $due;
    }

    // ------------------------------------------------------------------ helpers

    private static function requireHouse(int $studentPk, int $coursePk): object
    {
        $house = self::houseOf($studentPk, $coursePk);
        if (! $house) {
            self::fail('course', 'You are not a member of a House in this course, so you cannot nominate here.');
        }

        return $house;
    }

    /** Lock the course's rules and require the window to be open (BR-D1, NF-03). */
    private static function lockOpenRule(int $coursePk): object
    {
        $rule = DB::table('election_rule')->where('course_master_pk', $coursePk)->lockForUpdate()->first();

        $state = self::windowState($rule);
        if ($state !== self::STATE_OPEN) {
            self::fail('window', $state === self::STATE_UPCOMING
                ? 'Nominations have not opened yet.'
                : 'Nominations are closed.');
        }

        return $rule;
    }

    private static function requirePost(int $coursePk, int $postPk): object
    {
        $post = DB::table('election_post')->where('pk', $postPk)->where('course_master_pk', $coursePk)->first();
        if (! $post) {
            self::fail('post', 'Choose a post of this course.');
        }

        return $post;
    }

    /** A PENDING request addressed to (or sent by) this OT, locked. */
    private static function lockRequest(int $requestPk, string $column, int $studentPk): object
    {
        $request = DB::table('election_nomination_request')
            ->where('pk', $requestPk)
            ->where($column, $studentPk)
            ->lockForUpdate()
            ->first();

        if (! $request) {
            self::fail('request', 'This request is not yours.');
        }
        if ($request->status !== 'PENDING') {
            self::fail('request', 'This request is no longer pending.');
        }

        return $request;
    }

    private static function holdsPost(int $coursePk, int $postPk, int $studentPk): bool
    {
        return DB::table('election_nomination')
            ->where('course_master_pk', $coursePk)
            ->where('election_post_pk', $postPk)
            ->where('nominee_student_pk', $studentPk)
            ->where('status', 'SUBMITTED')
            ->exists();
    }

    private static function pendingRequestFor(int $coursePk, int $postPk, int $studentPk): bool
    {
        return DB::table('election_nomination_request')
            ->where('course_master_pk', $coursePk)
            ->where('election_post_pk', $postPk)
            ->where('nominee_student_pk', $studentPk)
            ->where('status', 'PENDING')
            ->exists();
    }

    private static function assertUnderLimit(int $coursePk, int $studentPk, int $limit, string $field, string $who): void
    {
        $has = self::liveCount($coursePk, $studentPk);
        if ($has >= $limit) {
            $verb = $who === 'You' ? 'have' : 'has';
            self::fail($field, "{$who} already {$verb} {$has} of {$limit} nominations.");
        }
    }

    /** Insert a SUBMITTED nomination with its live key; also used by the draw for an open seat (decision D-1). */
    public static function insertNomination(array $row): int
    {
        return (int) DB::table('election_nomination')->insertGetId($row + [
            'status'   => 'SUBMITTED',
            'live_key' => self::key($row['course_master_pk'], $row['election_post_pk'], $row['nominee_student_pk']),
        ], 'pk');
    }

    private static function key(int $coursePk, int $postPk, int $studentPk): string
    {
        return "{$coursePk}:{$postPk}:{$studentPk}";
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
