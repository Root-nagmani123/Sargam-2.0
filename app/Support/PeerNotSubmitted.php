<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who still has to submit, across every peer evaluation open right now.
 *
 * The Not Submitted OTs tiles, tabs, grid, exports and reminders all read
 * members() and narrow it with filter(), so a count can never disagree with the
 * rows under it and a reminder can never reach somebody the page does not list.
 */
final class PeerNotSubmitted
{
    public const SUBMITTED = 'submitted';
    public const STARTED = 'started';
    public const NOT_STARTED = 'not_started';

    public const LABELS = [
        self::NOT_STARTED => 'Not started',
        self::STARTED => 'Started – draft saved',
    ];

    /**
     * One row per OT per open group, submitted ones included.
     *
     * shortcut: every open group is read into PHP. Fine for the few batches that
     * run at once; move the status into SQL if thousands of OTs are ever open together.
     *
     * @return Collection<int, object>
     */
    public static function members(): Collection
    {
        $groups = self::openGroups();

        if ($groups->isEmpty()) {
            return collect();
        }

        $members = DB::table('peer_group_members')
            ->leftJoin('user_credentials', function ($join) {
                $join->whereRaw(PeerGroupSource::EVALUATOR_JOIN)
                    ->where('peer_group_members.user_id', '<>', '');
            })
            ->leftJoin('student_master', 'student_master.pk', '=', 'peer_group_members.member_pk')
            ->whereIn('peer_group_members.group_id', $groups->keys())
            ->orderBy('peer_group_members.group_id')
            ->orderBy('peer_group_members.id')
            ->get([
                'peer_group_members.id',
                'peer_group_members.group_id',
                'peer_group_members.member_pk',
                'peer_group_members.ot_code',
                DB::raw('COALESCE(NULLIF(TRIM(student_master.display_name), ""), peer_group_members.user_name, "Unnamed") as name'),
                DB::raw('COALESCE(NULLIF(TRIM(student_master.email), ""), user_credentials.email_id) as email'),
                DB::raw('COALESCE(NULLIF(TRIM(student_master.contact_no), ""), user_credentials.mobile_no) as mobile'),
                'user_credentials.pk as login_pk',
                'user_credentials.last_login',
            ])
            ->unique('id');

        $key = fn ($groupId, $loginPk) => $groupId . '|' . $loginPk;

        $submitted = DB::table('peer_scores')
            ->whereIn('group_id', $groups->keys())
            ->distinct()
            ->get(['group_id', 'evaluator_id'])
            ->keyBy(fn ($row) => $key($row->group_id, $row->evaluator_id));

        $drafts = DB::table('peer_evaluation_drafts')
            ->whereIn('group_id', $groups->keys())
            ->get(['group_id', 'evaluator_id', 'payload', 'updated_at'])
            ->keyBy(fn ($row) => $key($row->group_id, $row->evaluator_id));

        $sizes = $members->countBy('group_id');

        return $members
            // Alone in the group: nobody to rate, so nothing is missing.
            ->filter(fn ($member) => $sizes[$member->group_id] > 1)
            ->map(function ($member) use ($groups, $submitted, $drafts, $sizes, $key) {
                $group = $groups[$member->group_id];
                $mine = $key($member->group_id, $member->login_pk);
                $draft = $member->login_pk ? $drafts->get($mine) : null;
                $peers = $sizes[$member->group_id] - 1;
                $rated = $draft
                    ? min($peers, PeerEvaluationForm::ratedInDraft(json_decode($draft->payload, true)['scores'] ?? []))
                    : 0;
                $activity = $draft->updated_at ?? $member->last_login;

                return (object) [
                    'id' => (int) $member->id,
                    'group_id' => (int) $member->group_id,
                    'event_id' => (int) $group->event_id,
                    'course_id' => (int) $group->course_id,
                    'member_pk' => (int) $member->member_pk,
                    'name' => $member->name,
                    'ot_code' => $member->ot_code ?: '-',
                    'course_name' => $group->course_name ?: '-',
                    'event_name' => $group->event_name ?: '-',
                    'group_name' => $group->group_name,
                    'start_date' => $group->start_date,
                    'end_date' => $group->end_date,
                    'peers' => $peers,
                    'rated' => $rated,
                    'pending' => $peers - $rated,
                    'status' => match (true) {
                        $member->login_pk && $submitted->has($mine) => self::SUBMITTED,
                        $draft !== null => self::STARTED,
                        default => self::NOT_STARTED,
                    },
                    'activity' => match (true) {
                        filled($activity) => Carbon::parse($activity)->format('d/m/Y h:i A'),
                        (bool) $member->login_pk => 'Not logged in',
                        default => 'No login linked',
                    },
                    'activity_at' => (string) $activity,
                    'email' => trim((string) $member->email),
                    'mobile' => trim((string) $member->mobile),
                ];
            })
            ->values();
    }

    /**
     * @param  array{course?: mixed, event?: mixed, group?: mixed, status?: mixed}  $filters
     */
    public static function filter(Collection $members, array $filters): Collection
    {
        foreach (['course' => 'course_id', 'event' => 'event_id', 'group' => 'group_id'] as $name => $column) {
            if (filled($filters[$name] ?? null)) {
                $members = $members->where($column, (int) $filters[$name]);
            }
        }

        return $members->values();
    }

    /** Those who have not submitted; $status narrows to one of LABELS. */
    public static function pending(Collection $members, ?string $status = null): Collection
    {
        return $members
            ->where('status', '<>', self::SUBMITTED)
            ->when(isset(self::LABELS[$status]), fn ($rows) => $rows->where('status', $status))
            ->values();
    }

    /** The grid's search box, shared with the exports. */
    public static function search(Collection $rows, string $term): Collection
    {
        $term = mb_strtolower(trim($term));

        return $term === '' ? $rows : $rows->filter(fn ($row) => str_contains(
            mb_strtolower(implode("\n", [$row->name, $row->ot_code, $row->course_name, $row->event_name, $row->group_name])),
            $term
        ))->values();
    }

    /** Groups an OT could submit right now, in the courses this admin may see. */
    private static function openGroups(): Collection
    {
        $today = now()->toDateString();
        $allowed = get_Role_by_course();

        return DB::table('peer_groups')
            ->leftJoin('peer_events', 'peer_events.id', '=', 'peer_groups.event_id')
            ->leftJoin('course_master', 'course_master.pk', '=', 'peer_groups.course_id')
            ->where('peer_groups.is_active', 1)
            ->where('peer_groups.is_form_active', 1)
            // Only to skip finished events cheaply; closedReason() is the rule.
            ->where(fn ($q) => $q->whereNull('peer_events.end_date')->orWhere('peer_events.end_date', '>=', $today))
            // [] means "no restriction" here, never "nothing".
            ->when(! empty($allowed), fn ($q) => $q->whereIn('peer_groups.course_id', $allowed))
            ->get([
                'peer_groups.*',
                'peer_events.event_name',
                'peer_events.start_date',
                'peer_events.end_date',
                'course_master.course_name',
            ])
            ->filter(fn ($group) => PeerEvaluationForm::closedReason($group) === null)
            ->keyBy('id');
    }
}
