<?php

namespace App\Services\ClubSociety;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The nominations OTs make on the OT panel (election_nomination), in the row shapes
 * of the Nomination Drive and Election Drive View screens (QA sheet 11, 15).
 *
 * Those screens read the legacy `nomination` table, which nothing writes to; every
 * nomination an OT makes goes through the OT panel, per course. So a drive shows the
 * OT panel nominations of its course, beside any legacy rows.
 *
 * "Society" is the body the post fills: the society a representative post feeds, or
 * the OT's House for a post that fills the House (Steward).
 */
class OtNominationRows
{
    /**
     * @param  array{club_society_master_pk?: mixed, status?: mixed, from?: mixed, to?: mixed}  $filters
     *         status uses the drive screens' words: accepted (a submitted nomination) or withdrawn;
     *         pending matches nothing here, since a pending request is not yet a nomination.
     * @return Collection<int, object>
     */
    public static function forCourse(int $coursePk, array $filters = []): Collection
    {
        // No election tables yet (a database the election migrations have not reached).
        if ($coursePk <= 0 || ! Schema::hasTable('election_nomination')) {
            return collect();
        }

        $status = (string) ($filters['status'] ?? '');
        if ($status === 'pending') {
            return collect();
        }

        $query = DB::table('election_nomination as n')
            ->join('election_post as p', 'p.pk', '=', 'n.election_post_pk')
            ->leftJoin('election_body as b', 'b.pk', '=', 'p.feeds_body_pk')
            ->leftJoin('group_type_master_course_master_map as h', 'h.pk', '=', 'n.house_group_pk')
            ->leftJoin('student_master as st', 'st.pk', '=', 'n.nominee_student_pk')
            ->where('n.course_master_pk', $coursePk)
            ->when($status === 'accepted', fn ($q) => $q->where('n.status', 'SUBMITTED'))
            ->when($status === 'withdrawn', fn ($q) => $q->where('n.status', 'WITHDRAWN'))
            ->when(filled($filters['club_society_master_pk'] ?? null), fn ($q) => $q->where('b.club_society_master_pk', $filters['club_society_master_pk']))
            ->when(filled($filters['from'] ?? null), fn ($q) => $q->whereDate('n.submitted_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($q) => $q->whereDate('n.submitted_at', '<=', $filters['to']))
            ->orderBy('p.display_order')->orderBy('p.pk')->orderBy('h.group_name')->orderBy('n.submitted_at')
            ->get([
                'n.pk', 'n.nominee_student_pk', 'n.source', 'n.status', 'n.submitted_at',
                'n.nominated_by_student_pk', 'n.nominated_by_employee_pk',
                'p.pk as post_pk', 'p.title as post_title',
                'b.name as body_name', 'h.group_name as house_name',
                'st.first_name', 'st.middle_name', 'st.last_name', 'st.generated_OT_code', 'st.photo_path',
            ]);

        $nominators = DB::table('student_master')
            ->whereIn('pk', $query->pluck('nominated_by_student_pk')->filter()->unique())
            ->get(['pk', 'first_name', 'middle_name', 'last_name'])
            ->keyBy(fn ($s) => (int) $s->pk);
        $staff = DB::table('employee_master')
            ->whereIn('pk', $query->pluck('nominated_by_employee_pk')->filter()->unique())
            ->get(['pk', 'first_name', 'middle_name', 'last_name'])
            ->keyBy(fn ($e) => (int) $e->pk);

        return $query->map(function ($n) use ($nominators, $staff) {
            $by = match ($n->source) {
                'SELF'  => 'Self',
                'PEER'  => isset($nominators[(int) $n->nominated_by_student_pk])
                    ? NominationService::fullName($nominators[(int) $n->nominated_by_student_pk]) : 'An OT',
                default => 'DN/ADN' . (isset($staff[(int) $n->nominated_by_employee_pk])
                    ? ': ' . NominationService::fullName($staff[(int) $n->nominated_by_employee_pk]) : ''),
            };

            return (object) [
                'source'             => 'ot',
                'pk'                 => (int) $n->pk,
                'post_pk'            => (int) $n->post_pk,
                'post_name'          => (string) $n->post_title,
                'club_society_name'  => (string) ($n->body_name ?: ($n->house_name ?: '-')),
                'house_name'         => (string) ($n->house_name ?? ''),
                'nominee_student_pk' => (int) $n->nominee_student_pk,
                'nominee_name'       => NominationService::fullName($n),
                'ot_code'            => (string) ($n->generated_OT_code ?? ''),
                'photo_path'         => $n->photo_path,
                'nominated_by'       => [$by],
                'nominated_by_count' => 1,
                'status'             => $n->status === 'WITHDRAWN' ? 'withdrawn' : 'submitted',
                'submitted_at'       => $n->submitted_at,
            ];
        })->values();
    }
}
