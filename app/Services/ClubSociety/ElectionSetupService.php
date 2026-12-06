<?php

namespace App\Services\ClubSociety;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Club/ Society Election, Phase 0: a course's bodies, positions, nomination posts
 * and rules (BRD v1.0 section 4, CFG-01..03; Figma "Election Rules" R1).
 *
 * Every write to election_rule / election_body / election_responsibility /
 * election_post / staff DRAFT rows of office_bearer_assignment goes through here,
 * so the screen, the tests and later phases share one set of rules.
 *
 * Seat arithmetic (checked on every save):
 *  - a House's members are the OTs selected for the posts that feed "their own
 *    House" (Steward, 10 by default); its OT positions (Chief Steward 1 + Steward 9)
 *    must add up to that;
 *  - a society's members are seats_per_house x number of Houses for every post
 *    feeding it (Mess Representative 2 x 4 = 8 for the Officers' Mess); its OT
 *    positions, which are its roles and Number of Post in Club/ Society Role
 *    Programme Mapping (syncSocieties), must add up to that.
 */
class ElectionSetupService
{
    public const SHORTFALL_MODES   = ['DN_ADN', 'VACANT'];
    public const TWO_POST_MODES    = ['OT_CHOOSES', 'HIGHER_RANK'];
    public const CARRY_MODES       = ['ASK', 'COPY', 'NEW_DRIVE'];
    public const GENDER_SCOPES     = ['STAGE1', 'STAGE2', 'NONE'];
    public const GENDER_DIVISORS   = [3 => 'One-third (33%)', 4 => 'One-quarter (25%)', 2 => 'One-half (50%)'];

    /** Staff positions of a body, in order. The Officers' Mess has no clerk (BRD section 4). */
    private const STAFF_WITH_CLERK    = ["Director's Nominee", "Director's Associate Nominee", 'Accountant-cum-clerk'];
    private const STAFF_WITHOUT_CLERK = ["Director's Nominee", "Director's Associate Nominee"];

    /** BRD section 4 display order of the Houses; any other House follows, by group pk. */
    private const HOUSE_ORDER = ['stok kangri', 'nanda devi', 'namcha barwa', 'kangchenjunga'];

    /**
     * The societies of the 100th FC order, in display order. A course's societies and
     * their positions come from the mappings (mappedSocieties); these names only set
     * the order in which known societies are listed.
     */
    private const DEFAULT_SOCIETIES = ["Officers' Mess", 'Society for Social Service', 'House Journal Society', 'Alumni Association'];

    /** House OT positions: the Chief Steward is drawn from the Stewards (Figma 09). */
    private const HOUSE_POSITIONS = ['Chief Steward' => 1, 'Steward' => 9];

    /**
     * Default nomination posts (Figma R1 card 1), in display order:
     * title => [seats per House, society it feeds or null for the own House, gender scope].
     * Gender scopes follow the Figma assumptions; the Mess has none (decision D-5 default).
     */
    private const DEFAULT_POSTS = [
        'Steward'                                   => [10, null, 'STAGE1'],
        'Mess Representative'                       => [2, "Officers' Mess", 'NONE'],
        'House Journal Society Representative'      => [1, 'House Journal Society', 'STAGE2'],
        'Alumni Association Representative'         => [1, 'Alumni Association', 'STAGE2'],
        'Society for Social Service Representative' => [2, 'Society for Social Service', 'STAGE1'],
    ];

    // ------------------------------------------------------------------ reads

    public static function rule(int $coursePk): ?object
    {
        return DB::table('election_rule')->where('course_master_pk', $coursePk)->first();
    }

    /** The course's House Groups (Course Group Mapping, a group type whose name contains "house"). */
    public static function houseGroups(int $coursePk): Collection
    {
        return DB::table('group_type_master_course_master_map as g')
            ->join('course_group_type_master as t', 't.pk', '=', 'g.type_name')
            ->where('g.course_name', $coursePk)
            ->where('g.active_inactive', 1)
            ->whereRaw('LOWER(t.type_name) LIKE ?', ['%house%'])
            ->orderBy('g.pk')
            ->get(['g.pk', 'g.group_name']);
    }

    public static function bodies(int $coursePk): Collection
    {
        return DB::table('election_body')
            ->where('course_master_pk', $coursePk)
            ->orderBy('display_order')
            ->orderBy('pk')
            ->get();
    }

    /** Responsibilities of a course, grouped by body pk, each group in rank order. */
    public static function responsibilities(int $coursePk): Collection
    {
        return DB::table('election_responsibility as r')
            ->join('election_body as b', 'b.pk', '=', 'r.election_body_pk')
            ->where('b.course_master_pk', $coursePk)
            ->orderBy('b.display_order')
            ->orderBy('r.rank_order')
            ->orderBy('r.pk')
            ->get(['r.*'])
            ->groupBy('election_body_pk');
    }

    public static function posts(int $coursePk): Collection
    {
        return DB::table('election_post')
            ->where('course_master_pk', $coursePk)
            ->orderBy('display_order')
            ->orderBy('pk')
            ->get();
    }

    /** Current DRAFT staff appointments of the course, keyed by responsibility pk. */
    public static function staffDrafts(int $coursePk): Collection
    {
        return DB::table('office_bearer_assignment')
            ->where('course_master_pk', $coursePk)
            ->where('person_type', 'STAFF')
            ->where('status', 'DRAFT')
            ->get()
            ->keyBy('election_responsibility_pk');
    }

    /**
     * Rules lock when nominations open (Figma R1: "lock automatically when
     * nominations open"), judged on server time in IST (NF-03). Card 7 stays editable.
     */
    public static function isLocked(?object $rule): bool
    {
        return $rule !== null
            && $rule->nomination_open_at !== null
            && now()->greaterThanOrEqualTo(\Illuminate\Support\Carbon::parse($rule->nomination_open_at));
    }

    /** Once an order is published the staff list changes only through Feature B. */
    public static function hasPublishedOfficeBearers(int $coursePk): bool
    {
        return DB::table('office_bearer_assignment')
            ->where('course_master_pk', $coursePk)
            ->whereIn('status', ['ACTIVE', 'ENDED', 'VACANT'])
            ->exists();
    }

    /**
     * Members of each body: how many OTs the draw puts into it.
     *
     * @return array<int, int> body pk => members
     */
    public static function membersByBody(int $coursePk): array
    {
        $bodies     = self::bodies($coursePk);
        $houseCount = $bodies->where('kind', 'HOUSE')->count();
        $posts      = self::posts($coursePk);

        $ownHouse = (int) $posts->whereNull('feeds_body_pk')->sum('seats_per_house');

        $members = [];
        foreach ($bodies as $body) {
            $members[$body->pk] = $body->kind === 'HOUSE'
                ? $ownHouse
                : (int) $posts->where('feeds_body_pk', $body->pk)->sum('seats_per_house') * $houseCount;
        }

        return $members;
    }

    /**
     * Seat problems that block saving: a body whose OT positions do not add up to
     * its members, a society nobody feeds, a House with no members.
     *
     * @return array<string, string> field key => message
     */
    public static function seatProblems(int $coursePk): array
    {
        $members  = self::membersByBody($coursePk);
        $resps    = self::responsibilities($coursePk);
        $problems = [];

        foreach (self::bodies($coursePk) as $body) {
            $positions = (int) collect($resps->get($body->pk, []))->where('person_type', 'OT')->sum('seats');
            $need      = $members[$body->pk] ?? 0;

            if ($body->kind === 'SOCIETY' && $positions === 0) {
                $problems["body.{$body->pk}"] = "{$body->name} has no roles for this course. Map its roles in Club/ Society Role Programme Mapping.";
                continue;
            }

            if ($need === 0) {
                $problems["body.{$body->pk}"] = $body->kind === 'HOUSE'
                    ? 'No nomination post fills the Houses. Add a post that feeds "Own House".'
                    : "No nomination post feeds {$body->name}.";
                continue;
            }

            if ($positions !== $need) {
                $problems["body.{$body->pk}"] = $body->kind === 'HOUSE'
                    ? "{$body->name}: positions add up to {$positions}, but {$need} members are selected. Make them equal."
                    : "{$body->name}: its roles in Club/ Society Role Programme Mapping add up to {$positions} posts, but {$need} members are selected "
                        . '(seats per house × Houses, card 1). Change the seats in card 1 or the Number of Post in the mapping.';
            }
        }

        return $problems;
    }

    /**
     * Entries the appointment order will carry: 64 OT and 23 staff for the
     * default set-up with 4 Houses (BRD section 4).
     *
     * @return array{ot: int, staff: int, houses: int, bodies: int}
     */
    public static function totals(int $coursePk): array
    {
        $bodies = self::bodies($coursePk);
        $rows   = self::responsibilities($coursePk)->flatten(1);

        return [
            'ot'     => (int) $rows->where('person_type', 'OT')->sum('seats'),
            'staff'  => (int) $rows->where('person_type', 'STAFF')->sum('seats'),
            'houses' => $bodies->where('kind', 'HOUSE')->count(),
            'bodies' => $bodies->count(),
        ];
    }

    /**
     * The course's societies as Club/ Society Programme Mapping and Role Programme
     * Mapping define them (QA sheet 17, 18): every active club mapped to the course,
     * with its active roles mapped to that course and club and their Number of Post.
     * Known societies come in the BRD order, then the rest by mapping.
     *
     * @return Collection<int, object{club: int, name: string, positions: array<string, int>}> keyed by club pk
     */
    public static function mappedSocieties(int $coursePk): Collection
    {
        if (! Schema::hasTable('club_society_programme_mapping') || ! Schema::hasTable('club_society_master')) {
            return collect();
        }

        $clubs = DB::table('club_society_programme_mapping as pm')
            ->join('club_society_master as cs', 'cs.pk', '=', 'pm.club_society_master_pk')
            ->where('pm.course_master_pk', $coursePk)
            ->where('pm.active_inactive', 1)
            ->where('cs.active_inactive', 1)
            ->orderBy('pm.pk')
            ->get(['cs.pk', 'cs.club_society_name'])
            ->unique('pk');

        $roles = Schema::hasTable('club_society_role_programme_mapping') && Schema::hasTable('club_society_role_master')
            ? DB::table('club_society_role_programme_mapping as m')
                ->join('club_society_role_master as r', 'r.pk', '=', 'm.club_society_role_master_pk')
                ->where('m.course_master_pk', $coursePk)
                ->where('m.active_inactive', 1)
                ->where('r.active_inactive', 1)
                ->where('m.number_of_post', '>', 0)
                ->orderBy('m.pk')
                ->get(['m.club_society_master_pk', 'r.club_society_role_name', 'm.number_of_post'])
                ->groupBy('club_society_master_pk')
            : collect();

        $known = array_map([self::class, 'norm'], self::DEFAULT_SOCIETIES);

        return $clubs
            ->sortBy(function ($c) use ($known) {
                $at = array_search(self::norm($c->club_society_name), $known, true);

                return sprintf('%02d-%012d', $at === false ? 99 : $at, $c->pk);
            })
            ->mapWithKeys(function ($c) use ($roles) {
                $positions = [];
                foreach ($roles->get($c->pk, []) as $r) {
                    $title = trim((string) $r->club_society_role_name);
                    $positions[$title] = ($positions[$title] ?? 0) + (int) $r->number_of_post;
                }

                return [(int) $c->pk => (object) [
                    'club'      => (int) $c->pk,
                    'name'      => trim((string) $c->club_society_name),
                    'positions' => $positions,
                ]];
            });
    }

    // ----------------------------------------------------------------- writes

    /**
     * Make the course's societies match the mappings (QA sheet 17, 18): a society
     * body for each mapped club, its OT positions the mapped roles, and a post
     * feeding it ("<society> Representative", seats = positions / Houses) if none
     * does. A society no longer mapped is removed with the posts feeding it.
     *
     * Runs only while the rules are unlocked: once nominations open, the set-up the
     * nominations and draws were made against is kept as it is.
     */
    public static function syncSocieties(int $coursePk): void
    {
        $rule = self::rule($coursePk);
        if (! $rule || self::isLocked($rule)) {
            return;
        }

        $mapped = self::mappedSocieties($coursePk);

        DB::transaction(function () use ($coursePk, $mapped) {
            $bodies     = self::bodies($coursePk);
            $houseCount = max(1, $bodies->where('kind', 'HOUSE')->count());
            $byName     = $mapped->mapWithKeys(fn ($m) => [self::norm($m->name) => $m->club]);

            // Match the existing society bodies to mapped clubs; drop the rest.
            $linked = [];
            foreach ($bodies->where('kind', 'SOCIETY') as $body) {
                $club = (int) ($body->club_society_master_pk ?: ($byName[self::norm($body->name)] ?? 0));
                if ($club && $mapped->has($club) && ! isset($linked[$club])) {
                    $linked[$club] = (int) $body->pk;
                    continue;
                }
                self::deleteSociety($coursePk, (int) $body->pk);
            }

            $order     = (int) DB::table('election_body')->where('course_master_pk', $coursePk)->max('display_order');
            $postOrder = (int) DB::table('election_post')->where('course_master_pk', $coursePk)->max('display_order');
            $known     = array_keys(self::DEFAULT_POSTS);

            foreach ($mapped as $club => $m) {
                if (isset($linked[$club])) {
                    $bodyPk = $linked[$club];
                    DB::table('election_body')->where('pk', $bodyPk)->update(['name' => $m->name, 'club_society_master_pk' => $club]);
                } else {
                    $bodyPk = self::insertBody($coursePk, 'SOCIETY', $m->name, ++$order, null, $club);
                    $staff  = self::norm($m->name) === self::norm("Officers' Mess") ? self::STAFF_WITHOUT_CLERK : self::STAFF_WITH_CLERK;
                    self::insertResponsibilities($bodyPk, $staff, []);
                }

                self::syncPositions($bodyPk, $m->positions);

                if (DB::table('election_post')->where('feeds_body_pk', $bodyPk)->exists()) {
                    continue;
                }
                // A known society keeps its post's name from the defaults ("Mess Representative").
                $default = collect(self::DEFAULT_POSTS)->search(fn ($p) => $p[1] !== null && self::norm($p[1]) === self::norm($m->name));
                $title   = $default !== false ? $default : mb_substr($m->name . ' Representative', 0, 100);
                if (DB::table('election_post')->where('course_master_pk', $coursePk)->whereRaw('LOWER(title) = ?', [mb_strtolower($title)])->exists()) {
                    continue; // a post of that name feeds something else: left for the Super Admin to point
                }
                $at = array_search($title, $known, true);
                DB::table('election_post')->insert([
                    'course_master_pk' => $coursePk,
                    'title'            => $title,
                    'seats_per_house'  => max(1, intdiv(array_sum($m->positions), $houseCount)),
                    'feeds_body_pk'    => $bodyPk,
                    'gender_rule'      => $at === false ? 'STAGE1' : self::DEFAULT_POSTS[$title][2],
                    'display_order'    => $at === false ? 100 + ++$postOrder : $at + 1,
                ]);
            }
        });
    }

    /**
     * Create the course's set-up (BRD section 4): each House with the default House
     * positions and a Steward post, and the societies from the mappings. Refused when
     * the course already has one, or has no House Groups. Seat problems do not stop
     * it: the screen lists them, and saving is refused until they are fixed.
     */
    public static function createDefaults(int $coursePk, ?int $userPk): void
    {
        self::assertNotSetUp($coursePk);
        $houses = self::orderedHouses($coursePk);

        DB::transaction(function () use ($coursePk, $userPk, $houses) {
            self::insertRule($coursePk, $userPk, []);

            $order = 0;
            foreach ($houses as $house) {
                $bodyPk = self::insertBody($coursePk, 'HOUSE', $house->group_name, ++$order, $house->pk, null);
                self::insertResponsibilities($bodyPk, self::STAFF_WITH_CLERK, self::HOUSE_POSITIONS);
            }

            [$seats, , $gender] = self::DEFAULT_POSTS['Steward'];
            DB::table('election_post')->insert([
                'course_master_pk' => $coursePk,
                'title'            => 'Steward',
                'seats_per_house'  => $seats,
                'feeds_body_pk'    => null,
                'gender_rule'      => $gender,
                'display_order'    => 1,
            ]);

            self::syncSocieties($coursePk);
        });
    }

    /**
     * Copy another course's set-up ("Copy from 100th FC", Figma R1).
     *
     * Rules, societies, positions and posts are copied. The target's own House
     * Groups become its Houses, each taking the positions of the source House with
     * the same name (or of the first source House). Not copied: the nomination
     * window (it belongs to the new course) and staff (different people per course).
     */
    public static function copyFrom(int $sourcePk, int $targetPk, ?int $userPk): void
    {
        if ($sourcePk === $targetPk) {
            throw ValidationException::withMessages(['copy_from' => 'Choose a different course to copy from.']);
        }

        $source = self::rule($sourcePk);
        if (! $source) {
            throw ValidationException::withMessages(['copy_from' => 'That course has no Election Rules to copy.']);
        }

        self::assertNotSetUp($targetPk);
        $houses = self::orderedHouses($targetPk);

        DB::transaction(function () use ($source, $sourcePk, $targetPk, $userPk, $houses) {
            $copy = collect((array) $source)->only([
                'max_nominations_per_ot', 'shortfall_mode', 'gender_rule_enabled', 'gender_min_divisor',
                'two_post_mode', 'draw_run_by_employee_pk', 'dn_must_attend', 'members_must_attend',
                'revised_order_on_change', 'notify_on_change', 'carry_forward_mode',
            ])->all();
            $copy['copied_from_course_pk'] = $sourcePk;
            self::insertRule($targetPk, $userPk, $copy);

            $sourceBodies = self::bodies($sourcePk);
            $sourceResps  = self::responsibilities($sourcePk);
            $sourceHouses = $sourceBodies->where('kind', 'HOUSE')->values();

            $order = 0;
            foreach ($houses as $house) {
                $template = $sourceHouses->first(fn ($b) => self::norm($b->name) === self::norm($house->group_name))
                    ?? $sourceHouses->first();
                $bodyPk = self::insertBody($targetPk, 'HOUSE', $house->group_name, ++$order, $house->pk, null);
                self::copyResponsibilities($template ? $sourceResps->get($template->pk, collect()) : collect(), $bodyPk);
            }

            $bodyMap = [];
            foreach ($sourceBodies->where('kind', 'SOCIETY') as $society) {
                $bodyPk = self::insertBody(
                    $targetPk, 'SOCIETY', $society->name, ++$order, null, $society->club_society_master_pk, $society->meeting_venue
                );
                self::copyResponsibilities($sourceResps->get($society->pk, collect()), $bodyPk);
                $bodyMap[$society->pk] = $bodyPk;
            }

            foreach (self::posts($sourcePk) as $post) {
                DB::table('election_post')->insert([
                    'course_master_pk' => $targetPk,
                    'title'            => $post->title,
                    'seats_per_house'  => $post->seats_per_house,
                    'feeds_body_pk'    => $post->feeds_body_pk === null ? null : ($bodyMap[$post->feeds_body_pk] ?? null),
                    'gender_rule'      => $post->gender_rule,
                    'display_order'    => $post->display_order,
                ]);
            }

            // The target's own mappings decide its societies and their positions.
            self::syncSocieties($targetPk);
        });
    }

    /**
     * Save the Election Rules screen.
     *
     * @param  array  $data  validated input: rule fields, posts[], positions[]
     * @param  bool   $locked  nominations have opened: only card 7 is saved
     */
    public static function save(int $coursePk, array $data, ?int $userPk, bool $locked): void
    {
        $card7 = [
            'revised_order_on_change' => (int) ! empty($data['revised_order_on_change']),
            'notify_on_change'        => (int) ! empty($data['notify_on_change']),
            'carry_forward_mode'      => $data['carry_forward_mode'],
            'updated_by'              => $userPk,
        ];

        if ($locked) {
            DB::table('election_rule')->where('course_master_pk', $coursePk)->update($card7);

            return;
        }

        self::syncSocieties($coursePk);

        DB::transaction(function () use ($coursePk, $data, $card7) {
            DB::table('election_rule')->where('course_master_pk', $coursePk)->update($card7 + [
                'max_nominations_per_ot'  => (int) $data['max_nominations_per_ot'],
                'nomination_open_at'      => $data['nomination_open_at'] ?? null,
                'nomination_close_at'     => $data['nomination_close_at'] ?? null,
                'shortfall_mode'          => $data['shortfall_mode'],
                'gender_rule_enabled'     => (int) ! empty($data['gender_rule_enabled']),
                'gender_min_divisor'      => (int) $data['gender_min_divisor'],
                'two_post_mode'           => $data['two_post_mode'],
                'draw_run_by_employee_pk' => $data['draw_run_by_employee_pk'] ?? null,
                'dn_must_attend'          => (int) ! empty($data['dn_must_attend']),
                'members_must_attend'     => (int) ! empty($data['members_must_attend']),
            ]);

            // A list left out of the request means "unchanged", never "delete all".
            if (array_key_exists('posts', $data)) {
                self::savePosts($coursePk, $data['posts']);
            }
            if (array_key_exists('positions', $data)) {
                self::savePositions($coursePk, $data['positions']);
            }

            self::assertSeatsAddUp($coursePk);
        });
    }

    /**
     * Appoint the staff of each body (DN, ADN, clerk) as DRAFT rows; they become
     * ACTIVE when the order is published. Refused once an order is published.
     *
     * @param  array<int|string, int|string|null>  $staff  responsibility pk => employee pk (empty = none)
     */
    public static function saveStaff(int $coursePk, array $staff, ?int $userPk): void
    {
        if (self::hasPublishedOfficeBearers($coursePk)) {
            throw ValidationException::withMessages([
                'staff' => 'The appointment order is published. Change staff from Office Bearers instead.',
            ]);
        }

        $staffResps = DB::table('election_responsibility as r')
            ->join('election_body as b', 'b.pk', '=', 'r.election_body_pk')
            ->where('b.course_master_pk', $coursePk)
            ->where('r.person_type', 'STAFF')
            ->pluck('r.pk')
            ->map(fn ($pk) => (int) $pk)
            ->all();

        $chosen = [];
        foreach ($staff as $respPk => $employeePk) {
            if (! in_array((int) $respPk, $staffResps, true)) {
                throw ValidationException::withMessages(['staff' => 'A staff position does not belong to this course.']);
            }
            if (filled($employeePk)) {
                $chosen[(int) $respPk] = (int) $employeePk;
            }
        }

        if ($chosen) {
            $known = DB::table('employee_master')->whereIn('pk', array_values($chosen))->pluck('pk')->map(fn ($p) => (int) $p)->all();
            foreach ($chosen as $respPk => $employeePk) {
                if (! in_array($employeePk, $known, true)) {
                    throw ValidationException::withMessages(["staff.{$respPk}" => 'Choose an employee from the list.']);
                }
            }
        }

        DB::transaction(function () use ($coursePk, $staffResps, $chosen, $userPk) {
            DB::table('office_bearer_assignment')
                ->where('course_master_pk', $coursePk)
                ->where('status', 'DRAFT')
                ->whereIn('election_responsibility_pk', $staffResps)
                ->delete();

            foreach ($chosen as $respPk => $employeePk) {
                DB::table('office_bearer_assignment')->insert([
                    'course_master_pk'           => $coursePk,
                    'election_responsibility_pk' => $respPk,
                    'person_type'                => 'STAFF',
                    'employee_pk'                => $employeePk,
                    'appointed_via'              => 'MANUAL',
                    'status'                     => 'DRAFT',
                    'created_by'                 => $userPk,
                ]);
            }
        });
    }

    // ---------------------------------------------------------------- helpers

    private static function savePosts(int $coursePk, array $rows): void
    {
        $existing  = self::posts($coursePk)->keyBy('pk');
        $societies = self::bodies($coursePk)->where('kind', 'SOCIETY')->pluck('pk')->map(fn ($p) => (int) $p)->all();
        $kept      = [];
        $titles    = [];
        $order     = 0;

        foreach ($rows as $i => $row) {
            if (! empty($row['delete'])) {
                continue;
            }

            $title = trim((string) ($row['title'] ?? ''));
            $key   = mb_strtolower($title);
            if (isset($titles[$key])) {
                throw ValidationException::withMessages(["posts.{$i}.title" => "The post \"{$title}\" is listed twice."]);
            }
            $titles[$key] = true;

            $feeds = ($row['feeds'] ?? 'HOUSE') === 'HOUSE' ? null : (int) $row['feeds'];
            if ($feeds !== null && ! in_array($feeds, $societies, true)) {
                throw ValidationException::withMessages(["posts.{$i}.feeds" => 'Choose a body of this course.']);
            }

            $values = [
                'title'           => $title,
                'seats_per_house' => (int) $row['seats_per_house'],
                'feeds_body_pk'   => $feeds,
                'gender_rule'     => $row['gender_rule'] ?? 'NONE',
                'display_order'   => ++$order,
            ];

            $pk = isset($row['pk']) ? (int) $row['pk'] : 0;
            if ($pk && $existing->has($pk)) {
                DB::table('election_post')->where('pk', $pk)->update($values);
                $kept[] = $pk;
            } else {
                $kept[] = DB::table('election_post')->insertGetId($values + ['course_master_pk' => $coursePk], 'pk');
            }
        }

        DB::table('election_post')
            ->where('course_master_pk', $coursePk)
            ->whereNotIn('pk', $kept ?: [0])
            ->delete();
    }

    /**
     * OT positions of the Houses only. Staff positions are fixed (DN, ADN, clerk), and
     * a society's positions come from Role Programme Mapping (syncSocieties).
     */
    private static function savePositions(int $coursePk, array $rows): void
    {
        $bodies   = self::bodies($coursePk)->where('kind', 'HOUSE')->pluck('pk')->map(fn ($p) => (int) $p)->all();
        $existing = DB::table('election_responsibility as r')
            ->join('election_body as b', 'b.pk', '=', 'r.election_body_pk')
            ->where('b.course_master_pk', $coursePk)
            ->where('b.kind', 'HOUSE')
            ->where('r.person_type', 'OT')
            ->get(['r.pk', 'r.election_body_pk'])
            ->keyBy('pk');

        $kept   = [];
        $titles = [];

        foreach ($rows as $i => $row) {
            if (! empty($row['delete'])) {
                continue;
            }

            $pk     = isset($row['pk']) ? (int) $row['pk'] : 0;
            $bodyPk = $pk && $existing->has($pk) ? (int) $existing[$pk]->election_body_pk : (int) ($row['body_pk'] ?? 0);
            if (! in_array($bodyPk, $bodies, true)) {
                throw ValidationException::withMessages(["positions.{$i}.title" => 'Only House positions are set here. A society\'s positions are set in Club/ Society Role Programme Mapping.']);
            }

            $title = trim((string) ($row['title'] ?? ''));
            $key   = $bodyPk . '|' . mb_strtolower($title);
            if (isset($titles[$key])) {
                throw ValidationException::withMessages(["positions.{$i}.title" => "\"{$title}\" is listed twice in the same body."]);
            }
            $titles[$key] = true;

            $values = ['title' => $title, 'seats' => (int) $row['seats'], 'rank_order' => 10 + (int) $i];

            if ($pk && $existing->has($pk)) {
                DB::table('election_responsibility')->where('pk', $pk)->update($values);
                $kept[] = $pk;
            } else {
                $kept[] = DB::table('election_responsibility')->insertGetId(
                    $values + ['election_body_pk' => $bodyPk, 'person_type' => 'OT'],
                    'pk'
                );
            }
        }

        $removed = $existing->keys()->map(fn ($p) => (int) $p)->diff($kept)->values()->all();
        if ($removed) {
            DB::table('election_responsibility')->whereIn('pk', $removed)->delete();
        }
    }

    /**
     * A society's OT positions become the mapped roles: seats and order follow the
     * mapping, a role not mapped any more is removed.
     *
     * @param  array<string, int>  $positions  title => seats
     */
    private static function syncPositions(int $bodyPk, array $positions): void
    {
        $existing = DB::table('election_responsibility')
            ->where('election_body_pk', $bodyPk)
            ->where('person_type', 'OT')
            ->get(['pk', 'title'])
            ->keyBy(fn ($r) => mb_strtolower(trim($r->title)));

        $kept = [];
        $rank = 10;
        foreach ($positions as $title => $seats) {
            $values = ['title' => $title, 'seats' => (int) $seats, 'rank_order' => $rank++];
            $row    = $existing->get(mb_strtolower($title));
            if ($row) {
                DB::table('election_responsibility')->where('pk', $row->pk)->update($values);
                $kept[] = (int) $row->pk;
            } else {
                $kept[] = (int) DB::table('election_responsibility')->insertGetId(
                    $values + ['election_body_pk' => $bodyPk, 'person_type' => 'OT'],
                    'pk'
                );
            }
        }

        DB::table('election_responsibility')
            ->where('election_body_pk', $bodyPk)
            ->where('person_type', 'OT')
            ->whereNotIn('pk', $kept ?: [0])
            ->delete();
    }

    /** A society no longer mapped to the course: the body, its positions, draft staff and the posts feeding it. */
    private static function deleteSociety(int $coursePk, int $bodyPk): void
    {
        $resps = DB::table('election_responsibility')->where('election_body_pk', $bodyPk)->pluck('pk');

        DB::table('office_bearer_assignment')
            ->where('course_master_pk', $coursePk)
            ->where('status', 'DRAFT')
            ->whereIn('election_responsibility_pk', $resps->all() ?: [0])
            ->delete();
        DB::table('election_responsibility')->where('election_body_pk', $bodyPk)->delete();
        DB::table('election_post')->where('course_master_pk', $coursePk)->where('feeds_body_pk', $bodyPk)->delete();
        DB::table('election_body')->where('pk', $bodyPk)->delete();
    }

    private static function assertNotSetUp(int $coursePk): void
    {
        if (self::rule($coursePk) || DB::table('election_body')->where('course_master_pk', $coursePk)->exists()) {
            throw ValidationException::withMessages(['course' => 'This course already has Election Rules.']);
        }
    }

    private static function assertSeatsAddUp(int $coursePk): void
    {
        if ($problems = self::seatProblems($coursePk)) {
            throw ValidationException::withMessages($problems);
        }
    }

    /** The course's Houses in BRD order; refused when it has none. */
    private static function orderedHouses(int $coursePk): Collection
    {
        $houses = self::houseGroups($coursePk);

        if ($houses->isEmpty()) {
            throw ValidationException::withMessages([
                'course' => 'This course has no House Groups. Map its Houses under Course Group Mapping first.',
            ]);
        }

        return $houses->sortBy(function ($h) {
            $at = array_search(self::norm($h->group_name), self::HOUSE_ORDER, true);

            return sprintf('%02d-%012d', $at === false ? 99 : $at, $h->pk);
        })->values();
    }

    /** Lower-case, single-spaced, and "Kangchendjunga" read as "Kangchenjunga" (decision D-8). */
    private static function norm(?string $name): string
    {
        $n = preg_replace('/\s+/', ' ', mb_strtolower(trim((string) $name)));
        $n = preg_replace('/\s+house$/', '', $n);

        return str_replace('kangchendjunga', 'kangchenjunga', $n);
    }

    private static function insertRule(int $coursePk, ?int $userPk, array $values): void
    {
        DB::table('election_rule')->insert(array_merge([
            'course_master_pk' => $coursePk,
            'updated_by'       => $userPk,
        ], $values));
    }

    private static function insertBody(
        int $coursePk, string $kind, string $name, int $order, ?int $housePk, ?int $clubPk, ?string $venue = null
    ): int {
        return (int) DB::table('election_body')->insertGetId([
            'course_master_pk'       => $coursePk,
            'kind'                   => $kind,
            'name'                   => $name,
            'house_group_pk'         => $housePk,
            'club_society_master_pk' => $clubPk,
            'display_order'          => $order,
            'meeting_venue'          => $venue,
        ], 'pk');
    }

    /** @param  array<string, int>  $positions  OT title => seats */
    private static function insertResponsibilities(int $bodyPk, array $staff, array $positions): void
    {
        $rows = [];
        $rank = 0;
        foreach ($staff as $title) {
            $rows[] = ['election_body_pk' => $bodyPk, 'title' => $title, 'person_type' => 'STAFF', 'seats' => 1, 'rank_order' => ++$rank];
        }
        $rank = 10;
        foreach ($positions as $title => $seats) {
            $rows[] = ['election_body_pk' => $bodyPk, 'title' => $title, 'person_type' => 'OT', 'seats' => $seats, 'rank_order' => $rank++];
        }

        DB::table('election_responsibility')->insert($rows);
    }

    private static function copyResponsibilities(Collection $rows, int $bodyPk): void
    {
        $insert = $rows->map(fn ($r) => [
            'election_body_pk' => $bodyPk,
            'title'            => $r->title,
            'person_type'      => $r->person_type,
            'seats'            => $r->seats,
            'rank_order'       => $r->rank_order,
        ])->values()->all();

        if ($insert) {
            DB::table('election_responsibility')->insert($insert);
        }
    }
}
