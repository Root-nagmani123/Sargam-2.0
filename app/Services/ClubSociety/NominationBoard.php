<?php

namespace App\Services\ClubSociety;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read models for the nomination screens: the OT's Nominations screen (BRD D-01 to
 * D-10) and the admin House Nominations list (D-12). No writes except the lazy
 * expiry of overdue requests (BR-D7).
 *
 * Decline reasons are read only into the nominee's own view and the Super Admin's
 * (BR-D9); the nominator's queries never select them.
 */
class NominationBoard
{
    /** Status labels for a request, as the nominator sees it (D-06). */
    public const NOMINATOR_STATUS = [
        'PENDING'   => 'Awaiting consent',
        'ACCEPTED'  => 'Accepted · Submitted',
        'DECLINED'  => 'Declined',
        'WITHDRAWN' => 'Withdrawn',
        'EXPIRED'   => 'Expired',
    ];

    /**
     * Everything the OT's Nominations screen shows, for one course.
     */
    public static function forOt(int $studentPk, object $membership): object
    {
        $coursePk = $membership->course_master_pk;
        NominationNotifier::requestsExpired(NominationService::expireDue($coursePk));

        $rule  = DB::table('election_rule')->where('course_master_pk', $coursePk)->first();
        $limit = (int) $rule->max_nominations_per_ot;
        $state = NominationService::windowState($rule);
        $posts = ElectionSetupService::posts($coursePk)->keyBy(fn ($p) => (int) $p->pk);

        $mine = DB::table('election_nomination')
            ->where('course_master_pk', $coursePk)
            ->where('nominee_student_pk', $studentPk)
            ->orderByDesc('submitted_at')
            ->get();

        $byMe = DB::table('election_nomination_request')
            ->where('course_master_pk', $coursePk)
            ->where('nominator_student_pk', $studentPk)
            ->orderByDesc('sent_at')
            ->get(['pk', 'election_post_pk', 'nominee_student_pk', 'status', 'sent_at', 'responded_at', 'election_nomination_pk']);

        $forMe = DB::table('election_nomination_request')
            ->where('course_master_pk', $coursePk)
            ->where('nominee_student_pk', $studentPk)
            ->orderByRaw("CASE WHEN status = 'PENDING' THEN 0 ELSE 1 END")
            ->orderByDesc('sent_at')
            ->get();

        $people = NominationService::students(array_merge(
            $byMe->pluck('nominee_student_pk')->all(),
            $forMe->pluck('nominator_student_pk')->all(),
            $mine->pluck('nominated_by_student_pk')->filter()->all(),
            [$studentPk]
        ));

        // A nominee who accepted and later withdrew: the nominator sees that, not "Submitted".
        $withdrawnAfterAccept = DB::table('election_nomination')
            ->whereIn('pk', $byMe->pluck('election_nomination_pk')->filter())
            ->where('status', 'WITHDRAWN')
            ->pluck('pk')->map(fn ($p) => (int) $p)->flip();

        $live         = $mine->where('status', 'SUBMITTED');
        $pendingForMe = $forMe->where('status', 'PENDING');

        $closeAt = $rule->nomination_close_at ? NominationService::at($rule->nomination_close_at) : null;
        $openAt  = $rule->nomination_open_at ? NominationService::at($rule->nomination_open_at) : null;

        return (object) [
            'coursePk'   => $coursePk,
            'courseName' => self::courseLabel($coursePk),
            'house'      => $membership,
            'me'         => $people->get($studentPk),
            'limit'      => $limit,
            'state'      => $state,
            'open'       => $state === NominationService::STATE_OPEN,
            'openAt'     => $openAt,
            'closeAt'    => $closeAt,
            'closesIn'   => $state === NominationService::STATE_OPEN ? self::closesIn($closeAt) : null,
            'used'       => $live->count(),
            'usedPosts'  => $live->map(fn ($n) => optional($posts->get((int) $n->election_post_pk))->title . ($n->source === 'SELF' ? ' (self)' : ''))->values(),

            'posts' => $posts->map(function ($p) use ($live, $pendingForMe) {
                $held = $live->firstWhere('election_post_pk', $p->pk);

                return (object) [
                    'pk'         => (int) $p->pk,
                    'title'      => $p->title,
                    'seats'      => (int) $p->seats_per_house,
                    'nomination' => $held,
                    'status'     => $held ? 'Nominated · ' . self::sourceShort($held->source) : null,
                    'hasRequest' => $pendingForMe->contains('election_post_pk', $p->pk),
                ];
            })->values(),

            'mine' => $mine->map(fn ($n) => (object) [
                'pk'        => (int) $n->pk,
                'post'      => optional($posts->get((int) $n->election_post_pk))->title,
                'how'       => match ($n->source) {
                    'SELF'   => 'Self-nomination',
                    'PEER'   => 'Nominated by ' . self::nameCode($people->get((int) $n->nominated_by_student_pk)) . ' – accepted by you',
                    default  => 'Nominated by your DN/ADN',
                },
                'submitted' => $n->submitted_at,
                'status'    => $n->status === 'SUBMITTED' ? 'Submitted' : 'Withdrawn',
                'withdrawn' => $n->withdrawn_at,
                'canWithdraw' => $n->status === 'SUBMITTED' && $n->source !== 'DN_ADN',
            ])->values(),

            'byMe' => $byMe->map(function ($q) use ($posts, $people, $withdrawnAfterAccept) {
                $label = self::NOMINATOR_STATUS[$q->status] ?? $q->status;
                if ($q->status === 'ACCEPTED' && $withdrawnAfterAccept->has((int) $q->election_nomination_pk)) {
                    $label = 'Accepted · Withdrawn by the OT';
                }

                return (object) [
                    'pk'       => (int) $q->pk,
                    'postPk'   => (int) $q->election_post_pk,
                    'post'     => optional($posts->get((int) $q->election_post_pk))->title,
                    'nominee'  => $people->get((int) $q->nominee_student_pk),
                    'sent'     => $q->sent_at,
                    'status'   => $q->status,
                    'label'    => $label,
                    'responded'=> $q->responded_at,
                ];
            })->values(),

            'forMe' => $forMe->map(fn ($q) => (object) [
                'pk'        => (int) $q->pk,
                'post'      => optional($posts->get((int) $q->election_post_pk))->title,
                'nominator' => $people->get((int) $q->nominator_student_pk),
                'message'   => $q->message,
                'sent'      => $q->sent_at,
                'status'    => $q->status,
                'responded' => $q->responded_at,
                'reason'    => $q->decline_reason_code ? (NominationService::DECLINE_REASONS[$q->decline_reason_code] ?? null) : null,
                'comment'   => $q->decline_comment,
            ])->values(),

            'pendingForMe' => $pendingForMe->count(),
            'byMeSummary'  => self::byMeSummary($byMe),
        ];
    }

    /**
     * The House's OTs for the "Nominate an OT" dialog: everyone but the nominator,
     * with why they can't be chosen for this post (BR-D5), if they can't.
     *
     * @return Collection<int, object>
     */
    public static function candidates(int $studentPk, object $membership, int $postPk, int $limit): Collection
    {
        $members = NominationService::houseMembers($membership->house_group_pk)->except($studentPk);
        $pks     = $members->keys()->all();
        $counts  = NominationService::liveCounts($membership->course_master_pk, $pks);
        $reasons = NominationService::ineligibleReasons($membership->course_master_pk, $postPk, $pks, $studentPk, $limit);

        return $members->map(function ($s) use ($counts, $reasons, $limit) {
            $person = NominationService::person($s);
            $has    = $counts[$person->pk] ?? 0;

            return (object) [
                'id'       => $person->pk,
                'name'     => $person->name,
                'code'     => $person->code,
                'photo'    => $person->photo,
                'has'      => $has,
                'limit'    => $limit,
                'reason'   => $reasons[$person->pk] ?? null,
            ];
        })->values();
    }

    /**
     * Admin House Nominations (D-12): submitted nominations per post for one House,
     * with source (Q-1), and every request of that House. Decline reasons only when
     * $withReasons (the Super Admin, BR-D9).
     */
    public static function forHouse(int $coursePk, int $housePk, bool $withReasons): object
    {
        NominationNotifier::requestsExpired(NominationService::expireDue($coursePk));

        $posts = ElectionSetupService::posts($coursePk);

        $nominations = DB::table('election_nomination')
            ->where('course_master_pk', $coursePk)
            ->where('house_group_pk', $housePk)
            ->orderBy('submitted_at')
            ->get();

        $requests = DB::table('election_nomination_request')
            ->where('course_master_pk', $coursePk)
            ->where('house_group_pk', $housePk)
            ->orderByDesc('sent_at')
            ->get();

        $people = NominationService::students(array_merge(
            $nominations->pluck('nominee_student_pk')->all(),
            $nominations->pluck('nominated_by_student_pk')->filter()->all(),
            $requests->pluck('nominee_student_pk')->all(),
            $requests->pluck('nominator_student_pk')->all(),
        ));

        $employees = DB::table('employee_master')
            ->whereIn('pk', $nominations->pluck('nominated_by_employee_pk')->filter()->unique())
            ->get(['pk', 'first_name', 'middle_name', 'last_name'])
            ->keyBy(fn ($e) => (int) $e->pk)
            ->map(fn ($e) => NominationService::fullName($e));

        $postTitles = $posts->pluck('title', 'pk');
        $rule       = ElectionSetupService::rule($coursePk);
        $live       = $nominations->where('status', 'SUBMITTED');

        return (object) [
            'posts' => $posts->map(function ($p) use ($nominations, $people, $employees, $rule, $live, $postTitles) {
                $rows    = $nominations->where('election_post_pk', $p->pk);
                $genders = $rows->where('status', 'SUBMITTED')
                    ->map(fn ($n) => $people->get((int) $n->nominee_student_pk)->gender ?? '');
                $min     = $rule ? DrawService::stage1Minimum($rule, $p) : null;
                $women   = $genders->filter(fn ($g) => $g === 'F')->count();
                $men     = $genders->filter(fn ($g) => $g === 'M')->count();

                return (object) [
                    'pk'        => (int) $p->pk,
                    'title'     => $p->title,
                    'seats'     => (int) $p->seats_per_house,
                    'submitted' => $genders->count(),
                    'women'     => $women,
                    'men'       => $men,
                    // Stage 1 cannot meet the gender rule with these nominees (decision D-2).
                    'genderShort' => $min !== null && ($women < $min || $men < $min),
                    'min'       => $min,
                    'rows'      => $rows->map(fn ($n) => (object) [
                        'pk'      => (int) $n->pk,
                        'nominee' => $people->get((int) $n->nominee_student_pk),
                        'alsoFor' => $n->status === 'SUBMITTED'
                            ? $live->where('nominee_student_pk', $n->nominee_student_pk)
                                ->where('election_post_pk', '!=', $p->pk)
                                ->map(fn ($o) => $postTitles[$o->election_post_pk] ?? '')->values()->all()
                            : [],
                        'source'  => self::sourceLong($n, $people, $employees),
                        'sourceCode' => $n->source,
                        'submitted' => $n->submitted_at,
                        'status'  => $n->status,
                        'withdrawn' => $n->withdrawn_at,
                    ])->values(),
                ];
            })->values(),

            'requests' => $requests->map(fn ($q) => (object) [
                'pk'        => (int) $q->pk,
                'post'      => $postTitles[$q->election_post_pk] ?? '',
                'nominator' => $people->get((int) $q->nominator_student_pk),
                'nominee'   => $people->get((int) $q->nominee_student_pk),
                'sent'      => $q->sent_at,
                'status'    => $q->status,
                'responded' => $q->responded_at,
                'reason'    => $withReasons && $q->decline_reason_code
                    ? (NominationService::DECLINE_REASONS[$q->decline_reason_code] ?? $q->decline_reason_code)
                    : null,
                'comment'   => $withReasons ? $q->decline_comment : null,
            ])->values(),
        ];
    }

    // ------------------------------------------------------------------ helpers

    public static function courseLabel(int $coursePk): string
    {
        $c = DB::table('course_master')->where('pk', $coursePk)->first(['course_name', 'couse_short_name']);

        return $c ? (string) ($c->couse_short_name ?: $c->course_name) : '';
    }

    private static function sourceShort(string $source): string
    {
        return match ($source) {
            'SELF'  => 'Self',
            'PEER'  => 'Accepted',
            default => 'DN/ADN',
        };
    }

    /** BR-D10: "Nominated by OT <name>, accepted on <date>". */
    private static function sourceLong(object $n, Collection $people, Collection $employees): string
    {
        return match ($n->source) {
            'SELF'  => 'Self',
            'PEER'  => 'Nominated by OT ' . self::nameCode($people->get((int) $n->nominated_by_student_pk))
                . ', accepted on ' . NominationService::at($n->consent_at ?? $n->submitted_at)->format('d/m/Y'),
            default => 'DN/ADN: ' . ($employees[(int) $n->nominated_by_employee_pk] ?? 'staff'),
        };
    }

    private static function nameCode(?object $person): string
    {
        if (! $person) {
            return 'an OT';
        }

        return $person->name . ($person->code !== '' ? " ({$person->code})" : '');
    }

    private static function closesIn($closeAt): ?string
    {
        if (! $closeAt) {
            return null;
        }

        $minutes = max(0, NominationService::now()->diffInMinutes($closeAt, false));
        $days    = intdiv($minutes, 1440);
        $hours   = intdiv($minutes % 1440, 60);
        $mins    = $minutes % 60;

        if ($days > 0) {
            return "{$days} day" . ($days > 1 ? 's' : '') . ($hours ? " {$hours} hr" . ($hours > 1 ? 's' : '') : '');
        }

        return $hours > 0 ? "{$hours} hr" . ($hours > 1 ? 's' : '') . ($mins ? " {$mins} min" : '') : "{$mins} min";
    }

    private static function byMeSummary(Collection $byMe): string
    {
        $parts = [];
        foreach (['PENDING' => 'waiting for consent', 'ACCEPTED' => 'accepted', 'DECLINED' => 'declined', 'EXPIRED' => 'expired'] as $status => $text) {
            $n = $byMe->where('status', $status)->count();
            if ($n) {
                $parts[] = "{$n} {$text}";
            }
        }

        return $parts ? implode(' · ', $parts) : '—';
    }
}
