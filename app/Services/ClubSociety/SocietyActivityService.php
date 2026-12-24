<?php

namespace App\Services\ClubSociety;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Club/ Society Election, BRD Addendum v1.1 Feature E (CR-01): Society Activities.
 *
 * Who may do what (addendum §2, BR-E0):
 *  - An office bearer here is an OT with an ACTIVE appointment (published order or a
 *    later change) to a responsibility of a body of a kind in BODY_KINDS: a House, the
 *    Officers' Mess or a Society. Access ends with the appointment.
 *  - Any office bearer of a body can post for it (E-11); the creator is recorded. The
 *    body's office bearers see its drafts.
 *  - Main goal, arrangements and the participant list are for the Super Admin and the
 *    activity's creator and co-organisers only (NF-10): OT-facing reads never select them.
 *
 * Status (§9): DRAFT, then PUBLISHED, shown as Upcoming, Live now or Completed from its
 * times. The creator can edit until the activity ends (I-02, EDIT_HOURS after the end, now 0); after that only the
 * Super Admin. Times are IST, as everywhere in the module (NominationService::at).
 */
class SocietyActivityService
{
    public const CATEGORIES = [
        'SOCIAL_SERVICE' => 'Social service',
        'CULTURAL'       => 'Cultural',
        'SPORTS'         => 'Sports',
        'TALK'           => 'Talk',
        'PUBLICATION'    => 'Publication',
        'OTHER'          => 'Other',
    ];

    /** Bootstrap icon per category, for covers without a photo. */
    public const ICONS = [
        'SOCIAL_SERVICE' => 'bi-heart-pulse',
        'CULTURAL'       => 'bi-music-note-beamed',
        'SPORTS'         => 'bi-trophy',
        'TALK'           => 'bi-mic',
        'PUBLICATION'    => 'bi-book',
        'OTHER'          => 'bi-stars',
    ];

    public const STATE_TAGS = ['DRAFT' => 'draft', 'UPCOMING' => 'up', 'LIVE' => 'live', 'COMPLETED' => 'done'];

    public const WHO_CAN_JOIN = [
        'COURSE' => 'All OTs of the course',
        'HOUSE'  => 'OTs of my House',
    ];

    public const MAX_PHOTOS = 10;
    public const PHOTO_KB   = 5120;
    /** Hours after the end the creator may still edit: none; the window closes when the activity ends. */
    public const EDIT_HOURS = 0;
    public const DISK       = 'public';

    public const MENU_PERMISSION = 'ot_club_society_my_activities';

    /** The bodies whose office bearers post activities: the Officers' Mess and the Societies, and the Houses. */
    public const BODY_KINDS = ['SOCIETY', 'HOUSE'];

    /** A body's name as the screens show it: "Nanda Devi House", "Officers' Mess". */
    public static function bodyLabel(?string $name, ?string $kind): string
    {
        $name = trim((string) $name);

        return $kind === 'HOUSE' && $name !== '' ? "{$name} House" : $name;
    }

    public const STATE_DRAFT     = 'DRAFT';
    public const STATE_UPCOMING  = 'UPCOMING';
    public const STATE_LIVE      = 'LIVE';
    public const STATE_COMPLETED = 'COMPLETED';

    public const STATE_LABELS = [
        'DRAFT'     => 'Draft',
        'UPCOMING'  => 'Upcoming',
        'LIVE'      => 'Live now',
        'COMPLETED' => 'Completed',
    ];

    // ------------------------------------------------------------------ office bearers

    /**
     * BR-E0: the bodies an OT holds a post in now, with the post.
     *
     * @return Collection<int, object{body:int, name:string, course:int, position:string, since:?string}>
     */
    public static function officeBearerships(int $studentPk): Collection
    {
        $today = NominationService::now()->toDateString();

        return DB::table('office_bearer_assignment as a')
            ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->join('election_body as b', 'b.pk', '=', 'r.election_body_pk')
            ->where('a.person_type', 'OT')
            ->where('a.student_pk', $studentPk)
            ->where('a.status', 'ACTIVE')
            ->whereIn('b.kind', self::BODY_KINDS)
            ->where(fn ($q) => $q->whereNull('a.end_date')->orWhere('a.end_date', '>=', $today))
            ->orderBy('b.display_order')
            ->orderBy('r.rank_order')
            ->get(['b.pk as body', 'b.name', 'b.kind', 'b.course_master_pk as course', 'r.title as position', 'a.start_date as since'])
            ->unique('body')
            ->values()
            ->map(fn ($r) => (object) [
                'body' => (int) $r->body, 'name' => self::bodyLabel($r->name, $r->kind), 'course' => (int) $r->course,
                'position' => (string) $r->position, 'since' => $r->since,
            ]);
    }

    /** The office bearers of a body now, as people with their post, in the order's order. */
    public static function bodyOfficeBearers(int $bodyPk): Collection
    {
        $today = NominationService::now()->toDateString();
        $rows = DB::table('office_bearer_assignment as a')
            ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->where('r.election_body_pk', $bodyPk)
            ->where('a.person_type', 'OT')
            ->where('a.status', 'ACTIVE')
            ->where(fn ($q) => $q->whereNull('a.end_date')->orWhere('a.end_date', '>=', $today))
            ->orderBy('r.rank_order')
            ->orderBy('a.pk')
            ->get(['a.student_pk', 'r.title']);

        $people = NominationService::students($rows->pluck('student_pk')->map(fn ($p) => (int) $p)->all());

        return $rows->unique('student_pk')->map(function ($r) use ($people) {
            $p = $people[(int) $r->student_pk] ?? null;

            return $p ? (object) ['pk' => $p->pk, 'name' => $p->name, 'code' => $p->code, 'photo' => $p->photo, 'position' => (string) $r->title] : null;
        })->filter()->values();
    }

    /**
     * E-01: give "My Society Activities" to exactly the OTs who are House or society office bearers
     * now. The permission is granted to no role; it is held per user and kept in step here,
     * after every change to the appointments (publish, update, revised order, copy).
     * Never throws: a failure is logged and the screens still check the appointment.
     *
     * No schema lookups: it runs on the OT 403 path of My Society Activities as well as
     * after each appointment change. permissions and model_has_permissions come from the
     * permission migration and user_credentials is the login table itself; if one is ever
     * missing, the query fails into the catch below.
     */
    public static function syncOfficeBearerAccess(): void
    {
        try {
            $permissionId = DB::table('permissions')->where('name', self::MENU_PERMISSION)->where('guard_name', 'web')->value('id');
            if (! $permissionId) {
                return;
            }

            $today = NominationService::now()->toDateString();
            $students = DB::table('office_bearer_assignment as a')
                ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
                ->join('election_body as b', 'b.pk', '=', 'r.election_body_pk')
                ->where('a.person_type', 'OT')->where('a.status', 'ACTIVE')->whereIn('b.kind', self::BODY_KINDS)
                ->where(fn ($q) => $q->whereNull('a.end_date')->orWhere('a.end_date', '>=', $today))
                ->distinct()->pluck('a.student_pk');

            $users = $students->isEmpty() ? collect() : self::otLogins($students);

            $type = (new User())->getMorphClass();
            $held = DB::table('model_has_permissions')->where('permission_id', $permissionId)->where('model_type', $type)
                ->pluck('model_id')->map(fn ($p) => (int) $p);

            $remove = $held->diff($users)->values();
            if ($remove->isNotEmpty()) {
                DB::table('model_has_permissions')->where('permission_id', $permissionId)->where('model_type', $type)->whereIn('model_id', $remove)->delete();
            }
            $add = $users->diff($held)->values();
            if ($add->isNotEmpty()) {
                DB::table('model_has_permissions')->insert($add->map(fn ($id) => ['permission_id' => $permissionId, 'model_type' => $type, 'model_id' => $id])->all());
            }

            if ($remove->isNotEmpty() || $add->isNotEmpty()) {
                app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
            }
        } catch (\Throwable $e) {
            Log::warning('club_society.activity_access_sync_failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * The user_credentials pks that sign in as these students, by the same identity rule
     * as auth_student_master_pk(): a category-S login whose user_id is the student, or,
     * for a student with no category-S login, an uncategorised login whose user_id is the
     * student and whose email is the student's. (That helper also needs the session's
     * Officer Trainee role, which only exists at sign-in; the screens still ask it.)
     *
     * @param  Collection<int, mixed>  $students
     * @return Collection<int, int>
     */
    private static function otLogins(Collection $students): Collection
    {
        $ids = $students->map(fn ($p) => (string) (int) $p)->unique()->values();

        $s = DB::table('user_credentials')->where('user_category', 'S')->whereIn('user_id', $ids)->get(['pk', 'user_id']);
        $withS = $s->pluck('user_id')->map(fn ($u) => (string) $u)->all();
        $rest = $ids->reject(fn ($u) => in_array($u, $withS, true))->values();
        $onlyS = fn () => $s->pluck('pk')->map(fn ($p) => (int) $p)->values();
        if ($rest->isEmpty()) {
            return $onlyS();
        }

        $emails = DB::table('student_master')->whereIn('pk', $rest->map(fn ($u) => (int) $u))->pluck('email', 'pk')
            ->map(fn ($e) => strtolower(trim((string) $e)))->filter();
        if ($emails->isEmpty()) {
            return $onlyS();
        }

        // No hasColumn() probe: auth_student_master_pk() reads email_id without one. Where the
        // column is missing no uncategorised login can be an OT, so only the category-S ones
        // are granted, as before: MySQL refuses the query (caught below, and logged), and
        // SQLite, which reads an unknown quoted column as a string, matches no email.
        // Any other query error is rethrown: the caller then logs it and changes no grant,
        // instead of revoking the uncategorised-login bearers' menu (PR #427 F-010).
        try {
            $blank = DB::table('user_credentials')
                ->where(fn ($q) => $q->whereNull('user_category')->orWhere('user_category', ''))
                ->whereIn('user_id', $emails->keys()->map(fn ($p) => (string) $p))
                ->get(['pk', 'user_id', 'email_id'])
                ->filter(fn ($u) => ($emails[(int) $u->user_id] ?? null) === strtolower(trim((string) ($u->email_id ?? ''))));
        } catch (QueryException $e) {
            if (! self::isMissingColumn($e)) {
                throw $e;
            }
            Log::warning('club_society.activity_access_email_column_missing', ['error' => $e->getMessage()]);

            return $onlyS();
        }

        return $s->pluck('pk')->merge($blank->pluck('pk'))->map(fn ($p) => (int) $p)->unique()->values();
    }

    /**
     * An unknown column, and nothing else: SQLSTATE 42S22 / MySQL error 1054, or SQLite's
     * "no such column" (SQLSTATE HY000, so only its message tells it apart).
     */
    private static function isMissingColumn(QueryException $e): bool
    {
        $info = $e->errorInfo ?? [];

        return ($info[0] ?? null) === '42S22'
            || (int) ($info[1] ?? 0) === 1054
            || str_contains(strtolower((string) ($info[2] ?? '')), 'no such column');
    }

    // ------------------------------------------------------------------ reads

    public static function find(int $pk): ?object
    {
        return DB::table('society_activity')->where('pk', $pk)->first();
    }

    /** §9: the status a screen shows. */
    public static function state(object $a, ?Carbon $now = null): string
    {
        if ($a->status !== 'PUBLISHED') {
            return self::STATE_DRAFT;
        }
        $now ??= NominationService::now();
        if ($a->start_at && $now->lt(NominationService::at($a->start_at))) {
            return self::STATE_UPCOMING;
        }
        if ($a->end_at && $now->lt(NominationService::at($a->end_at))) {
            return self::STATE_LIVE;
        }

        return self::STATE_COMPLETED;
    }

    /** I-02: the creator may edit a draft any time and a published activity until it ends. */
    public static function editableUntil(object $a): ?Carbon
    {
        return $a->status === 'PUBLISHED' && $a->end_at ? NominationService::at($a->end_at)->addHours(self::EDIT_HOURS) : null;
    }

    /**
     * §9 "Completed -> Locked": the activity has ended, so the creator's edit window has closed;
     * only the Super Admin can change it now.
     */
    public static function locked(object $a, ?Carbon $now = null): bool
    {
        $until = self::editableUntil($a);

        return $until !== null && ($now ?? NominationService::now())->gte($until);
    }

    public static function creatorCanEdit(object $a, int $studentPk): bool
    {
        if ((int) $a->created_by_student_pk !== $studentPk) {
            return false;
        }
        $until = self::editableUntil($a);

        return $a->status !== 'PUBLISHED' || ($until && NominationService::now()->lt($until));
    }

    /** A co-organiser (not the creator) of the activity. */
    public static function isCoOrganiser(int $activityPk, int $studentPk): bool
    {
        return DB::table('society_activity_organiser')->where('society_activity_pk', $activityPk)->where('student_pk', $studentPk)->exists();
    }

    /**
     * Who may edit now: the creator (drafts any time, published until the end), and a
     * co-organiser of a published activity until its end. A co-organiser cannot add OTs
     * on the spot or change the co-organisers (save() keeps those to the creator).
     */
    public static function canEdit(object $a, int $studentPk): bool
    {
        if (self::creatorCanEdit($a, $studentPk)) {
            return true;
        }
        if ($a->status !== 'PUBLISHED' || ! isset($a->pk) || ! self::isCoOrganiser((int) $a->pk, $studentPk)) {
            return false;
        }
        $until = self::editableUntil($a);

        return $until && NominationService::now()->lt($until);
    }

    /**
     * E-02/E-03: the published, not hidden activities of a course, as Explore shows them:
     * upcoming and live first (soonest first), then completed (newest first). Public
     * fields only (NF-10).
     */
    public static function explore(int $coursePk): Collection
    {
        $rows = DB::table('society_activity as a')
            ->join('election_body as b', 'b.pk', '=', 'a.election_body_pk')
            ->where('a.course_master_pk', $coursePk)
            ->where('a.status', 'PUBLISHED')
            ->whereNull('a.hidden_at')
            ->get(self::publicColumns());

        return self::cards($rows)
            ->sort(function ($x, $y) {
                $xa = $x->state === self::STATE_COMPLETED ? 1 : 0;
                $ya = $y->state === self::STATE_COMPLETED ? 1 : 0;
                if ($xa !== $ya) {
                    return $xa <=> $ya;
                }

                return $xa ? $y->start <=> $x->start : $x->start <=> $y->start;
            })
            ->values();
    }

    /** E-10: every activity of a body, drafts included, newest first. */
    public static function forBody(int $bodyPk): Collection
    {
        $rows = DB::table('society_activity as a')
            ->join('election_body as b', 'b.pk', '=', 'a.election_body_pk')
            ->where('a.election_body_pk', $bodyPk)
            ->get(self::publicColumns());

        return self::cards($rows)->sortByDesc(fn ($c) => [$c->state === self::STATE_DRAFT ? 1 : 0, $c->start?->timestamp ?? PHP_INT_MAX])->values();
    }

    /** E-20: the published activities of a course for the Super Admin, hidden ones included. */
    public static function adminList(int $coursePk): Collection
    {
        $rows = DB::table('society_activity as a')
            ->join('election_body as b', 'b.pk', '=', 'a.election_body_pk')
            ->where('a.course_master_pk', $coursePk)
            ->where('a.status', 'PUBLISHED')
            ->get(self::publicColumns());

        return self::cards($rows)->sortByDesc(fn ($c) => $c->start?->timestamp ?? 0)->values();
    }

    /** The bodies of a course that post activities (Houses, the Mess, the Societies), in order, for tabs and filters. */
    public static function societies(int $coursePk): Collection
    {
        return DB::table('election_body')->where('course_master_pk', $coursePk)->whereIn('kind', self::BODY_KINDS)
            ->orderBy('display_order')->orderBy('pk')->get(['pk', 'name', 'kind'])
            ->map(fn ($b) => (object) ['pk' => (int) $b->pk, 'name' => self::bodyLabel($b->name, $b->kind)]);
    }

    /** Courses with Election Rules, newest first (Super Admin filter). */
    public static function courses(): Collection
    {
        return NominationReport::courses();
    }

    /** E-20 "Summary by Society": per body, activities published, OTs who took part and the last one. */
    public static function summaryByBody(int $coursePk): Collection
    {
        $list = self::adminList($coursePk);

        return self::societies($coursePk)->map(function ($b) use ($list) {
            $mine = $list->where('bodyPk', $b->pk);
            $last = $mine->filter(fn ($a) => $a->state === self::STATE_COMPLETED)->sortByDesc(fn ($a) => $a->start?->timestamp ?? 0)->first();

            return (object) [
                'pk'        => $b->pk,
                'name'      => $b->name,
                'published' => $mine->count(),
                'upcoming'  => $mine->whereIn('state', [self::STATE_UPCOMING, self::STATE_LIVE])->count(),
                'hidden'    => $mine->where('hidden', true)->count(),
                'tookPart'  => $mine->sum('tookPart'),
                'last'      => $last,
            ];
        });
    }

    /**
     * One activity with what the screen may show. $full adds the Super Admin/creator
     * fields: main goal, arrangements, outcome and the participant list (E-21, NF-10).
     */
    public static function detail(int $pk, bool $full): ?object
    {
        $row = DB::table('society_activity as a')
            ->join('election_body as b', 'b.pk', '=', 'a.election_body_pk')
            ->where('a.pk', $pk)
            ->first(array_merge(self::publicColumns(), $full
                ? ['a.main_goal', 'a.arrangements', 'a.outcome_note', 'a.expected_participants', 'a.hidden_reason', 'a.hidden_by']
                : []));
        if (! $row) {
            return null;
        }

        $card = self::cards(collect([$row]))->first();
        $card->photos = DB::table('society_activity_photo')->where('society_activity_pk', $pk)->orderBy('sort_order')->orderBy('pk')->get(['pk', 'path'])
            ->map(fn ($p) => (object) ['pk' => (int) $p->pk, 'url' => asset('storage/' . $p->path), 'thumb' => PhotoThumbnail::url($p->path)]);
        $card->conductedBy = self::conductedBy($row);

        if ($full) {
            $card->mainGoal     = (string) $row->main_goal;
            $card->arrangements = (string) $row->arrangements;
            $card->outcome      = (string) $row->outcome_note;
            $card->expected     = $row->expected_participants !== null ? (int) $row->expected_participants : null;
            $card->hiddenReason = (string) $row->hidden_reason;
            $card->participants = self::participants($pk, (int) $row->course_master_pk);
            $card->changes      = self::changes($pk);
        }

        return $card;
    }

    /**
     * E-21: who took part, organisers first: photo, name, OT code, House, role and how they
     * were added. Removed participants are left out (they stay in the table).
     */
    public static function participants(int $activityPk, int $coursePk): Collection
    {
        $organisers = self::organiserPks($activityPk);
        $rows = DB::table('society_activity_participant')->where('society_activity_pk', $activityPk)->whereNull('removed_at')
            ->orderBy('added_at')->orderBy('pk')->get();

        $pks    = collect($organisers)->merge($rows->pluck('student_pk')->map(fn ($p) => (int) $p))->unique()->values()->all();
        $people = NominationService::students($pks);
        $houses = self::houses($pks, $coursePk);

        $list = collect();
        foreach ($organisers as $pk) {
            $list->push(self::participantRow($people[$pk] ?? null, $houses[$pk] ?? '', 'Organiser', 'ORGANISER', null));
        }
        foreach ($rows as $r) {
            $pk = (int) $r->student_pk;
            if (in_array($pk, $organisers, true)) {
                continue;
            }
            $list->push(self::participantRow($people[$pk] ?? null, $houses[$pk] ?? '', $r->role_in_activity ?: 'Participant', (string) $r->source, $r->added_at));
        }

        return $list->filter(fn ($p) => $p->pk)->values();
    }

    /** OTs of a course matching a name or OT code, for the participant picker. */
    public static function courseStudents(int $coursePk, string $term = '', int $limit = 20, array $only = [], ?int $housePk = null): Collection
    {
        $q = DB::table('student_course_group_map as m')
            ->join('group_type_master_course_master_map as g', 'g.pk', '=', 'm.group_type_master_course_master_map_pk')
            ->join('course_group_type_master as t', 't.pk', '=', 'g.type_name')
            ->join('student_master as s', 's.pk', '=', 'm.student_master_pk')
            ->where('g.course_name', $coursePk)
            ->where('m.active_inactive', 1)
            ->where('g.active_inactive', 1)
            ->whereRaw('LOWER(t.type_name) LIKE ?', ['%house%']);

        if ($only) {
            $q->whereIn('s.pk', $only);
        }
        if ($housePk) {
            $q->where('g.pk', $housePk);
        }
        $term = trim($term);
        if ($term !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term) . '%';
            // "First Last" as typed; middle names are matched by the single-column checks.
            $full = DB::connection()->getDriverName() === 'sqlite'
                ? "COALESCE(s.first_name, '') || ' ' || COALESCE(s.last_name, '')"
                : "CONCAT_WS(' ', s.first_name, s.last_name)";
            $q->where(fn ($w) => $w->where('s.first_name', 'like', $like)->orWhere('s.last_name', 'like', $like)
                ->orWhere('s.middle_name', 'like', $like)
                ->orWhere('s.generated_OT_code', 'like', $like)
                ->orWhereRaw("{$full} LIKE ?", [$like]));
        }

        return $q->orderBy('s.first_name')->orderBy('s.last_name')
            ->when($limit > 0, fn ($q) => $q->limit($limit))
            ->get(['s.pk', 's.first_name', 's.middle_name', 's.last_name', 's.generated_OT_code', 's.photo_path', 's.gender', 'g.group_name'])
            ->unique('pk')
            ->map(fn ($s) => (object) ['pk' => (int) $s->pk, 'name' => NominationService::fullName($s), 'code' => (string) $s->generated_OT_code,
                'house' => (string) $s->group_name, 'photo' => OfficeBearerService::photoUrl($s->photo_path)])
            ->values();
    }

    /**
     * F-01 "OTs of my House": the House of the activity's creator in the course, as
     * {pk, name}; null when the creator has none.
     */
    public static function creatorHouse(int $creatorPk, int $coursePk): ?object
    {
        $h = NominationService::houseOf($creatorPk, $coursePk);

        return $h ? (object) ['pk' => (int) $h->house_group_pk, 'name' => (string) $h->house_name] : null;
    }

    /** OT codes found in an uploaded list (Excel or CSV): every cell that is an OT code of the course (of one House, if given). */
    public static function matchCodes(int $coursePk, array $cells, ?int $housePk = null): object
    {
        $codes = collect($cells)->flatten()->map(fn ($v) => strtoupper(trim((string) $v)))->filter(fn ($v) => $v !== '' && strlen($v) <= 20)->unique()->values();
        $all   = self::courseStudents($coursePk, '', 0, [], $housePk)->keyBy(fn ($s) => strtoupper($s->code));

        $found = $codes->map(fn ($c) => $all[$c] ?? null)->filter()->values();

        return (object) ['found' => $found, 'codes' => $codes->count()];
    }

    // ------------------------------------------------------------------ writes

    /**
     * E-12 to E-16: create or update an activity of a body. $data is validated by the
     * controller; this checks the rules that need the database and writes everything in
     * one transaction. Returns the activity.
     *
     * I-02: $asAdmin is the Super Admin editing a published activity after the creator's
     * window; $studentPk is then null. I-03 to I-05: once join requests have closed, the
     * joining rules are kept as they are except Maximum participants, and OTs who turned up
     * can be added on the spot ($data['on_the_spot']); they count towards the limit.
     * The returned activity carries spotAdded: the student pks added on the spot.
     *
     * @param  UploadedFile[]  $photos  new photos
     */
    public static function save(?int $pk, int $bodyPk, ?int $studentPk, array $data, array $photos, bool $publish, ?int $userPk, bool $asAdmin = false): object
    {
        $body = DB::table('election_body')->where('pk', $bodyPk)->whereIn('kind', self::BODY_KINDS)->first();
        if (! $body) {
            self::fail('body', 'Activities are posted for a House, the Officers\' Mess or a Society.');
        }
        $coursePk = (int) $body->course_master_pk;

        $existing = $pk ? self::find($pk) : null;
        if ($pk && (! $existing || (int) $existing->election_body_pk !== $bodyPk)) {
            self::fail('activity', 'This activity was not found.');
        }
        if ($asAdmin && (! $existing || $existing->status !== 'PUBLISHED')) {
            self::fail('activity', 'The Super Admin edits published activities only.');
        }
        if (! $asAdmin && $studentPk === null) {
            self::fail('activity', 'Only an office bearer can post an activity.');
        }
        $creatorPk = $existing ? (int) $existing->created_by_student_pk : (int) $studentPk;
        if ($existing && ! $asAdmin && ! self::canEdit($existing, $studentPk)) {
            self::fail('activity', (int) $existing->created_by_student_pk !== $studentPk && ! self::isCoOrganiser((int) $existing->pk, (int) $studentPk)
                ? 'Only the organisers of this activity can edit it.'
                : 'The activity has ended, so it can no longer be edited. Ask the Super Admin.');
        }
        // A co-organiser edits the details; the co-organisers and on-the-spot additions stay the creator's.
        $byCoOrganiser = $existing && ! $asAdmin && (int) $existing->created_by_student_pk !== (int) $studentPk;
        if ($byCoOrganiser) {
            $data['co_organisers'] = DB::table('society_activity_organiser')->where('society_activity_pk', $existing->pk)->pluck('student_pk')->map(fn ($p) => (int) $p)->all();
            if (! empty($data['on_the_spot'])) {
                self::fail('on_the_spot', 'Only the office bearer who posted this activity can add OTs on the spot.');
            }
        }

        $start = ! empty($data['date']) && ! empty($data['start_time']) ? $data['date'] . ' ' . $data['start_time'] . ':00' : null;
        $end   = ! empty($data['date']) && ! empty($data['end_time']) ? $data['date'] . ' ' . $data['end_time'] . ':00' : null;
        if ($start && $end && strcmp($end, $start) <= 0) {
            self::fail('end_time', 'The end time must be after the start time.');
        }
        // The creator's edit window runs from the end, so the creator may not move a
        // published activity once it has started, nor move an upcoming one into the past.
        // A new activity may still be posted after it took place. The Super Admin may
        // correct any time.
        if ($existing && ! $asAdmin && $existing->status === 'PUBLISHED' && $existing->start_at) {
            $clock    = NominationService::now();
            $oldStart = NominationService::at($existing->start_at);
            if ($clock->gte($oldStart)) {
                $same = fn (?string $new, ?string $old) => $new !== null && $old !== null
                    && NominationService::at($new)->format('Y-m-d H:i') === NominationService::at($old)->format('Y-m-d H:i');
                if (! $same($start, $existing->start_at) || ! $same($end, $existing->end_at)) {
                    self::fail('date', 'The activity has started, so its date and times can no longer be changed. Ask the Super Admin if they are wrong.');
                }
            } elseif ($start && NominationService::at($start)->lt($clock)) {
                self::fail('date', 'An upcoming activity cannot be moved to a date or time that has already passed.');
            }
        }

        $willPublish = $publish || ($existing && $existing->status === 'PUBLISHED');
        $joinLocked  = $existing && self::joinClosed($existing);
        if ($joinLocked) {
            // I-03: section 3 is read-only after the close, except Maximum participants.
            $data['allow_join']    = (int) $existing->allow_join;
            $data['auto_approve']  = (int) $existing->auto_approve;
            $data['who_can_join']  = $existing->who_can_join;
            $data['join_close_at'] = $existing->join_close_at ? NominationService::at($existing->join_close_at)->format('Y-m-d\TH:i') : null;
        }
        $allowJoin   = ! empty($data['allow_join']);
        $joinClose   = $allowJoin && ! empty($data['join_close_at']) ? str_replace('T', ' ', $data['join_close_at']) . ':00' : null;
        if ($joinLocked && $allowJoin && empty($data['max_participants'])) {
            self::fail('max_participants', 'Set the maximum number of participants.');
        }
        // Join requests close when the activity starts, unless an earlier time is set.
        if ($allowJoin && ! $joinLocked && ! $joinClose && $start) {
            $joinClose = $start;
        }
        if ($willPublish && $allowJoin && ! $joinLocked) {
            if ($start && strcmp($joinClose, $start) > 0) {
                self::fail('join_close_at', 'Join requests must close before the activity starts.');
            }
            if (empty($data['max_participants'])) {
                self::fail('max_participants', 'Set the maximum number of participants.');
            }
        }

        // Co-organisers: office bearers of this body, never the creator.
        $bearers    = self::bodyOfficeBearers($bodyPk)->pluck('pk')->all();
        $organisers = collect($data['co_organisers'] ?? [])->map(fn ($v) => (int) $v)->unique()->reject(fn ($v) => $v === $creatorPk)->values();
        if ($organisers->diff($bearers)->isNotEmpty()) {
            self::fail('co_organisers', 'Co-organisers must be office bearers of ' . $body->name . '.');
        }

        // Participants: OTs of the course. Once "Add OTs on the spot" opens (join requests
        // closed, or the activity has started), the creator's list is closed (QA).
        $participants = collect($data['participants'] ?? [])->map(fn ($v) => (int) $v)->unique()->values();
        $listClosed = $existing && ! $asAdmin && $existing->status === 'PUBLISHED' && (self::spotOpen($existing)
            || ($existing->start_at && NominationService::now()->gte(NominationService::at($existing->start_at))));
        if ($listClosed) {
            $participants = DB::table('society_activity_participant')->where('society_activity_pk', $existing->pk)->whereNull('removed_at')
                ->where('source', 'ADDED_BY_CREATOR')->pluck('student_pk')->map(fn ($p) => (int) $p)->values();
        }
        if ($participants->isNotEmpty()) {
            $known = self::courseStudents($coursePk, '', 0, $participants->all())->pluck('pk');
            if ($participants->diff($known)->isNotEmpty()) {
                self::fail('participants', 'Only OTs of this course can take part.');
            }
        }
        // F-01: an activity open to "OTs of my House" takes the creator's House only.
        $house = $allowJoin && ($data['who_can_join'] ?? 'COURSE') === 'HOUSE' ? self::creatorHouse($creatorPk, $coursePk) : null;
        if ($house) {
            $listed = ($listClosed ? collect() : $participants)->merge($data['on_the_spot'] ?? [])->map(fn ($v) => (int) $v)->unique()->values();
            $inHouse = $listed->isEmpty() ? collect() : self::courseStudents($coursePk, '', 0, $listed->all(), $house->pk)->pluck('pk');
            $outside = $listed->diff($inHouse)->diff([$creatorPk]);
            if ($outside->isNotEmpty()) {
                $names = NominationService::students($outside->all())->pluck('name')->implode(', ');
                self::fail('participants', "This activity is for the OTs of {$house->name} only. Remove {$names}, or let all OTs of the course ask to join.");
            }
        }

        // I-04, I-05: OTs added on the spot, once requests have closed (or, without
        // requests, once the activity has started). They count towards the limit.
        $spot = collect($data['on_the_spot'] ?? [])->map(fn ($v) => (int) $v)->unique()->values();
        if ($spot->isNotEmpty()) {
            if (! $existing || ! self::spotOpen($existing)) {
                self::fail('on_the_spot', 'OTs can be added on the spot once join requests have closed.');
            }
            $known = self::courseStudents($coursePk, '', 0, $spot->all())->pluck('pk');
            if ($spot->diff($known)->isNotEmpty()) {
                self::fail('on_the_spot', 'Only OTs of this course can take part.');
            }
            $live = DB::table('society_activity_participant')->where('society_activity_pk', $existing->pk)->whereNull('removed_at')->pluck('student_pk')->map(fn ($p) => (int) $p);
            $spot = $spot->diff($live)->diff($participants)->reject(fn ($p) => $p === $creatorPk || $organisers->contains($p))->values();
        }
        $max = $allowJoin && ! empty($data['max_participants']) ? (int) $data['max_participants'] : null;
        if ($existing && $max !== null) {
            $counted = DB::table('society_activity_participant')->where('society_activity_pk', $existing->pk)->whereNull('removed_at')
                ->whereIn('source', SocietyActivityJoinService::COUNTED)->count() + $spot->count();
            if ($counted > $max) {
                self::fail('max_participants', "{$counted} OTs have joined or been added on the spot, more than Maximum participants ({$max}). Raise the limit to add them.");
            }
        }

        $existingPhotos = $existing ? DB::table('society_activity_photo')->where('society_activity_pk', $existing->pk)->pluck('pk')->map(fn ($p) => (int) $p) : collect();
        $removePhotos   = collect($data['remove_photos'] ?? [])->map(fn ($v) => (int) $v)->intersect($existingPhotos)->values();
        if ($existingPhotos->count() - $removePhotos->count() + count($photos) > self::MAX_PHOTOS) {
            self::fail('photos', 'An activity can have at most ' . self::MAX_PHOTOS . ' photos.');
        }

        $now = NominationService::now();
        $row = [
            'title'                 => trim((string) $data['title']),
            'category'              => $data['category'] ?? null,
            'start_at'              => $start,
            'end_at'                => $end,
            'venue'                 => isset($data['venue']) ? trim((string) $data['venue']) : null,
            'description'           => $data['description'] ?? null,
            'main_goal'             => $data['main_goal'] ?? null,
            'arrangements'          => $data['arrangements'] ?? null,
            'expected_participants' => isset($data['expected_participants']) && $data['expected_participants'] !== '' ? (int) $data['expected_participants'] : null,
            'staff_volunteers'      => (int) ($data['staff_volunteers'] ?? 0),
            'outcome_note'          => $data['outcome_note'] ?? ($existing->outcome_note ?? null),
            'allow_join'            => $allowJoin ? 1 : 0,
            'auto_approve'          => $allowJoin && ! empty($data['auto_approve']) ? 1 : 0,
            'max_participants'      => $allowJoin && ! empty($data['max_participants']) ? (int) $data['max_participants'] : null,
            'join_close_at'         => $joinClose,
            'who_can_join'          => array_key_exists($data['who_can_join'] ?? '', self::WHO_CAN_JOIN) ? $data['who_can_join'] : 'COURSE',
            'updated_by'            => $userPk,
        ];

        $stored  = [];
        $changed = [];
        $justPublished = false;
        try {
            $activityPk = DB::transaction(function () use ($existing, $row, $coursePk, $bodyPk, $studentPk, $publish, $now, $userPk, $organisers, $participants, $removePhotos, $photos, $spot, $creatorPk, &$stored, &$changed, &$justPublished) {
                if ($existing) {
                    $locked = DB::table('society_activity')->where('pk', $existing->pk)->lockForUpdate()->first();
                    $update = $row;
                    if ($publish && $locked->status !== 'PUBLISHED') {
                        // BR-M3: the organising house is the creator's House when it is published.
                        $justPublished = true;
                        $update += ['status' => 'PUBLISHED', 'published_at' => $now,
                            'organising_house_group_pk' => self::houseGroupOf((int) $locked->created_by_student_pk, (int) $locked->course_master_pk)];
                    }
                    if ($locked->status === 'PUBLISHED') {
                        $changed = self::logChanges($locked, $update, $studentPk, $userPk, $now);
                    }
                    DB::table('society_activity')->where('pk', $locked->pk)->update($update);
                    $activityPk = (int) $locked->pk;
                } else {
                    $justPublished = $publish;
                    $activityPk = (int) DB::table('society_activity')->insertGetId($row + [
                        'course_master_pk'      => $coursePk,
                        'election_body_pk'      => $bodyPk,
                        'created_by_student_pk' => $creatorPk,
                        'status'                => $publish ? 'PUBLISHED' : 'DRAFT',
                        'published_at'          => $publish ? $now : null,
                        'organising_house_group_pk' => $publish ? self::houseGroupOf($creatorPk, $coursePk) : null,
                        'created_by'            => $userPk,
                    ], 'pk');
                }

                self::syncOrganisers($activityPk, $organisers->all());
                self::syncParticipants($activityPk, $participants->all(), $studentPk, $now, $existing && $existing->status === 'PUBLISHED', $userPk);
                foreach ($spot as $p) {
                    DB::table('society_activity_participant')->insert([
                        'society_activity_pk' => $activityPk, 'student_pk' => $p, 'source' => 'ON_THE_SPOT',
                        'added_by_student_pk' => $studentPk, 'added_at' => $now, 'live_key' => "{$activityPk}:{$p}",
                    ]);
                    DB::table('society_activity_change_log')->insert(['society_activity_pk' => $activityPk, 'changed_by' => $userPk, 'changed_by_student_pk' => $studentPk,
                        'changed_at' => $now, 'field' => 'participant_on_the_spot', 'old_value' => null, 'new_value' => (string) $p]);
                }

                if ($removePhotos->isNotEmpty()) {
                    $gone = DB::table('society_activity_photo')->whereIn('pk', $removePhotos)->pluck('path');
                    DB::table('society_activity_photo')->whereIn('pk', $removePhotos)->delete();
                    DB::afterCommit(fn () => Storage::disk(self::DISK)->delete($gone->all()));
                }
                $order = (int) DB::table('society_activity_photo')->where('society_activity_pk', $activityPk)->max('sort_order');
                foreach ($photos as $file) {
                    $path = $file->store("society_activities/{$coursePk}/{$activityPk}", self::DISK);
                    if (! $path) {
                        throw new \RuntimeException('A photo could not be saved.');
                    }
                    $stored[] = $path;
                    DB::table('society_activity_photo')->insert([
                        'society_activity_pk' => $activityPk,
                        'path'                => $path,
                        'original_name'       => mb_substr((string) $file->getClientOriginalName(), 0, 255),
                        'sort_order'          => ++$order,
                        'created_by'          => $userPk,
                    ]);
                }

                return $activityPk;
            });
        } catch (\Throwable $e) {
            // The rows rolled back; the files written before the failure go too.
            if ($stored) {
                Storage::disk(self::DISK)->delete($stored);
            }
            throw $e;
        }

        if ($spot->isNotEmpty()) {
            SocietyActivityJoinService::notifyAddedOnTheSpot($activityPk, $spot->all());
        }
        if ($justPublished) {
            SocietyActivityAnnouncer::published($activityPk);
        }
        if ($changed) {
            // The OTs just added on the spot were told above.
            SocietyActivityJoinService::notifyChanged($activityPk, $changed, $studentPk, $spot->all());
        }
        $saved = self::find($activityPk);
        $saved->spotAdded = $spot->all();

        return $saved;
    }

    /** I-03: join requests have closed (the close time, or the start, has passed). */
    public static function joinClosed(object $a): bool
    {
        if ($a->status !== 'PUBLISHED' || ! $a->allow_join) {
            return false;
        }
        $now = NominationService::now();

        return ($a->join_close_at && $now->gte(NominationService::at($a->join_close_at)))
            || ($a->start_at && $now->gte(NominationService::at($a->start_at)));
    }

    /** I-04: OTs can be added on the spot after the close or, without requests, from the start. */
    public static function spotOpen(object $a): bool
    {
        if ($a->status !== 'PUBLISHED') {
            return false;
        }

        return $a->allow_join ? self::joinClosed($a) : ($a->start_at && NominationService::now()->gte(NominationService::at($a->start_at)));
    }

    /** E-22: hide from Explore, with a reason, logged; or show again. */
    public static function setHidden(int $pk, bool $hide, ?string $reason, ?int $userPk): object
    {
        return DB::transaction(function () use ($pk, $hide, $reason, $userPk) {
            $a = DB::table('society_activity')->where('pk', $pk)->lockForUpdate()->first();
            if (! $a || $a->status !== 'PUBLISHED') {
                self::fail('activity', 'Only a published activity can be hidden.');
            }
            if ($hide === (bool) $a->hidden_at) {
                self::fail('activity', $hide ? 'This activity is already hidden.' : 'This activity is not hidden.');
            }
            $now = NominationService::now();
            if ($hide) {
                $reason = trim((string) $reason);
                if ($reason === '') {
                    self::fail('reason', 'Give the reason for hiding this activity.');
                }
                DB::table('society_activity')->where('pk', $pk)->update(['hidden_at' => $now, 'hidden_by' => $userPk, 'hidden_reason' => mb_substr($reason, 0, 500)]);
            } else {
                DB::table('society_activity')->where('pk', $pk)->update(['hidden_at' => null, 'hidden_by' => null, 'hidden_reason' => null]);
            }
            DB::table('society_activity_change_log')->insert([
                'society_activity_pk' => $pk, 'changed_by' => $userPk, 'changed_at' => $now,
                'field' => $hide ? 'hidden' : 'shown', 'old_value' => null, 'new_value' => $hide ? $reason : null,
            ]);

            return self::find($pk);
        });
    }

    // ------------------------------------------------------------------ internals

    private static function publicColumns(): array
    {
        return ['a.pk', 'a.course_master_pk', 'a.election_body_pk', 'a.created_by_student_pk', 'a.title', 'a.category', 'a.start_at', 'a.end_at',
            'a.venue', 'a.description', 'a.status', 'a.published_at', 'a.hidden_at', 'a.staff_volunteers', 'a.allow_join', 'a.auto_approve',
            'a.max_participants', 'a.join_close_at', 'a.who_can_join', 'b.name as body_name', 'b.kind as body_kind'];
    }

    /** List rows to what the screens show: state, times, the creator and the took-part count. */
    private static function cards(Collection $rows): Collection
    {
        if ($rows->isEmpty()) {
            return collect();
        }
        $pks     = $rows->pluck('pk')->map(fn ($p) => (int) $p)->all();
        $now     = NominationService::now();
        $counts  = self::tookPartCounts($pks);
        $orgs    = DB::table('society_activity_organiser')->whereIn('society_activity_pk', $pks)->get()->groupBy('society_activity_pk');
        $creators = NominationService::students($rows->pluck('created_by_student_pk')->map(fn ($p) => (int) $p)
            ->merge($orgs->flatten()->pluck('student_pk')->map(fn ($p) => (int) $p))->unique()->values()->all());
        $covers  = DB::table('society_activity_photo')->whereIn('society_activity_pk', $pks)->orderBy('sort_order')->orderBy('pk')->get(['society_activity_pk', 'path'])
            ->groupBy('society_activity_pk')->map(fn ($g) => $g->first()->path);

        return $rows->map(function ($r) use ($now, $counts, $orgs, $creators, $covers) {
            $creator = $creators[(int) $r->created_by_student_pk] ?? null;
            $team = collect([$creator])->merge(collect($orgs[$r->pk] ?? [])->map(fn ($o) => $creators[(int) $o->student_pk] ?? null))->filter()->values();
            $start = $r->start_at ? NominationService::at($r->start_at) : null;
            $end   = $r->end_at ? NominationService::at($r->end_at) : null;
            $state = self::state($r, $now);

            return (object) [
                'pk'          => (int) $r->pk,
                'coursePk'    => (int) $r->course_master_pk,
                'bodyPk'      => (int) $r->election_body_pk,
                'body'        => self::bodyLabel($r->body_name, $r->body_kind ?? null),
                'title'       => (string) $r->title,
                'category'    => $r->category,
                'categoryLabel' => self::CATEGORIES[$r->category] ?? '',
                'start'       => $start,
                'end'         => $end,
                'venue'       => (string) $r->venue,
                'description' => (string) $r->description,
                'status'      => (string) $r->status,
                'state'       => $state,
                'stateLabel'  => self::STATE_LABELS[$state],
                'tag'         => self::STATE_TAGS[$state],
                'locked'      => self::locked($r, $now),
                'icon'        => self::ICONS[$r->category] ?? 'bi-stars',
                'publishedAt' => $r->published_at ? NominationService::at($r->published_at) : null,
                'hidden'      => (bool) $r->hidden_at,
                'creatorPk'   => (int) $r->created_by_student_pk,
                'creator'     => $creator,
                'team'        => $team,
                'cover'       => isset($covers[$r->pk]) ? PhotoThumbnail::url($covers[$r->pk]) : null,
                'tookPart'    => $counts[(int) $r->pk] ?? 0,
                'staff'       => (int) $r->staff_volunteers,
                'allowJoin'   => (bool) $r->allow_join,
                'autoApprove' => (bool) $r->auto_approve,
                'maxParticipants' => $r->max_participants !== null ? (int) $r->max_participants : null,
                'joinCloseAt' => $r->join_close_at ? NominationService::at($r->join_close_at) : null,
                'whoCanJoin'  => (string) ($r->who_can_join ?? 'COURSE'),
            ];
        });
    }

    /** @return array<int, int> activity pk => OTs who took part (organisers and participants, each once) */
    private static function tookPartCounts(array $pks): array
    {
        if (! $pks) {
            return [];
        }
        $people = DB::table('society_activity_participant')->whereIn('society_activity_pk', $pks)->whereNull('removed_at')->get(['society_activity_pk', 'student_pk'])
            ->concat(DB::table('society_activity_organiser')->whereIn('society_activity_pk', $pks)->get(['society_activity_pk', 'student_pk']))
            ->concat(DB::table('society_activity')->whereIn('pk', $pks)->get(['pk as society_activity_pk', 'created_by_student_pk as student_pk']));

        return $people->groupBy('society_activity_pk')->map(fn ($g) => $g->pluck('student_pk')->map(fn ($p) => (int) $p)->unique()->count())
            ->mapWithKeys(fn ($n, $k) => [(int) $k => $n])->all();
    }

    /** @return int[] the creator, then the co-organisers */
    private static function organiserPks(int $activityPk): array
    {
        $creator = (int) DB::table('society_activity')->where('pk', $activityPk)->value('created_by_student_pk');

        return collect([$creator])->merge(DB::table('society_activity_organiser')->where('society_activity_pk', $activityPk)->orderBy('pk')->pluck('student_pk')->map(fn ($p) => (int) $p))
            ->filter()->unique()->values()->all();
    }

    /** E-04: creator and co-organisers with their post in the body. */
    private static function conductedBy(object $row): Collection
    {
        $pks    = self::organiserPks((int) $row->pk);
        $people = NominationService::students($pks);
        $posts  = DB::table('office_bearer_assignment as a')
            ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->where('r.election_body_pk', $row->election_body_pk)->where('a.person_type', 'OT')->whereIn('a.student_pk', $pks)
            ->orderByRaw("CASE a.status WHEN 'ACTIVE' THEN 0 ELSE 1 END")->get(['a.student_pk', 'r.title'])
            ->unique('student_pk')->mapWithKeys(fn ($r) => [(int) $r->student_pk => (string) $r->title]);

        return collect($pks)->map(fn ($pk) => isset($people[$pk]) ? (object) [
            'pk' => $pk, 'name' => $people[$pk]->name, 'code' => $people[$pk]->code, 'photo' => $people[$pk]->photo,
            'position' => $posts[$pk] ?? 'Office bearer', 'creator' => $pk === (int) $row->created_by_student_pk,
        ] : null)->filter()->values();
    }

    /** The OT's House (group pk) in a course, or null. */
    public static function houseGroupOf(int $studentPk, int $coursePk): ?int
    {
        $pk = DB::table('student_course_group_map as m')
            ->join('group_type_master_course_master_map as g', 'g.pk', '=', 'm.group_type_master_course_master_map_pk')
            ->join('course_group_type_master as t', 't.pk', '=', 'g.type_name')
            ->where('g.course_name', $coursePk)->where('m.active_inactive', 1)->where('m.student_master_pk', $studentPk)
            ->whereRaw('LOWER(t.type_name) LIKE ?', ['%house%'])
            ->value('g.pk');

        return $pk ? (int) $pk : null;
    }

    /** @return array<int, string> student pk => House name in the course */
    private static function houses(array $pks, int $coursePk): array
    {
        if (! $pks) {
            return [];
        }

        return DB::table('student_course_group_map as m')
            ->join('group_type_master_course_master_map as g', 'g.pk', '=', 'm.group_type_master_course_master_map_pk')
            ->join('course_group_type_master as t', 't.pk', '=', 'g.type_name')
            ->where('g.course_name', $coursePk)->where('m.active_inactive', 1)->whereIn('m.student_master_pk', $pks)
            ->whereRaw('LOWER(t.type_name) LIKE ?', ['%house%'])
            ->get(['m.student_master_pk', 'g.group_name'])
            ->mapWithKeys(fn ($r) => [(int) $r->student_master_pk => (string) $r->group_name])->all();
    }

    private static function participantRow(?object $p, string $house, string $role, string $source, $addedAt): object
    {
        return (object) [
            'pk'     => $p->pk ?? null,
            'name'   => $p->name ?? '',
            'code'   => $p->code ?? '',
            'photo'  => $p->photo ?? null,
            'house'  => $house,
            'role'   => $role,
            'source' => $source,
            'sourceLabel' => [
                'ORGANISER'        => 'Organiser',
                'ADDED_BY_CREATOR' => 'Added by the organiser',
                'JOIN_REQUEST'     => 'Join request',
                'AUTO_JOINED'      => 'Auto-joined',
                'ON_THE_SPOT'      => 'Added on the spot',
            ][$source] ?? $source,
            'addedAt' => $addedAt ? NominationService::at((string) $addedAt) : null,
        ];
    }

    private static function syncOrganisers(int $activityPk, array $pks): void
    {
        $have = DB::table('society_activity_organiser')->where('society_activity_pk', $activityPk)->pluck('student_pk')->map(fn ($p) => (int) $p);
        $gone = $have->diff($pks);
        if ($gone->isNotEmpty()) {
            DB::table('society_activity_organiser')->where('society_activity_pk', $activityPk)->whereIn('student_pk', $gone)->delete();
        }
        foreach (collect($pks)->diff($have) as $pk) {
            DB::table('society_activity_organiser')->insert(['society_activity_pk' => $activityPk, 'student_pk' => $pk]);
        }
    }

    /**
     * The creator's list of participants: add the new ones, mark the dropped ones removed.
     * OTs who joined through a request (Feature F) are never dropped by the form.
     */
    private static function syncParticipants(int $activityPk, array $pks, ?int $byStudentPk, Carbon $now, bool $log, ?int $userPk): void
    {
        $live = DB::table('society_activity_participant')->where('society_activity_pk', $activityPk)->whereNull('removed_at')->get();
        $livePks = $live->pluck('student_pk')->map(fn ($p) => (int) $p);

        foreach ($live as $p) {
            if ($p->source === 'ADDED_BY_CREATOR' && ! in_array((int) $p->student_pk, $pks, true)) {
                DB::table('society_activity_participant')->where('pk', $p->pk)->update(['removed_at' => $now, 'live_key' => null]);
                if ($log) {
                    DB::table('society_activity_change_log')->insert(['society_activity_pk' => $activityPk, 'changed_by' => $userPk, 'changed_by_student_pk' => $byStudentPk,
                        'changed_at' => $now, 'field' => 'participant_removed', 'old_value' => (string) $p->student_pk, 'new_value' => null]);
                }
            }
        }
        foreach (collect($pks)->diff($livePks) as $pk) {
            DB::table('society_activity_participant')->insert([
                'society_activity_pk' => $activityPk,
                'student_pk'          => $pk,
                'source'              => 'ADDED_BY_CREATOR',
                'added_by_student_pk' => $byStudentPk,
                'added_at'            => $now,
                'live_key'            => "{$activityPk}:{$pk}",
            ]);
            if ($log) {
                DB::table('society_activity_change_log')->insert(['society_activity_pk' => $activityPk, 'changed_by' => $userPk, 'changed_by_student_pk' => $byStudentPk,
                    'changed_at' => $now, 'field' => 'participant_added', 'old_value' => null, 'new_value' => (string) $pk]);
            }
        }
    }

    /**
     * I-07: one row per field changed on a published activity.
     *
     * @return list<string> the fields that changed
     */
    private static function logChanges(object $before, array $after, ?int $studentPk, ?int $userPk, Carbon $now): array
    {
        $changed = [];
        $fields = ['title', 'category', 'start_at', 'end_at', 'venue', 'description', 'main_goal', 'arrangements', 'expected_participants',
            'staff_volunteers', 'outcome_note', 'allow_join', 'auto_approve', 'max_participants', 'join_close_at', 'who_can_join'];
        foreach ($fields as $f) {
            if (! array_key_exists($f, $after)) {
                continue;
            }
            $old = $before->{$f} === null ? null : (string) $before->{$f};
            $new = $after[$f] === null ? null : (string) $after[$f];
            if (in_array($f, ['start_at', 'end_at', 'join_close_at'], true)) {
                $old = $old ? Carbon::parse($old)->format('Y-m-d H:i') : null;
                $new = $new ? Carbon::parse($new)->format('Y-m-d H:i') : null;
            }
            if ($old !== $new) {
                DB::table('society_activity_change_log')->insert([
                    'society_activity_pk' => $before->pk, 'changed_by' => $userPk, 'changed_by_student_pk' => $studentPk,
                    'changed_at' => $now, 'field' => $f, 'old_value' => $old, 'new_value' => $new,
                ]);
                $changed[] = $f;
            }
        }

        return $changed;
    }

    /** I-07: the change log, newest first, with names. */
    private static function changes(int $activityPk): Collection
    {
        $rows = DB::table('society_activity_change_log')->where('society_activity_pk', $activityPk)->orderByDesc('changed_at')->orderByDesc('pk')->get();
        $students = NominationService::students($rows->pluck('changed_by_student_pk')->filter()
            ->merge($rows->whereIn('field', ['participant_added', 'participant_removed', 'participant_left', 'participant_on_the_spot'])->flatMap(fn ($r) => [$r->old_value, $r->new_value]))
            ->filter()->map(fn ($p) => (int) $p)->unique()->values()->all());
        $users = DB::table('user_credentials')->whereIn('pk', $rows->pluck('changed_by')->filter()->unique())->get(['pk', 'first_name', 'last_name'])
            ->mapWithKeys(fn ($u) => [(int) $u->pk => trim($u->first_name . ' ' . $u->last_name)]);

        $label = fn ($r, $v) => in_array($r->field, ['participant_added', 'participant_removed', 'participant_left', 'participant_on_the_spot'], true) && $v
            ? ($students[(int) $v]->name ?? $v) . (isset($students[(int) $v]) && $students[(int) $v]->code ? ' (' . $students[(int) $v]->code . ')' : '')
            : $v;

        return $rows->map(fn ($r) => (object) [
            'at'    => NominationService::at((string) $r->changed_at),
            'by'    => $r->changed_by_student_pk ? ($students[(int) $r->changed_by_student_pk]->name ?? '') : ($users[(int) $r->changed_by] ?? ''),
            'field' => [
                'participant_added' => 'OT added', 'participant_removed' => 'OT removed', 'participant_left' => 'OT left', 'participant_on_the_spot' => 'OT added on the spot', 'hidden' => 'Hidden from Explore', 'shown' => 'Shown in Explore again',
                'start_at' => 'Start', 'end_at' => 'End', 'join_close_at' => 'Join requests close', 'main_goal' => 'Main goal',
                'outcome_note' => 'Outcome', 'max_participants' => 'Maximum participants', 'who_can_join' => 'Who can ask to join',
                'expected_participants' => 'Expected participants', 'staff_volunteers' => 'Staff volunteers', 'allow_join' => 'Let OTs ask to join',
                'auto_approve' => 'Auto-approve', 'arrangements' => 'Arrangements',
            ][$r->field] ?? ucfirst(str_replace('_', ' ', $r->field)),
            'old'   => $label($r, $r->old_value),
            'new'   => $label($r, $r->new_value),
        ]);
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
