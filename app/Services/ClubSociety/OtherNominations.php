<?php

namespace App\Services\ClubSociety;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * OT panel -> Club/ Society -> Other Nominations (BRD v1.2 Feature K, K-10 to K-14, Figma ON):
 * who else in the OT's own House is nominated for each post, so the OT can decide whether to
 * nominate.
 *
 *  - Own House only, for the course the Nominations screen opens on (the open drive, else
 *    the last one; Q-13: still readable after the close).
 *  - Submitted nominations only (K-13): self, accepted OT nominations and DN/ADN. Pending
 *    consent, declined, withdrawn and expired requests are not election_nomination rows
 *    in SUBMITTED status, so they never appear.
 *  - Read-only, and no draw result: the result belongs to the House meeting.
 */
class OtherNominations
{
    public const SOURCES = ['SELF' => 'Self', 'PEER' => 'By OT', 'DN_ADN' => 'DN/ADN'];

    /**
     * @param  array{post?:?int, source?:?string, from?:?Carbon, to?:?Carbon, q?:string}  $f
     */
    public static function forHouse(int $coursePk, int $housePk, array $f = []): object
    {
        $rule  = ElectionSetupService::rule($coursePk);
        $posts = ElectionSetupService::posts($coursePk)->values();
        $steward = DrawService::stewardPost($coursePk);

        $all = DB::table('election_nomination')
            ->where('course_master_pk', $coursePk)
            ->where('house_group_pk', $housePk)
            ->where('status', 'SUBMITTED')
            ->orderBy('submitted_at')->orderBy('pk')
            ->get(['pk', 'election_post_pk', 'nominee_student_pk', 'source', 'submitted_at']);
        $people = NominationService::students($all->pluck('nominee_student_pk')->unique()->values()->all());
        $titles = $posts->mapWithKeys(fn ($p) => [(int) $p->pk => (string) $p->title]);

        $term = mb_strtolower(trim((string) ($f['q'] ?? '')));
        $rows = $all->map(function ($n) use ($people, $titles, $all) {
            $p = $people[(int) $n->nominee_student_pk] ?? null;

            return (object) [
                'pk'      => (int) $n->pk,
                'post'    => (int) $n->election_post_pk,
                'student' => (int) $n->nominee_student_pk,
                'name'    => $p->name ?? '—',
                'initials' => self::initials($p->name ?? ''),
                'code'    => $p->code ?? '',
                'gender'  => ['F' => 'Female', 'M' => 'Male'][$p->gender ?? ''] ?? '—',
                'genderCode' => $p->gender ?? '',
                'also'    => $all->where('nominee_student_pk', $n->nominee_student_pk)->where('pk', '!=', $n->pk)
                    ->map(fn ($o) => $titles[(int) $o->election_post_pk] ?? '')->filter()->implode(', '),
                'on'      => $n->submitted_at ? NominationService::at($n->submitted_at) : null,
                'source'  => (string) $n->source,
                'sourceLabel' => self::SOURCES[$n->source] ?? 'Self',
            ];
        })->filter(fn ($r) => (empty($f['source']) || $r->source === $f['source'])
            && (empty($f['from']) || ($r->on && $r->on->gte($f['from']->copy()->startOfDay())))
            && (empty($f['to']) || ($r->on && $r->on->lte($f['to']->copy()->endOfDay())))
            && ($term === '' || str_contains(mb_strtolower($r->name), $term) || str_contains(mb_strtolower($r->code), $term)));

        $groups = $posts->filter(fn ($p) => empty($f['post']) || (int) $p->pk === $f['post'])->map(function ($p) use ($rows, $steward, $coursePk, $housePk) {
            $mine = $rows->where('post', (int) $p->pk)->values();

            return (object) [
                'pk'    => (int) $p->pk,
                'title' => (string) $p->title,
                'seats' => (int) $p->seats_per_house,
                'note'  => $steward && (int) $steward->pk === (int) $p->pk
                    ? DrawService::chiefTitle($coursePk, $housePk) . ' is chosen later from the ' . (int) $p->seats_per_house . ' selected ' . $p->title . 's'
                    : null,
                'count' => $mine->count(),
                'women' => $mine->where('genderCode', 'F')->count(),
                'men'   => $mine->where('genderCode', 'M')->count(),
                'rows'  => $mine,
            ];
        })->values();

        return (object) [
            'posts'  => $posts->map(fn ($p) => (object) ['pk' => (int) $p->pk, 'title' => (string) $p->title])->values(),
            'groups' => $groups,
            'total'  => $rows->count(),
            'openAt' => $rule && $rule->nomination_open_at ? NominationService::at($rule->nomination_open_at) : null,
            'closeAt' => $rule && $rule->nomination_close_at ? NominationService::at($rule->nomination_close_at) : null,
            'state'  => NominationService::windowState($rule),
        ];
    }

    private static function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $first = $parts[0] ?? '';
        $last  = count($parts) > 1 ? end($parts) : '';

        return mb_strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1));
    }
}
