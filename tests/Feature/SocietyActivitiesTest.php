<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ClubSociety\ActivityParticipationReport as Participation;
use App\Services\ClubSociety\AppointmentOrderService as Orders;
use App\Services\ClubSociety\SocietyActivityService as Activities;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\PublishedElectionFixture;
use Tests\TestCase;

/**
 * BRD Addendum v1.1 Feature E: Society Activities. PublishedElectionFixture's 101st FC
 * with the order published, so the Officers' Mess and the Societies have OT office
 * bearers; a Steward is a House office bearer only.
 */
class SocietyActivitiesTest extends TestCase
{
    use PublishedElectionFixture;

    /** Slot 1 of Nanda Devi: Chief Steward, a House post only. */
    private const STEWARD = 3101;

    /** Slot 17 of Nanda Devi: a Steward nominee below the seat limit, so no post at all. */
    private const NON_BEARER = 3117;

    protected function setUp(): void
    {
        parent::setUp();
        // Mail needs a sender; the array mailer keeps what was sent (see mails()).
        config(['mail.from.address' => 'sargam@example.test']);
        $this->bootElection();
        (include database_path('migrations/society/2026_12_08_000029_create_society_activity_tables.php'))->up();
        (include database_path('migrations/society/2026_12_10_000032_add_organising_house_to_society_activity.php'))->up();
        (include database_path('migrations/society/2026_12_10_000034_add_announced_at_to_society_activity.php'))->up();
        Schema::table('user_credentials', function ($t) {
            $t->string('user_id')->nullable();
            $t->string('user_category')->nullable();
        });
        Storage::fake('public');

        $this->drawHouses();
        $this->drawSocieties();
        $this->saveOrder();
        Orders::publish(self::FC, 1);
        $this->travelTo(Carbon::parse('2026-10-01 10:00', 'Asia/Kolkata'));
    }

    protected function tearDown(): void
    {
        $this->shutElection();
        parent::tearDown();
    }

    /** @return array<int, object{student:int, body:int, name:string}> the OT office bearers of the Societies */
    private function bearers(): array
    {
        return DB::table('office_bearer_assignment as a')
            ->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->join('election_body as b', 'b.pk', '=', 'r.election_body_pk')
            ->where('a.person_type', 'OT')->where('a.status', 'ACTIVE')->where('b.kind', 'SOCIETY')
            ->orderBy('b.pk')->orderBy('a.pk')
            ->get(['a.student_pk as student', 'b.pk as body', 'b.name'])
            ->map(fn ($r) => (object) ['student' => (int) $r->student, 'body' => (int) $r->body, 'name' => (string) $r->name])
            ->all();
    }

    /** Two office bearers of the same body. */
    private function pair(): array
    {
        $byBody = collect($this->bearers())->groupBy('body')->first(fn ($g) => $g->count() >= 2);
        $this->assertNotNull($byBody, 'the fixture has a body with two OT office bearers');

        return [$byBody[0], $byBody[1]];
    }

    private function asOt(int $studentPk): self
    {
        $user = (new User())->forceFill(['pk' => 9000 + $studentPk, 'user_id' => $studentPk, 'user_category' => 'S']);
        Auth::setUser($user);
        $this->actingAs($user);

        return $this;
    }

    private function asAdmin(): self
    {
        $user = (new User())->forceFill(['pk' => 1, 'user_id' => 1, 'user_category' => 'E']);
        Auth::setUser($user);
        $this->actingAs($user);

        return $this;
    }

    private function full(int $bodyPk, array $over = []): array
    {
        return array_merge([
            'body'         => $bodyPk,
            'action'       => 'publish',
            'title'        => 'Blood Donation Camp',
            'category'     => 'SOCIAL_SERVICE',
            'date'         => '2026-10-15',
            'start_time'   => '09:30',
            'end_time'     => '13:30',
            'venue'        => 'LBSNAA Dispensary',
            'description'  => 'A blood donation camp with the District Hospital blood bank.',
            'main_goal'    => 'Collect at least 40 units before the Dussehra holidays.',
            'arrangements' => 'Medical team from the District Hospital; six donor beds.',
            'participants' => [3104, 3204],
            'staff_volunteers' => 3,
        ], $over);
    }

    public function test_my_society_activities_is_for_house_and_society_office_bearers_only_and_the_menu_follows_the_appointment(): void
    {
        [$sec] = $this->pair();

        $this->asOt(self::NON_BEARER)->get(route('club.society.my_activities.index'))->assertForbidden();
        $this->asOt(self::STEWARD)->get(route('club.society.my_activities.index'))->assertOk()->assertSee('Nanda Devi House');
        $this->asOt($sec->student)->get(route('club.society.my_activities.index'))
            ->assertOk()->assertSee($sec->name)->assertSee('Post Activity');

        // E-01: the permission is held by exactly the office bearers now (only the Societies' have logins here).
        $permission = DB::table('permissions')->insertGetId(['name' => Activities::MENU_PERMISSION, 'guard_name' => 'web']);
        foreach (array_merge([self::NON_BEARER], array_column($this->bearers(), 'student')) as $i => $student) {
            DB::table('user_credentials')->insert(['pk' => 500 + $i, 'user_id' => (string) $student, 'user_category' => 'S']);
        }
        DB::table('model_has_permissions')->insert(['permission_id' => $permission, 'model_type' => (new User())->getMorphClass(), 'model_id' => 500]); // an OT with no post: wrong
        Activities::syncOfficeBearerAccess();

        $holders = DB::table('model_has_permissions')->where('permission_id', $permission)->pluck('model_id')->map(fn ($p) => (int) $p)->sort()->values()->all();
        $expected = DB::table('user_credentials')->whereIn('user_id', collect($this->bearers())->pluck('student')->unique()->map(fn ($p) => (string) $p))->pluck('pk')->map(fn ($p) => (int) $p)->sort()->values()->all();
        $this->assertNotEmpty($expected);
        $this->assertSame($expected, $holders);

        // The OT leaves the post: the permission goes with it.
        DB::table('office_bearer_assignment')->where('student_pk', $sec->student)->where('status', 'ACTIVE')->update(['status' => 'ENDED']);
        Activities::syncOfficeBearerAccess();
        $userPk = (int) DB::table('user_credentials')->where('user_id', (string) $sec->student)->value('pk');
        $this->assertFalse(DB::table('model_has_permissions')->where('permission_id', $permission)->where('model_id', $userPk)->exists());
        $this->asOt($sec->student)->get(route('club.society.my_activities.index'))->assertForbidden();
    }

    public function test_a_non_bearer_is_refused_and_the_menu_put_right_without_any_schema_lookup(): void
    {
        // PR #427 F-009: the 403 path runs the sync, which looked the schema up four times.
        $permission = DB::table('permissions')->insertGetId(['name' => Activities::MENU_PERMISSION, 'guard_name' => 'web']);
        [$a, $b] = collect($this->bearers())->pluck('student')->unique()->values()->take(2)->all();
        DB::table('user_credentials')->insert([
            ['pk' => 701, 'user_id' => (string) self::NON_BEARER, 'user_category' => 'S'],
            ['pk' => 702, 'user_id' => (string) $a, 'user_category' => 'S'],
            // $b has no category-S login, so the uncategorised-login lookup runs too; this
            // fixture's user_credentials has no email_id column, so only 702 can be granted.
            ['pk' => 703, 'user_id' => (string) $b, 'user_category' => ''],
        ]);
        DB::table('model_has_permissions')->insert(['permission_id' => $permission, 'model_type' => (new User())->getMorphClass(), 'model_id' => 701]);

        $schemaQueries = [];
        DB::listen(function ($q) use (&$schemaQueries) {
            if (preg_match('/sqlite_master|sqlite_schema|pragma|information_schema/i', $q->sql)) {
                $schemaQueries[] = $q->sql;
            }
        });

        $this->asOt(self::NON_BEARER)->get(route('club.society.my_activities.index'))->assertForbidden();

        $this->assertSame([], $schemaQueries);
        $holders = DB::table('model_has_permissions')->where('permission_id', $permission)->pluck('model_id')->map(fn ($p) => (int) $p)->all();
        $this->assertSame([702], $holders, 'the stale grant goes, the bearer gets theirs');
    }

    public function test_the_menu_also_goes_to_an_office_bearer_whose_only_login_is_uncategorised_as_the_ot_identity_rule_allows(): void
    {
        Schema::table('user_credentials', fn ($t) => $t->string('email_id')->nullable());
        $permission = DB::table('permissions')->insertGetId(['name' => Activities::MENU_PERMISSION, 'guard_name' => 'web']);
        [$a, $b, $c, $d] = collect($this->bearers())->pluck('student')->unique()->values()->take(4)->all();
        $this->assertNotNull($d, 'the fixture has four OT society office bearers');

        DB::table('user_credentials')->insert([
            ['pk' => 601, 'user_id' => (string) $a, 'user_category' => 'S',  'email_id' => null],
            // B signs in only with an uncategorised login carrying their own email: granted.
            ['pk' => 602, 'user_id' => (string) $b, 'user_category' => null, 'email_id' => " OT{$b}@example.test "],
            // C's uncategorised login has someone else's email: not theirs, not granted.
            ['pk' => 603, 'user_id' => (string) $c, 'user_category' => '',   'email_id' => 'someone@example.test'],
            // D has a category-S login: that one is granted, the uncategorised one is not.
            ['pk' => 604, 'user_id' => (string) $d, 'user_category' => 'S',  'email_id' => null],
            ['pk' => 605, 'user_id' => (string) $d, 'user_category' => '',   'email_id' => "ot{$d}@example.test"],
            // This OT holds no post at all.
            ['pk' => 606, 'user_id' => (string) self::NON_BEARER, 'user_category' => '', 'email_id' => 'ot' . self::NON_BEARER . '@example.test'],
            // Another category's login whose user_id equals a bearer's pk is an employee, never the OT.
            ['pk' => 607, 'user_id' => (string) $b, 'user_category' => 'E', 'email_id' => "ot{$b}@example.test"],
        ]);
        Activities::syncOfficeBearerAccess();

        $holders = DB::table('model_has_permissions')->where('permission_id', $permission)->pluck('model_id')->map(fn ($p) => (int) $p)->sort()->values()->all();
        $this->assertSame([601, 602, 604], $holders);

        // The same login is the one auth_student_master_pk() reads as B, so the screen opens for them.
        $user = (new User())->forceFill(['pk' => 602, 'user_id' => (string) $b, 'user_category' => null, 'email_id' => "ot{$b}@example.test"]);
        Auth::setUser($user);
        $this->actingAs($user)->withSession(['user_roles' => ['Student-OT']]);
        $this->assertSame((string) $b, auth_student_master_pk());
        $this->get(route('club.society.my_activities.index'))->assertOk();
    }

    public function test_a_query_error_on_the_uncategorised_login_lookup_changes_no_grant_and_is_logged_unless_the_column_is_missing(): void
    {
        // PR #427 F-010: only a missing email_id column falls back to the category-S logins.
        Schema::table('user_credentials', fn ($t) => $t->string('email_id')->nullable());
        $permission = DB::table('permissions')->insertGetId(['name' => Activities::MENU_PERMISSION, 'guard_name' => 'web']);
        [$a, $b] = collect($this->bearers())->pluck('student')->unique()->values()->take(2)->all();
        DB::table('user_credentials')->insert([
            ['pk' => 801, 'user_id' => (string) $a, 'user_category' => 'S',  'email_id' => null],
            ['pk' => 802, 'user_id' => (string) $b, 'user_category' => null, 'email_id' => "ot{$b}@example.test"],
        ]);
        $holders = fn () => DB::table('model_has_permissions')->where('permission_id', $permission)->orderBy('model_id')
            ->pluck('model_id')->map(fn ($p) => (int) $p)->all();

        Activities::syncOfficeBearerAccess();
        $this->assertSame([801, 802], $holders(), 'both bearers are granted');

        $error = null;
        DB::connection()->beforeExecuting(function ($sql, $bindings) use (&$error) {
            if ($error && str_contains($sql, 'user_credentials') && preg_match('/"user_category" is null/i', $sql)) {
                $pdo = new \PDOException($error[2]);
                $pdo->errorInfo = $error;
                throw new QueryException($sql, $bindings, $pdo);
            }
        });
        $logged = [];
        Log::listen(function ($e) use (&$logged) {
            $logged[] = $e->message;
        });

        // Any other error (here a lock wait timeout): the grants stay and the sync's failure is logged.
        $error = ['HY000', 1205, 'Lock wait timeout exceeded; try restarting transaction'];
        Activities::syncOfficeBearerAccess();
        $this->assertSame([801, 802], $holders());
        $this->assertSame(['club_society.activity_access_sync_failed'], $logged);

        // A missing email_id column (MySQL 1054): only the category-S login keeps it, and that is logged.
        $logged = [];
        $error = ['42S22', 1054, "Unknown column 'email_id' in 'field list'"];
        Activities::syncOfficeBearerAccess();
        $this->assertSame([801], $holders());
        $this->assertSame(['club_society.activity_access_email_column_missing'], $logged);
    }

    public function test_migration_000030_grants_the_office_bearers_by_its_own_frozen_query_and_only_adds(): void
    {
        $file = database_path('migrations/society/2026_12_08_000030_add_society_activities_sidebar_menus.php');
        $this->assertStringNotContainsString('App\\Services\\ClubSociety', file_get_contents($file), 'the grant calls no Club/Society service');

        Schema::table('user_credentials', fn ($t) => $t->string('email_id')->nullable());
        $permission = DB::table('permissions')->insertGetId(['name' => Activities::MENU_PERMISSION, 'guard_name' => 'web']);
        [$a, $b, $c] = collect($this->bearers())->pluck('student')->unique()->values()->take(3)->all();
        DB::table('user_credentials')->insert([
            ['pk' => 701, 'user_id' => (string) $a, 'user_category' => 'S',  'email_id' => null],
            ['pk' => 702, 'user_id' => (string) $b, 'user_category' => null, 'email_id' => "ot{$b}@example.test"],
            ['pk' => 703, 'user_id' => (string) $c, 'user_category' => '',   'email_id' => 'someone@example.test'],
            ['pk' => 704, 'user_id' => (string) self::NON_BEARER, 'user_category' => 'S', 'email_id' => null],
        ]);
        // An administrator's grant to a non-bearer: a migration that only adds keeps it.
        DB::table('model_has_permissions')->insert(['permission_id' => $permission, 'model_type' => 'App\\Models\\User', 'model_id' => 704]);

        $grant = new \ReflectionMethod($migration = include $file, 'grantOfficeBearers');
        $grant->setAccessible(true);
        $grant->invoke($migration);
        $grant->invoke($migration); // idempotent

        $holders = fn () => DB::table('model_has_permissions')->where('permission_id', $permission)->orderBy('model_id')->pluck('model_id')->map(fn ($p) => (int) $p)->all();
        $this->assertSame([701, 702, 704], $holders());
        $this->assertSame((new User())->getMorphClass(), DB::table('model_has_permissions')->where('model_id', 701)->value('model_type'));

        // The service, which also removes, agrees on who the office bearers' logins are.
        Activities::syncOfficeBearerAccess();
        $this->assertSame([701, 702], $holders());
    }

    public function test_a_house_office_bearer_posts_for_their_own_house_only_and_holds_the_menu(): void
    {
        $house = (int) $this->body('Nanda Devi')->pk;
        $other = (int) $this->body('Kangchendjunga')->pk;
        $this->assertFalse(DB::table('office_bearer_assignment')->where('student_pk', self::NON_BEARER)->where('status', 'ACTIVE')->exists(), 'the fixture leaves slot 17 without a post');

        $this->asOt(self::STEWARD)->post(route('club.society.my_activities.store'), $this->full($house, ['participants' => [3104]]))
            ->assertSessionHasNoErrors()->assertRedirect(route('club.society.my_activities.index', ['body' => $house]));
        $a = DB::table('society_activity')->first();
        $this->assertSame([$house, 'PUBLISHED', self::STEWARD], [(int) $a->election_body_pk, $a->status, (int) $a->created_by_student_pk]);
        $this->asOt(self::STEWARD)->post(route('club.society.my_activities.store'), $this->full($other))->assertForbidden();

        // Every OT sees it in Explore, under the House's own tab.
        $this->asOt(self::NON_BEARER)->get(route('club.society.activities.index'))->assertOk()->assertSee('Blood Donation Camp')->assertSee('Nanda Devi House (1)');

        // E-01: the sync gives the House office bearers the menu too.
        $permission = DB::table('permissions')->insertGetId(['name' => Activities::MENU_PERMISSION, 'guard_name' => 'web']);
        DB::table('user_credentials')->insert([
            ['pk' => 901, 'user_id' => (string) self::STEWARD, 'user_category' => 'S'],
            ['pk' => 902, 'user_id' => (string) self::NON_BEARER, 'user_category' => 'S'],
        ]);
        Activities::syncOfficeBearerAccess();
        $holders = DB::table('model_has_permissions')->where('permission_id', $permission)->pluck('model_id')->map(fn ($p) => (int) $p)->all();
        $this->assertSame([901], $holders);
    }

    public function test_migration_000035_grants_the_house_office_bearers_by_its_own_frozen_query_and_only_adds(): void
    {
        $file = database_path('migrations/society/2026_12_23_000035_grant_my_society_activities_to_house_office_bearers.php');
        $this->assertStringNotContainsString('App\\Services\\ClubSociety', file_get_contents($file), 'the grant calls no Club/Society service');

        $permission = DB::table('permissions')->insertGetId(['name' => Activities::MENU_PERMISSION, 'guard_name' => 'web']);
        $society = collect($this->bearers())->pluck('student')->first();
        DB::table('user_credentials')->insert([
            ['pk' => 911, 'user_id' => (string) self::STEWARD, 'user_category' => 'S'],
            ['pk' => 912, 'user_id' => (string) $society, 'user_category' => 'S'],
            ['pk' => 913, 'user_id' => (string) self::NON_BEARER, 'user_category' => 'S'],
        ]);
        // An administrator's grant to a non-bearer: a migration that only adds keeps it.
        DB::table('model_has_permissions')->insert(['permission_id' => $permission, 'model_type' => 'App\\Models\\User', 'model_id' => 913]);

        $migration = include $file;
        $migration->up();
        $migration->up(); // idempotent

        $holders = fn () => DB::table('model_has_permissions')->where('permission_id', $permission)->orderBy('model_id')->pluck('model_id')->map(fn ($p) => (int) $p)->all();
        $this->assertSame([911, 912, 913], $holders());

        Activities::syncOfficeBearerAccess();
        $this->assertSame([911, 912], $holders());
    }

    public function test_an_office_bearer_saves_a_draft_then_publishes_with_photos_participants_and_a_co_organiser(): void
    {
        [$sec, $other] = $this->pair();

        // A draft needs only a title and is seen by the body's office bearers only.
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), ['body' => $sec->body, 'action' => 'draft', 'title' => 'Food Distribution'])
            ->assertRedirect(route('club.society.my_activities.index', ['body' => $sec->body]));
        $draft = DB::table('society_activity')->first();
        $this->assertSame(['DRAFT', $sec->student], [$draft->status, (int) $draft->created_by_student_pk]);
        $this->asOt($other->student)->get(route('club.society.my_activities.index', ['body' => $sec->body]))->assertSee('Food Distribution');
        $this->asOt(self::STEWARD)->get(route('club.society.activities.index'))->assertDontSee('Food Distribution');
        $this->asOt(self::STEWARD)->get(route('club.society.activities.show', $draft->pk))->assertNotFound();
        // Only its creator edits it.
        $this->asOt($other->student)->get(route('club.society.my_activities.edit', $draft->pk))->assertForbidden();

        // Publishing needs every section-1, 2 and 4 field.
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $draft->pk), ['body' => $sec->body, 'action' => 'publish', 'title' => 'Food Distribution'])
            ->assertSessionHasErrors(['category', 'date', 'description', 'main_goal', 'arrangements']);
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->full($sec->body, ['end_time' => '09:00']))
            ->assertSessionHasErrors(['end_time' => 'The end time must be after the start time.']);
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->full($sec->body, ['participants' => [99999]]))
            ->assertSessionHasErrors(['participants' => 'Only OTs of this course can take part.']);
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->full($sec->body, ['co_organisers' => [self::STEWARD]]))
            ->assertSessionHasErrors('co_organisers');
        $this->asOt(self::STEWARD)->post(route('club.society.my_activities.store'), $this->full($sec->body))->assertForbidden();
        $this->flushSession(); // the fixture runs without middleware: flashed errors would not age

        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->full($sec->body, [
            'co_organisers' => [$other->student],
            'photos'        => [UploadedFile::fake()->image('camp.jpg', 800, 600), UploadedFile::fake()->image('beds.png', 800, 600)],
        ]))->assertSessionHasNoErrors()->assertSessionMissing('success');

        $a = DB::table('society_activity')->where('title', 'Blood Donation Camp')->first();
        // S4: publishing opens "Activity Published" with the participant count the Super Admin gets.
        $this->assertSame(['title' => 'Blood Donation Camp', 'participants' => 4, 'url' => route('club.society.activities.show', $a->pk)], session('sa_published'));
        $this->asOt($sec->student)->get(route('club.society.my_activities.index', ['body' => $sec->body]))
            ->assertSee('Activity Published')->assertSee('Blood Donation Camp is live')->assertSee('the 4 participants were sent to the Super Admin only', false)->assertSee('View in Explore');
        $this->flushSession();
        $this->asOt($sec->student)->get(route('club.society.my_activities.index', ['body' => $sec->body]))->assertDontSee('Activity Published');
        $this->assertSame(['PUBLISHED', '2026-10-15 09:30:00', '2026-10-15 13:30:00'], [$a->status, (string) $a->start_at, (string) $a->end_at]);
        $photos = DB::table('society_activity_photo')->where('society_activity_pk', $a->pk)->orderBy('sort_order')->pluck('path');
        $this->assertCount(2, $photos);
        Storage::disk('public')->assertExists($photos->all());
        $this->assertSame([3104, 3204], DB::table('society_activity_participant')->where('society_activity_pk', $a->pk)->orderBy('student_pk')->pluck('student_pk')->map(fn ($p) => (int) $p)->all());

        $card = Activities::explore(self::FC)->firstWhere('pk', (int) $a->pk);
        $this->assertSame(['UPCOMING', 4], [$card->state, $card->tookPart], 'creator, co-organiser and two participants');
        $this->travelTo(Carbon::parse('2026-10-15 10:00', 'Asia/Kolkata'));
        $this->assertSame('LIVE', Activities::state($a));

        // At most 10 photos in all.
        $more = array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg", 100, 100), range(1, 9));
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->full($sec->body, ['photos' => $more]))
            ->assertSessionHasErrors(['photos' => 'An activity can have at most 10 photos.']);

        $this->travelTo(Carbon::parse('2026-10-15 14:00', 'Asia/Kolkata'));
        $this->assertSame('COMPLETED', Activities::state($a));
    }

    public function test_explore_shows_only_public_fields_and_the_super_admin_sees_the_goal_and_participants_and_can_hide(): void
    {
        [$sec, $other] = $this->pair();
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->full($sec->body, ['co_organisers' => [$other->student]]))->assertSessionHasNoErrors();
        $a = DB::table('society_activity')->first();
        $participant = DB::table('student_master')->where('pk', 3204)->first();
        $participantName = trim($participant->first_name . ' ' . $participant->last_name);

        $this->travelTo(Carbon::parse('2026-10-16 10:00', 'Asia/Kolkata'));

        // E-03, E-04, NF-10: an OT sees the public sections and a count only.
        $this->asOt(self::STEWARD)->get(route('club.society.activities.index'))
            ->assertOk()->assertSee('Blood Donation Camp')->assertSee('Completed')->assertSee('4 OTs took part')->assertSee($sec->name . ' (1)');
        $this->asOt(self::STEWARD)->get(route('club.society.activities.show', $a->pk))
            ->assertOk()->assertSee('A blood donation camp')->assertSee('Conducted by')
            ->assertDontSee('Collect at least 40 units')->assertDontSee('six donor beds')->assertDontSee($participantName)
            ->assertSee('visible only to the Super Admin');
        // Its creator sees the plan and the list.
        $this->asOt($sec->student)->get(route('club.society.activities.show', $a->pk))->assertSee('Collect at least 40 units')->assertSee($participantName);

        // E-20, E-21
        $this->asAdmin()->get(route('master.society.activities.index', ['course' => self::FC]))->assertOk()->assertSee('Blood Donation Camp')->assertSee('Activities (1)');
        $this->asAdmin()->get(route('master.society.activities.index', ['course' => self::FC, 'tab' => 'summary']))->assertOk()->assertSee($sec->name);
        $this->asAdmin()->get(route('master.society.activities.show', $a->pk))
            ->assertOk()->assertSee('Collect at least 40 units')->assertSee('six donor beds')->assertSee($participantName)->assertSee('Added by the organiser');
        $download = $this->asAdmin()->get(route('master.society.activities.participants', $a->pk));
        $this->assertSame(200, $download->getStatusCode());
        $this->assertSame(200, $this->asAdmin()->get(route('master.society.activities.export', ['course' => self::FC]))->getStatusCode());

        // E-22: hide with a reason; Explore no longer shows it.
        $this->asAdmin()->post(route('master.society.activities.visibility', $a->pk), ['hide' => 1])->assertSessionHasErrors('reason');
        $this->flushSession();
        $this->asAdmin()->post(route('master.society.activities.visibility', $a->pk), ['hide' => 1, 'reason' => 'Photos break the guidelines.'])->assertSessionHasNoErrors();
        $this->asOt(self::STEWARD)->get(route('club.society.activities.index'))->assertDontSee('Blood Donation Camp');
        $this->asOt(self::STEWARD)->get(route('club.society.activities.show', $a->pk))->assertNotFound();
        $this->assertSame(['hidden', 'Photos break the guidelines.'], [
            DB::table('society_activity_change_log')->where('society_activity_pk', $a->pk)->value('field'),
            DB::table('society_activity_change_log')->where('society_activity_pk', $a->pk)->value('new_value'),
        ]);
        $this->asAdmin()->post(route('master.society.activities.visibility', $a->pk), ['hide' => 0])->assertSessionHasNoErrors();
        $this->asOt(self::STEWARD)->get(route('club.society.activities.index'))->assertSee('Blood Donation Camp');
    }

    public function test_the_creator_edits_until_the_activity_ends_and_each_change_is_logged(): void
    {
        [$sec] = $this->pair();
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->full($sec->body))->assertSessionHasNoErrors();
        $a = DB::table('society_activity')->first();

        $this->travelTo(Carbon::parse('2026-10-15 09:00', 'Asia/Kolkata')); // before it starts: the list can still change
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->full($sec->body, [
            'venue' => 'Karmashila', 'participants' => [3104, 3304], 'outcome_note' => '53 units collected (goal 40)',
        ]))->assertSessionHasNoErrors();

        $log = DB::table('society_activity_change_log')->where('society_activity_pk', $a->pk)->orderBy('pk')->get();
        $this->assertSame(['venue', 'outcome_note', 'participant_removed', 'participant_added'], $log->pluck('field')->all());
        $this->assertSame(['LBSNAA Dispensary', 'Karmashila'], [$log[0]->old_value, $log[0]->new_value]);
        $this->assertNotNull(DB::table('society_activity_participant')->where('student_pk', 3204)->value('removed_at'), 'removed, never deleted');
        $this->asAdmin()->get(route('master.society.activities.show', $a->pk))->assertSee('Changes after publishing')->assertSee('Outcome reported: 53 units collected (goal 40)');
        // Still in the creator's window: Live now, not Locked.
        $this->travelTo(Carbon::parse('2026-10-15 13:00', 'Asia/Kolkata'));
        $this->asOt($sec->student)->get(route('club.society.my_activities.index', ['body' => $sec->body]))->assertSee('Live now')->assertDontSee('Locked');

        $this->travelTo(Carbon::parse('2026-10-15 13:31', 'Asia/Kolkata'));
        $this->asOt($sec->student)->get(route('club.society.my_activities.edit', $a->pk))->assertForbidden();
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->full($sec->body, ['venue' => 'Elsewhere']))->assertForbidden();

        // §9: once it has ended it shows as Locked to the creator and the Super Admin, not in Explore.
        $this->asOt($sec->student)->get(route('club.society.my_activities.index', ['body' => $sec->body]))->assertSee('Locked');
        $this->asOt($sec->student)->get(route('club.society.my_activities.show', $a->pk))->assertSee('Locked · edits by the Super Admin only');
        $this->asAdmin()->get(route('master.society.activities.index', ['course' => $a->course_master_pk]))->assertSee('Locked');
        $this->asAdmin()->get(route('master.society.activities.show', $a->pk))->assertSee('Locked · edits by the Super Admin only');
        $this->asOt(3104)->get(route('club.society.activities.index'))->assertSee('Completed')->assertDontSee('Locked');
        $this->asOt(3104)->get(route('club.society.activities.show', $a->pk))->assertDontSee('Locked');
    }
    public function test_a_change_after_publishing_tells_the_ots_taking_part_by_bell_and_email(): void
    {
        [$sec] = $this->pair();
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->full($sec->body))->assertSessionHasNoErrors();
        $a = DB::table('society_activity')->first();

        // What an OT sees changes: the OTs taking part hear which fields, the creator does not.
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->full($sec->body, [
            'start_time' => '10:00', 'venue' => 'Karmashila', 'main_goal' => 'Collect at least 50 units.',
        ]))->assertSessionHasNoErrors();
        foreach ([3104, 3204] as $ot) {
            $this->assertSame(['Activity changed'], $this->bells($ot, 'SocietyActivity'));
            $this->assertSame(['Sargam: Activity changed'], $this->mails($ot));
        }
        $this->assertSame('"Blood Donation Camp" has changed: Start, Venue.',
            DB::table('notifications')->where('receiver_user_id', 3104)->where('module_name', 'SocietyActivity')->value('message'));
        $this->assertSame([], $this->bells($sec->student, 'SocietyActivity'));

        // Only the main goal and set-up (Super Admin and creator only): nobody is told.
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->full($sec->body, [
            'start_time' => '10:00', 'venue' => 'Karmashila', 'main_goal' => 'Collect 60 units.', 'arrangements' => 'Eight donor beds.',
        ]))->assertSessionHasNoErrors();
        $this->assertCount(1, $this->bells(3104, 'SocietyActivity'));

        // An OT removed is not told of later changes.
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->full($sec->body, [
            'start_time' => '10:00', 'venue' => 'Karmashila', 'main_goal' => 'Collect 60 units.', 'arrangements' => 'Eight donor beds.',
            'participants' => [3104], 'description' => 'Bring your ID card.',
        ]))->assertSessionHasNoErrors();
        $this->assertCount(2, $this->bells(3104, 'SocietyActivity'));
        $this->assertCount(1, $this->bells(3204, 'SocietyActivity'));

        // Once the activity has ended, the outcome and corrections tell nobody.
        $this->travelTo(Carbon::parse('2026-10-15 15:00', 'Asia/Kolkata'));
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->full($sec->body, ['venue' => 'Elsewhere']))->assertForbidden();
        $this->asAdmin()->put(route('master.society.activities.update', $a->pk), $this->full($sec->body, [
            'start_time' => '10:00', 'venue' => 'LBSNAA Dispensary', 'main_goal' => 'Collect 60 units.', 'arrangements' => 'Eight donor beds.',
            'participants' => [3104], 'description' => 'Bring your ID card.', 'outcome_note' => '53 units',
        ]))->assertSessionHasNoErrors();
        $this->assertCount(2, $this->bells(3104, 'SocietyActivity'));
    }
    public function test_a_published_activity_is_announced_to_the_course_once_or_in_the_daily_digest(): void
    {
        [$sec, $other] = $this->pair();
        $body = (string) DB::table('election_body')->where('pk', $sec->body)->value('name');
        $news = fn (int $ot, string $module = 'SocietyActivityNew') => $this->bells($ot, $module);
        $ots  = \App\Services\ClubSociety\SocietyActivityService::courseStudents(self::FC, '', 0)->count();

        // A draft tells nobody.
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->full($sec->body, ['action' => 'draft', 'co_organisers' => [$other->student]]))->assertSessionHasNoErrors();
        $a = DB::table('society_activity')->first();
        $this->assertSame(0, DB::table('notifications')->where('module_name', 'SocietyActivityNew')->count());

        // Published: every OT of the course but the creator and the co-organiser, once.
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->full($sec->body, ['action' => 'publish', 'co_organisers' => [$other->student]]))->assertSessionHasNoErrors();
        $this->assertSame(['New activity'], $news(3105));
        $this->assertSame("New activity by {$body}: Blood Donation Camp.",
            DB::table('notifications')->where('receiver_user_id', 3105)->where('module_name', 'SocietyActivityNew')->value('message'));
        $this->assertSame([], $news($sec->student));
        $this->assertSame([], $news($other->student));
        $this->assertSame($ots - 2, DB::table('notifications')->where('module_name', 'SocietyActivityNew')->count());
        $this->assertNotNull(DB::table('society_activity')->where('pk', $a->pk)->value('announced_at'));
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->full($sec->body, ['venue' => 'Karmashila', 'co_organisers' => [$other->student]]))->assertSessionHasNoErrors();
        $this->assertCount(1, $news(3105));

        // The digest: nothing at publish, one bell a day for all of them.
        config(['club_society.activity_digest' => true]);
        foreach (['Tree Plantation', 'Literacy Drive', 'Hidden One'] as $title) {
            $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->full($sec->body, ['title' => $title]))->assertSessionHasNoErrors();
        }
        $this->assertCount(1, $news(3105));
        DB::table('society_activity')->where('title', 'Hidden One')->update(['hidden_at' => now()]);

        $this->artisan('club-society:activity-digest')->assertExitCode(0);
        $this->assertSame(['2 new activities'], $news(3105, 'SocietyActivities'));
        $this->assertSame("2 new activities: \"Tree Plantation\" by {$body}; \"Literacy Drive\" by {$body}.",
            DB::table('notifications')->where('receiver_user_id', 3105)->where('module_name', 'SocietyActivities')->value('message'));
        $this->assertSame([], $news($sec->student, 'SocietyActivities'));
        $this->assertNull(DB::table('society_activity')->where('title', 'Hidden One')->value('announced_at'));

        // Run again: nothing new to tell.
        $this->artisan('club-society:activity-digest')->assertExitCode(0);
        $this->assertCount(1, $news(3105, 'SocietyActivities'));
        $this->assertSame(route('club.society.activities.index'), app(\App\Services\NotificationService::class)->getRedirectUrl(
            (int) DB::table('notifications')->where('receiver_user_id', 3105)->where('module_name', 'SocietyActivities')->value('pk')));
    }

    // ---- Feature F: join requests and auto-approval -------------------------------------

    private function joinable(int $bodyPk, array $over = []): array
    {
        return $this->full($bodyPk, array_merge([
            'participants'     => [],
            'allow_join'       => 1,
            'auto_approve'     => 0,
            'max_participants' => 2,
            'join_close_at'    => '2026-10-14T20:00',
            'who_can_join'     => 'COURSE',
        ], $over));
    }

    /** Subjects of the emails sent to an OT (the test mailer is the array transport). */
    private function mails(int $studentPk): array
    {
        $to = "ot{$studentPk}@example.test";

        return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()
            ->filter(fn ($m) => collect($m->getOriginalMessage()->getTo())->contains(fn ($a) => $a->getAddress() === $to))
            ->map(fn ($m) => $m->getOriginalMessage()->getSubject())->values()->all();
    }

    private function bells(int $studentPk, string $module): array
    {
        return DB::table('notifications')->where('receiver_user_id', $studentPk)->where('module_name', $module)->orderBy('pk')->pluck('title')->all();
    }

    public function test_with_auto_approval_an_ot_joins_at_once_until_the_activity_is_full_and_can_leave_before_it_starts(): void
    {
        [$sec, $other] = $this->pair();
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->joinable($sec->body, ['auto_approve' => 1, 'co_organisers' => [$other->student]]))->assertSessionHasNoErrors();
        $a = DB::table('society_activity')->first();

        $this->asOt(3105)->get(route('club.society.activities.index'))->assertSee('0 of 2 joined')->assertSee('Joins instantly');
        $this->asOt(3105)->post(route('club.society.activities.join', $a->pk))->assertSessionHasNoErrors()->assertSessionHas('success', 'You joined "Blood Donation Camp".');
        $this->assertSame(['AUTO_JOINED', 'APPROVED'], [
            DB::table('society_activity_participant')->where('student_pk', 3105)->value('source'),
            DB::table('society_activity_join_request')->where('student_pk', 3105)->value('status'),
        ]);
        $this->asOt(3105)->get(route('club.society.activities.index'))->assertSee('Joined')->assertSee('added automatically')->assertSee('1 of 2 joined');
        $this->asOt(3105)->post(route('club.society.activities.join', $a->pk))->assertSessionHasErrors(['activity' => 'You are already taking part in this activity.']);
        $this->flushSession();

        $this->asOt(3206)->post(route('club.society.activities.join', $a->pk))->assertSessionHasNoErrors();
        $this->asOt(3307)->get(route('club.society.activities.index'))->assertSee('Full');
        $this->asOt(3307)->post(route('club.society.activities.join', $a->pk))->assertSessionHasErrors(['activity' => 'This activity is full.']);
        $this->flushSession();
        $this->asOt($other->student)->post(route('club.society.activities.join', $a->pk))->assertSessionHasErrors(['activity' => 'You are organising this activity.']);
        $this->flushSession();

        // BR-F5: leaving frees the spot; the creator's form never drops a joined OT.
        $this->asOt(3105)->post(route('club.society.activities.leave', $a->pk))->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('society_activity_participant')->where('student_pk', 3105)->value('removed_at'));
        $this->asOt(3307)->post(route('club.society.activities.join', $a->pk))->assertSessionHasNoErrors();
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->joinable($sec->body, ['auto_approve' => 1, 'co_organisers' => [$other->student]]))->assertSessionHasNoErrors();
        $this->assertSame([3206, 3307], DB::table('society_activity_participant')->where('society_activity_pk', $a->pk)->whereNull('removed_at')->orderBy('student_pk')->pluck('student_pk')->map(fn ($p) => (int) $p)->all());
        $this->asAdmin()->get(route('master.society.activities.show', $a->pk))->assertSee('Auto-joined');

        // Once it starts, no one leaves here.
        $this->travelTo(Carbon::parse('2026-10-15 09:31', 'Asia/Kolkata'));
        $this->asOt(3206)->post(route('club.society.activities.leave', $a->pk))->assertSessionHasErrors('activity');
    }

    public function test_the_creator_approves_and_declines_requests_and_cannot_approve_beyond_the_limit(): void
    {
        [$sec, $other] = $this->pair();
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->joinable($sec->body))->assertSessionHasNoErrors();
        $a = DB::table('society_activity')->first();

        $this->asOt(3105)->get(route('club.society.activities.index'))->assertSee('Request to Join');
        $this->asOt(3105)->post(route('club.society.activities.join', $a->pk), ['message' => str_repeat('x', 251)])->assertSessionHasErrors('message');
        $this->flushSession();
        $this->asOt(3105)->post(route('club.society.activities.join', $a->pk), ['message' => 'I can help at the registration desk.'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'was sent to ' . \App\Services\ClubSociety\NominationService::students([$sec->student])->first()->name));
        $this->assertSame(['Join request'], $this->bells($sec->student, 'SocietyActivityRequests'));
        // §15: the creator also gets an email.
        $this->assertSame(['Sargam: Join request'], $this->mails($sec->student));
        $this->asOt(3105)->get(route('club.society.activities.index'))->assertSee('Requested · awaiting approval')->assertSee('Cancel request');

        // BR-F5: cancel, then ask again.
        $first = (int) DB::table('society_activity_join_request')->where('student_pk', 3105)->value('pk');
        $this->asOt(3206)->post(route('club.society.activities.request.cancel', $first))->assertSessionHasErrors('request');
        $this->flushSession();
        $this->asOt(3105)->post(route('club.society.activities.request.cancel', $first))->assertSessionHasNoErrors();
        $this->assertSame('CANCELLED', DB::table('society_activity_join_request')->where('pk', $first)->value('status'));
        $this->asOt(3105)->post(route('club.society.activities.join', $a->pk), ['message' => 'I can help at the registration desk.'])->assertSessionHasNoErrors();
        $this->asOt(3206)->post(route('club.society.activities.join', $a->pk))->assertSessionHasNoErrors();
        $this->asOt(3307)->post(route('club.society.activities.join', $a->pk))->assertSessionHasNoErrors();

        $this->asOt($sec->student)->get(route('club.society.my_activities.index', ['body' => $sec->body]))->assertSee('Requests (3)')->assertSee('3 OTs asked to join');
        $this->asOt($sec->student)->get(route('club.society.my_activities.requests', $a->pk))->assertOk()
            ->assertSee('Pending (3)')->assertSee('I can help at the registration desk.')->assertSee('Approve All (3)')->assertSee('0 of 2 joined');
        // E-11: only the creator decides.
        $this->asOt($other->student)->get(route('club.society.my_activities.requests', $a->pk))->assertForbidden();

        $pk = fn (int $student) => (int) DB::table('society_activity_join_request')->where('student_pk', $student)->where('status', 'PENDING')->value('pk');
        $this->asOt($sec->student)->post(route('club.society.my_activities.requests.approve_all', $a->pk))
            ->assertSessionHasErrors(['request' => 'Only 2 spots are left; 3 requests were chosen. Approve them one by one or raise Maximum participants.']);
        $this->flushSession();
        $this->assertSame(0, DB::table('society_activity_participant')->count(), 'all or nothing');

        $p3105 = $pk(3105);
        $this->asOt($sec->student)->post(route('club.society.my_activities.requests.approve', [$a->pk, $p3105]))->assertSessionHasNoErrors();
        $this->asOt($sec->student)->post(route('club.society.my_activities.requests.decline', [$a->pk, $pk(3206)]))->assertSessionHasNoErrors();
        $this->asOt($sec->student)->post(route('club.society.my_activities.requests.approve', [$a->pk, $pk(3307)]))->assertSessionHasNoErrors();
        $this->asOt($sec->student)->post(route('club.society.my_activities.requests.approve', [$a->pk, $p3105]))->assertSessionHasErrors('request');
        $this->flushSession();

        $this->assertSame('JOIN_REQUEST', DB::table('society_activity_participant')->where('student_pk', 3105)->value('source'));
        $this->assertSame(['Join request approved'], $this->bells(3105, 'SocietyActivity'));
        $this->assertSame(['Join request not approved'], $this->bells(3206, 'SocietyActivity'));
        $this->assertSame(['Sargam: Join request approved'], $this->mails(3105));
        $this->assertSame(['Sargam: Join request not approved'], $this->mails(3206));
        $this->assertStringNotContainsString('because', (string) DB::table('notifications')->where('receiver_user_id', 3206)->value('message'));
        $this->asOt(3105)->get(route('club.society.activities.index'))->assertSee('You’re in · approved');
        $this->asOt(3206)->get(route('club.society.activities.index'))->assertSee('Request declined');
        $this->asOt(3206)->post(route('club.society.activities.join', $a->pk))->assertSessionHasErrors('activity');
        $this->flushSession();
        $this->asOt(3408)->post(route('club.society.activities.join', $a->pk))->assertSessionHasErrors(['activity' => 'This activity is full.']);
        $this->flushSession();
        $this->asOt($sec->student)->get(route('club.society.my_activities.requests', [$a->pk, 'tab' => 'approved']))->assertSee('Approved (2)')->assertSee('2 of 2 joined')->assertSee('0 spots left');

        // F-05: auto-approval can be switched on later.
        $this->asOt($sec->student)->post(route('club.society.my_activities.auto_approve', $a->pk), ['on' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, (int) DB::table('society_activity')->where('pk', $a->pk)->value('auto_approve'));
        $this->assertSame('auto_approve', DB::table('society_activity_change_log')->where('society_activity_pk', $a->pk)->orderByDesc('pk')->value('field'));
    }

    public function test_requests_pending_at_the_close_are_declined_and_a_house_only_activity_is_closed_to_other_houses(): void
    {
        [$sec] = $this->pair();
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->joinable($sec->body, ['who_can_join' => 'HOUSE']))->assertSessionHasNoErrors();
        $a = DB::table('society_activity')->first();
        $creatorHouse = intdiv($sec->student - 3000, 100);
        $sameHouse  = 3000 + $creatorHouse * 100 + 5;
        $otherHouse = 3000 + ($creatorHouse % 4 + 1) * 100 + 5;

        $this->asOt($otherHouse)->get(route('club.society.activities.index'))->assertSee('Open to the OTs of the organiser’s House only');
        $this->asOt($otherHouse)->post(route('club.society.activities.join', $a->pk))->assertSessionHasErrors(['activity' => 'This activity is open to the OTs of the organiser\'s House only.']);
        $this->flushSession();
        $this->asOt($sameHouse)->post(route('club.society.activities.join', $a->pk))->assertSessionHasNoErrors();

        $this->travelTo(Carbon::parse('2026-10-14 20:05', 'Asia/Kolkata'));
        $this->artisan('club-society:nomination-sweep')->assertExitCode(0);
        $this->assertSame('AUTO_DECLINED', DB::table('society_activity_join_request')->where('student_pk', $sameHouse)->value('status'));
        $this->assertSame(['Join request closed'], $this->bells($sameHouse, 'SocietyActivity'));
        $this->assertSame(['Sargam: Join request closed'], $this->mails($sameHouse));
        $this->asOt($sameHouse)->get(route('club.society.activities.index'))->assertSee('Request declined');
        $this->asOt($sameHouse + 1)->get(route('club.society.activities.index'))->assertSee('Join requests closed');
        $this->asOt($sameHouse + 1)->post(route('club.society.activities.join', $a->pk))->assertSessionHasErrors(['activity' => 'Join requests for this activity have closed.']);
        $this->flushSession();
        $this->asOt($sec->student)->get(route('club.society.my_activities.requests', [$a->pk, 'tab' => 'declined']))->assertSee('Pending when requests closed');
    }

    public function test_expiry_tells_each_ot_once_and_only_for_the_requests_it_declined_itself(): void
    {
        [$sec] = $this->pair();
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->joinable($sec->body, ['max_participants' => 5]))->assertSessionHasNoErrors();
        $a = DB::table('society_activity')->first();
        foreach ([3105, 3206, 3307] as $ot) {
            $this->asOt($ot)->post(route('club.society.activities.join', $a->pk))->assertSessionHasNoErrors();
        }
        $this->travelTo(Carbon::parse('2026-10-14 20:05', 'Asia/Kolkata'));

        // Between this call's read and its update, another expiry run declines 3105's request
        // and the organiser approves 3206's: this call must tell neither of them.
        $raced = false;
        DB::listen(function ($q) use (&$raced) {
            if ($raced || ! str_starts_with(strtolower(ltrim($q->sql)), 'select') || ! str_contains($q->sql, 'society_activity_join_request') || ! str_contains($q->sql, 'join_close_at')) {
                return;
            }
            $raced = true;
            DB::table('society_activity_join_request')->where('student_pk', 3105)->update(['status' => 'AUTO_DECLINED', 'active_key' => null]);
            DB::table('society_activity_join_request')->where('student_pk', 3206)->update(['status' => 'APPROVED']);
        });

        $this->assertSame(1, \App\Services\ClubSociety\SocietyActivityJoinService::expireDue());
        $this->assertTrue($raced, 'the expiry read ran');
        $this->assertSame([], $this->bells(3105, 'SocietyActivity'));
        $this->assertSame([], $this->bells(3206, 'SocietyActivity'));
        $this->assertSame([], $this->mails(3206));
        $this->assertSame(['Join request closed'], $this->bells(3307, 'SocietyActivity'));

        // Run again over the same, now decided, rows: nothing more is sent.
        $this->assertSame(0, \App\Services\ClubSociety\SocietyActivityJoinService::expireDue());
        $this->assertSame(['Join request closed'], $this->bells(3307, 'SocietyActivity'));
        $this->assertSame(['Sargam: Join request closed'], $this->mails(3307));
        $this->assertSame('AUTO_DECLINED', DB::table('society_activity_join_request')->where('student_pk', 3307)->value('status'));
    }

    public function test_an_ot_of_another_course_can_neither_open_nor_join_an_activity_by_its_id(): void
    {
        [$sec] = $this->pair();
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->joinable($sec->body, ['auto_approve' => 1]))->assertSessionHasNoErrors();
        $a = DB::table('society_activity')->first();

        // An OT in a House of another course that has an election drive of its own.
        DB::table('course_master')->insert(['pk' => 103, 'course_name' => 'Other Course', 'couse_short_name' => 'Other', 'start_year' => '2026-01-01']);
        DB::table('election_rule')->insert(['course_master_pk' => 103]);
        $house = (int) DB::table('group_type_master_course_master_map')->insertGetId(['type_name' => 20, 'group_name' => 'Other House', 'course_name' => 103]);
        DB::table('student_master')->insert(['pk' => 5001, 'first_name' => 'Outside', 'last_name' => 'Ot', 'email' => 'ot5001@example.test']);
        DB::table('student_course_group_map')->insert(['student_master_pk' => 5001, 'group_type_master_course_master_map_pk' => $house]);
        $this->assertSame([103], \App\Services\ClubSociety\NominationService::coursesFor(5001)->pluck('course_master_pk')->all());

        $this->asOt(5001)->get(route('club.society.activities.show', $a->pk))->assertNotFound();
        $this->asOt(5001)->get(route('club.society.activities.index', ['course' => self::FC]))->assertOk()->assertDontSee('Blood Donation Camp');
        $this->asOt(5001)->post(route('club.society.activities.join', $a->pk))
            ->assertSessionHasErrors(['activity' => 'This activity is open to the OTs of its course only.']);
        $this->flushSession();
        $this->assertFalse(DB::table('society_activity_join_request')->where('student_pk', 5001)->exists());
        $this->assertFalse(DB::table('society_activity_participant')->where('student_pk', 5001)->exists());

        // Control: an OT of the course opens it.
        $this->asOt(3105)->get(route('club.society.activities.show', $a->pk))->assertOk()->assertSee('Blood Donation Camp');
    }

    public function test_the_ot_routes_run_their_auth_and_menu_permission_gates(): void
    {
        $this->withMiddleware();
        $url = route('club.society.activities.index');

        $this->get($url)->assertRedirect();
        $this->asOt(3105)->get($url)->assertForbidden();
        $this->asOt(3105)->get(route('club.society.my_activities.index'))->assertForbidden();
        $this->asOt(3105)->post(route('club.society.activities.join', 1))->assertForbidden();
    }
    // ---- Feature I: edit after requests close, add OTs on the spot -------------------------

    public function test_on_the_day_the_creator_adds_ots_on_the_spot_within_the_limit_and_the_joining_rules_stay_as_they_were(): void
    {
        [$sec] = $this->pair();
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->joinable($sec->body, ['auto_approve' => 1]))->assertSessionHasNoErrors();
        $a = DB::table('society_activity')->first();
        $this->asOt(3105)->post(route('club.society.activities.join', $a->pk))->assertSessionHasNoErrors();

        // Before the close, no one is added on the spot.
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->joinable($sec->body, ['auto_approve' => 1, 'on_the_spot' => [3206]]))
            ->assertSessionHasErrors(['on_the_spot' => 'OTs can be added on the spot once join requests have closed.']);
        $this->flushSession();
        $this->asOt($sec->student)->get(route('club.society.my_activities.edit', $a->pk))->assertDontSee('Add OTs on the spot');

        $this->travelTo(Carbon::parse('2026-10-15 10:00', 'Asia/Kolkata'));
        $this->asOt($sec->student)->get(route('club.society.my_activities.index', ['body' => $sec->body]))
            ->assertSee('Live now')->assertSee('Edit / Add OTs')->assertSee('closed on 14/10/2026, 08:00 PM (1 approved)')->assertSee('until it ends at 15/10/2026, 01:30 PM');
        $this->asOt($sec->student)->get(route('club.society.my_activities.edit', $a->pk))
            ->assertOk()->assertSee('Add OTs on the spot')->assertSee('Join requests closed 14/10/2026, 08:00 PM · 1 approved')->assertSee('1 joined through requests');

        // I-05: they count towards the limit; raise it in the same edit.
        $spot = ['auto_approve' => 0, 'join_close_at' => '2026-10-15T09:00', 'who_can_join' => 'HOUSE', 'on_the_spot' => [3206, 3307]];
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->joinable($sec->body, $spot))
            ->assertSessionHasErrors(['max_participants' => '3 OTs have joined or been added on the spot, more than Maximum participants (2). Raise the limit to add them.']);
        $this->flushSession();
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->joinable($sec->body, $spot + ['max_participants' => 3]))
            ->assertSessionHasNoErrors()->assertRedirect(route('club.society.my_activities.edit', $a->pk))
            ->assertSessionHas('sa_spot', fn ($v) => count($v['names']) === 2 && $v['total'] === 4);
        $this->asOt($sec->student)->get(route('club.society.my_activities.edit', $a->pk))->assertSee('Changes Saved')->assertSee('2 OTs added on the spot');

        // I-03: the joining rules are kept; only the limit changed.
        $now = DB::table('society_activity')->where('pk', $a->pk)->first();
        $this->assertSame([1, 'COURSE', '2026-10-14 20:00:00', 3], [(int) $now->auto_approve, $now->who_can_join, (string) $now->join_close_at, (int) $now->max_participants]);
        $this->assertSame(['ON_THE_SPOT', 'ON_THE_SPOT'], DB::table('society_activity_participant')->whereIn('student_pk', [3206, 3307])->orderBy('student_pk')->pluck('source')->all());
        $this->assertSame(['Added to an activity'], $this->bells(3206, 'SocietyActivity'));
        // I-07
        $this->assertSame(['max_participants', 'participant_on_the_spot', 'participant_on_the_spot'],
            DB::table('society_activity_change_log')->where('society_activity_pk', $a->pk)->orderBy('pk')->pluck('field')->all());
        $this->asAdmin()->get(route('master.society.activities.show', $a->pk))
            ->assertSee('Added on the spot · 15/10/2026, 10:00 AM')->assertSee('OT added on the spot');
        $this->asOt(3408)->get(route('club.society.activities.index'))->assertSee('Live now');
    }

    public function test_activity_participation_counts_completed_activities_once_per_ot_and_marks_other_houses(): void
    {
        [$sec, $other] = $this->pair();
        $house = fn (string $name) => (int) DB::table('group_type_master_course_master_map')->where('group_name', $name)->value('pk');
        $post  = fn (array $over) => $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->full($sec->body, $over))->assertSessionHasNoErrors();

        $post(['title' => 'Blood Donation Camp', 'co_organisers' => [$other->student], 'participants' => [3104, 3204]]);
        $post(['title' => 'Cleanliness Drive', 'date' => '2026-10-20', 'participants' => [3104, 3301]]);
        $post(['title' => 'Hidden Talk', 'date' => '2026-10-21', 'participants' => [3104]]);
        $post(['title' => 'Diwali Dinner', 'date' => '2026-11-08', 'participants' => [3104]]);
        $ids = DB::table('society_activity')->pluck('pk', 'title');
        DB::table('society_activity')->where('pk', $ids['Hidden Talk'])->update(['hidden_at' => '2026-10-22 10:00:00']);

        // BR-M3: publishing records the creator's House as the organising house.
        $this->assertSame(Activities::houseGroupOf($sec->student, self::FC), (int) DB::table('society_activity')->where('pk', $ids['Blood Donation Camp'])->value('organising_house_group_pk'));
        DB::table('society_activity')->where('pk', $ids['Blood Donation Camp'])->update(['organising_house_group_pk' => $house('Kangchendjunga')]);
        DB::table('society_activity')->where('pk', $ids['Cleanliness Drive'])->update(['organising_house_group_pk' => $house('Namcha Barwa')]);

        $this->travelTo(Carbon::parse('2026-11-01 10:00', 'Asia/Kolkata'));

        // BR-M1/M2: the two completed, visible activities; each OT once per activity, organisers included.
        $r = Participation::summary(self::FC);
        $a = array_unique([$sec->student, $other->student, 3104, 3204]);
        $b = array_unique([$sec->student, 3104, 3301]);
        $this->assertSame(2, $r->cards->activities);
        $this->assertSame(count($a) + count($b), $r->cards->participations);
        $this->assertSame(count(array_unique(array_merge($a, $b))), $r->cards->ots);
        $this->assertSame(72, $r->cards->totalOts);
        $this->assertSame('15/10/2026', $r->cards->since->format('d/m/Y'));

        // BR-M4: 3104 (Nanda Devi) joined two activities, both organised by other Houses.
        $ot = $r->rows->firstWhere('pk', 3104);
        $this->assertSame([2, 0, 2, 'Nanda Devi'], [$ot->joined, $ot->own, $ot->other, $ot->house]);
        $this->assertStringContainsString('Kangchendjunga 1', $ot->otherBy);
        $this->assertStringContainsString('Namcha Barwa 1', $ot->otherBy);
        $this->assertSame([1, 1, 0], [$r->rows->firstWhere('pk', 3204)->joined, $r->rows->firstWhere('pk', 3204)->own, $r->rows->firstWhere('pk', 3204)->other]);
        $this->assertSame($sec->name . ' 2', $ot->bodies);

        // Filters: OT's house, only other houses, club / society, period.
        $this->assertSame(['Nanda Devi'], Participation::summary(self::FC, ['house' => $house('Nanda Devi')])->rows->pluck('house')->unique()->values()->all());
        $this->assertTrue(Participation::summary(self::FC, ['other' => true])->rows->every(fn ($x) => $x->other > 0));
        $otherBody = collect($this->bearers())->firstWhere(fn ($x) => $x->body !== $sec->body)->body;
        $this->assertSame(0, Participation::summary(self::FC, ['body' => $otherBody])->cards->activities);
        $this->assertSame(1, Participation::summary(self::FC, ['from' => Carbon::parse('2026-10-16'), 'to' => Carbon::parse('2026-10-31')])->cards->activities);

        // RP4: the OT's activities; opened from the other-houses number, other houses only.
        $list = Participation::forOt(self::FC, 3104);
        $this->assertSame(['Blood Donation Camp', 'Cleanliness Drive'], $list->rows->pluck('title')->all());
        $this->assertSame(['Added by the organiser', 'Kangchendjunga', 'Nanda Devi', true], [$list->rows[0]->how, $list->rows[0]->orgHouse, $list->rows[0]->otHouse, $list->rows[0]->other]);
        $this->assertSame('Organiser', Participation::forOt(self::FC, $sec->student)->rows[0]->how);
        $this->assertCount(1, Participation::forOt(self::FC, 3104, ['orgHouse' => $house('Namcha Barwa')])->rows);

        $this->asAdmin()->get(route('master.club.society.reports.activity', ['course' => self::FC]))->assertOk()
            ->assertSee('Activity Participation')->assertSee('Joined another house’s activity')->assertSee('Only OTs who joined other houses')
            ->assertSee(route('master.club.society.reports.activity.ot', ['student' => 3104, 'other' => 1, 'course' => self::FC]));
        $this->get(route('master.club.society.reports.activity.ot', ['student' => 3104, 'course' => self::FC, 'other' => 1]))->assertOk()
            ->assertSee('Activities joined')->assertSee('Cleanliness Drive')->assertSee('Another house’s activity')->assertDontSee('Hidden Talk')->assertDontSee('Diwali Dinner');
        $this->get(route('master.club.society.reports.index', ['course' => self::FC]))->assertOk()->assertSee(route('master.club.society.reports.activity', ['course' => self::FC]), false);

        \Maatwebsite\Excel\Facades\Excel::fake();
        $this->get(route('master.club.society.reports.activity.export', ['format' => 'xlsx', 'course' => self::FC]))->assertOk();
        \Maatwebsite\Excel\Facades\Excel::assertDownloaded('Activity_Participation_101st_FC.xlsx', fn ($e) => $e->collection()->count() === $r->rows->count());
        $this->get(route('master.club.society.reports.activity.export', ['format' => 'xlsx', 'course' => self::FC, 'student' => 3104]))->assertOk();
    }

    public function test_after_the_activity_ends_only_the_super_admin_edits_and_the_change_is_logged_against_them(): void
    {
        [$sec] = $this->pair();
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->full($sec->body))->assertSessionHasNoErrors();
        $a = DB::table('society_activity')->first();

        $this->travelTo(Carbon::parse('2026-10-16 14:00', 'Asia/Kolkata'));
        $this->asOt($sec->student)->get(route('club.society.my_activities.edit', $a->pk))->assertForbidden();
        $this->asOt($sec->student)->get(route('club.society.my_activities.index', ['body' => $sec->body]))->assertDontSee('Edit / Add OTs');

        $this->asAdmin()->get(route('master.society.activities.show', $a->pk))->assertSee(route('master.society.activities.edit', $a->pk));
        $this->asAdmin()->get(route('master.society.activities.edit', $a->pk))->assertOk()
            ->assertSee('You are editing this activity as the Super Admin; the creator’s edit window closed 15/10/2026, 01:30 PM.', false)->assertSee('Add OTs on the spot');
        $this->asAdmin()->getJson(route('master.society.activities.students', [$a->pk, 'q' => 'Ot3408']))->assertOk()->assertJsonPath('results.0.pk', 3408);
        $this->asAdmin()->put(route('master.society.activities.update', $a->pk), $this->full($sec->body, ['outcome_note' => '53 units collected', 'on_the_spot' => [3408]]))
            ->assertSessionHasNoErrors()->assertRedirect(route('master.society.activities.edit', $a->pk));

        $log = DB::table('society_activity_change_log')->where('society_activity_pk', $a->pk)->orderBy('pk')->get();
        $this->assertSame(['outcome_note', 'participant_on_the_spot'], $log->pluck('field')->all());
        $this->assertSame([1, null], [(int) $log[0]->changed_by, $log[0]->changed_by_student_pk]);
        $this->assertNull(DB::table('society_activity_participant')->where('student_pk', 3408)->value('added_by_student_pk'));
        $this->assertSame($sec->student, (int) DB::table('society_activity')->where('pk', $a->pk)->value('created_by_student_pk'), 'the creator stays the creator');

        // Drafts are not the Super Admin's to edit.
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), ['body' => $sec->body, 'action' => 'draft', 'title' => 'Draft']);
        $draft = DB::table('society_activity')->where('status', 'DRAFT')->value('pk');
        $this->asAdmin()->get(route('master.society.activities.edit', $draft))->assertNotFound();
    }

    public function test_the_creator_cannot_move_a_published_activity_into_the_past_or_once_it_has_started(): void
    {
        [$sec] = $this->pair();
        // A new form starts with "Let OTs ask to join" ticked, so Auto-approve shows (Figma S3).
        $this->asOt($sec->student)->get(route('club.society.my_activities.create', ['body' => $sec->body]))
            ->assertOk()->assertSee('id="saModeREQUEST" value="REQUEST" checked', false)->assertSee('Download format');
        $this->asOt($sec->student)->get(route('club.society.my_activities.upload_format'))->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=OT_list_format.xlsx');

        // An activity may still be posted after it took place.
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->full($sec->body, ['date' => '2026-09-20']))->assertSessionHasNoErrors();
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->full($sec->body, ['title' => 'Upcoming camp']))->assertSessionHasNoErrors();
        $a = DB::table('society_activity')->where('title', 'Upcoming camp')->first();

        // Upcoming: it can move, but not to a time that has passed (now is 01/10/2026 10:00).
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->full($sec->body, ['title' => 'Upcoming camp', 'date' => '2026-09-30']))
            ->assertSessionHasErrors('date');
        $this->flushSession();
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->full($sec->body, ['title' => 'Upcoming camp', 'date' => '2026-10-16']))
            ->assertSessionHasNoErrors();
        $this->asOt($sec->student)->get(route('club.society.my_activities.edit', $a->pk))
            ->assertSee('<span id="saUntil" class="fw-medium">16/10/2026, 01:30 PM</span>', false)->assertSee('this moves with it');

        // Started: the date and times stay; everything else can still change.
        $this->travelTo(Carbon::parse('2026-10-16 10:00', 'Asia/Kolkata'));
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->full($sec->body, ['title' => 'Upcoming camp', 'date' => '2026-10-16', 'end_time' => '17:00']))
            ->assertSessionHasErrors('date');
        $this->flushSession();
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->full($sec->body, ['title' => 'Upcoming camp', 'date' => '2026-10-16', 'venue' => 'Karmashila']))
            ->assertSessionHasNoErrors();
        $this->asOt($sec->student)->get(route('club.society.my_activities.edit', $a->pk))
            ->assertSee('its date and times can no longer be changed')->assertSee('name="date" class="form-control" data-publish-required readonly', false);

        // The Super Admin can still correct them; the detail page has Hide from Explore in a dialog.
        $this->asAdmin()->put(route('master.society.activities.update', $a->pk), $this->full($sec->body, ['title' => 'Upcoming camp', 'date' => '2026-10-16', 'end_time' => '17:00']))
            ->assertSessionHasNoErrors();
        $this->asAdmin()->get(route('master.society.activities.show', $a->pk))
            ->assertOk()->assertSee('Public description:')->assertSee('id="saHide"', false)->assertSee('Conducted by');
        $this->asAdmin()->get(route('master.society.activities.upload_format'))->assertOk();
    }

    public function test_a_house_only_activity_takes_the_creators_house_and_the_list_closes_when_requests_close(): void
    {
        [$sec] = $this->pair();
        $creatorHouse = intdiv($sec->student - 3000, 100);
        $sameHouse  = 3000 + $creatorHouse * 100 + 5;
        $otherHouse = 3000 + ($creatorHouse % 4 + 1) * 100 + 5;
        $code = fn (int $pk) => DB::table('student_master')->where('pk', $pk)->value('generated_OT_code');

        // F-01: the search keeps to the creator's House when asked, and so does the save.
        $all = $this->asOt($sec->student)->getJson(route('club.society.my_activities.students', ['body' => $sec->body, 'q' => 'Ot']))->json('results');
        $own = $this->asOt($sec->student)->getJson(route('club.society.my_activities.students', ['body' => $sec->body, 'q' => 'Ot', 'house' => 1]))->json('results');
        $this->assertGreaterThan(count(array_unique(array_column($own, 'house'))), count(array_unique(array_column($all, 'house'))));
        $this->assertCount(1, array_unique(array_column($own, 'house')));
        $this->assertNotContains($otherHouse, array_column($own, 'pk'));

        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->joinable($sec->body, ['who_can_join' => 'HOUSE', 'participants' => [$sameHouse, $otherHouse]]))
            ->assertSessionHasErrors('participants');
        $this->flushSession();
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->joinable($sec->body, ['who_can_join' => 'HOUSE', 'participants' => [$sameHouse]]))
            ->assertSessionHasNoErrors();
        $a = DB::table('society_activity')->first();

        // Explore shows when joining closes, so an OT can act in time.
        $this->asOt($sameHouse + 1)->get(route('club.society.activities.index'))->assertSee('Requests close 14/10/2026, 08:00 PM');

        $live = fn () => DB::table('society_activity_participant')->where('society_activity_pk', $a->pk)->whereNull('removed_at')->where('source', 'ADDED_BY_CREATOR')->pluck('student_pk')->map(fn ($p) => (int) $p)->all();

        // QA: once join requests close, "Add OTs on the spot" opens and the creator's own list closes,
        // even before the activity starts.
        $this->travelTo(Carbon::parse('2026-10-14 21:00', 'Asia/Kolkata'));
        $this->asOt($sec->student)->get(route('club.society.my_activities.edit', $a->pk))
            ->assertSee('Join requests have closed, so this list is closed')->assertSee('Add OTs on the spot');
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->joinable($sec->body, ['who_can_join' => 'HOUSE', 'participants' => [$sameHouse + 2]]))
            ->assertSessionHasNoErrors();
        $this->assertSame([$sameHouse], $live());

        // Once it has started, the creator's own list is closed; on-the-spot still works.
        $this->travelTo(Carbon::parse('2026-10-15 10:00', 'Asia/Kolkata'));
        $this->asOt($sec->student)->get(route('club.society.my_activities.edit', $a->pk))->assertSee('The activity has started, so this list is closed');
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->joinable($sec->body, ['who_can_join' => 'HOUSE', 'participants' => [$sameHouse + 2]]))
            ->assertSessionHasNoErrors();
        $this->assertSame([$sameHouse], $live());
        $this->asOt($sec->student)->put(route('club.society.my_activities.update', $a->pk), $this->joinable($sec->body, ['who_can_join' => 'HOUSE', 'participants' => [$sameHouse], 'on_the_spot' => [$otherHouse]]))
            ->assertSessionHasErrors('participants');
        $this->assertNotNull($code($sameHouse));
    }

    public function test_one_joining_choice_optional_close_and_co_organisers_share_the_work(): void
    {
        [$sec, $other] = $this->pair();
        // One choice for joining; Join requests close is optional and then follows the start.
        $this->asOt($sec->student)->get(route('club.society.my_activities.create', ['body' => $sec->body]))
            ->assertSee('type="radio" name="join_mode" id="saModeREQUEST" value="REQUEST" checked', false)->assertSee('(optional)');
        $this->asOt($sec->student)->post(route('club.society.my_activities.store'), $this->joinable($sec->body, [
            'allow_join' => null, 'auto_approve' => null, 'join_mode' => 'REQUEST', 'join_close_at' => '', 'co_organisers' => [$other->student],
        ]))->assertSessionHasNoErrors();
        $a = DB::table('society_activity')->first();
        $this->assertSame([1, 0, '2026-10-15 09:30:00'], [(int) $a->allow_join, (int) $a->auto_approve, (string) $a->join_close_at]);

        // Requests reach the co-organiser too, who can decide on them.
        foreach ([3105, 3206, 3307] as $ot) {
            $this->asOt($ot)->post(route('club.society.activities.join', $a->pk))->assertSessionHasNoErrors();
        }
        $this->assertCount(3, $this->bells($other->student, 'SocietyActivityRequests'));
        $pk = fn (int $student) => (int) DB::table('society_activity_join_request')->where('student_pk', $student)->value('pk');
        $this->asOt($other->student)->get(route('club.society.my_activities.requests', $a->pk))->assertOk();
        $this->asOt($other->student)->post(route('club.society.my_activities.requests.approve', [$a->pk, $pk(3105)]))->assertSessionHasNoErrors();
        $this->assertSame($other->student, (int) DB::table('society_activity_join_request')->where('pk', $pk(3105))->value('decided_by_student_pk'));

        // The approval that fills the activity (2) declines the request still waiting.
        $this->asOt($sec->student)->post(route('club.society.my_activities.requests.approve', [$a->pk, $pk(3206)]))->assertSessionHasNoErrors();
        $this->assertSame('AUTO_DECLINED', DB::table('society_activity_join_request')->where('pk', $pk(3307))->value('status'));
        $this->assertSame(['Join request closed'], $this->bells(3307, 'SocietyActivity'));

        // The co-organiser edits the details while it is live, but not the on-the-spot list or the co-organisers.
        $this->travelTo(Carbon::parse('2026-10-15 10:00', 'Asia/Kolkata'));
        $this->asOt($other->student)->get(route('club.society.my_activities.edit', $a->pk))->assertOk()
            ->assertSee('You are a co-organiser of this activity')->assertDontSee('Add OTs on the spot');
        $this->asOt($other->student)->put(route('club.society.my_activities.update', $a->pk), $this->joinable($sec->body, ['venue' => 'Karmashila', 'co_organisers' => [], 'join_close_at' => '']))
            ->assertSessionHasNoErrors();
        $this->assertSame('Karmashila', DB::table('society_activity')->where('pk', $a->pk)->value('venue'));
        $this->assertSame([$other->student], DB::table('society_activity_organiser')->where('society_activity_pk', $a->pk)->pluck('student_pk')->map(fn ($p) => (int) $p)->all());
        $this->assertSame($other->student, (int) DB::table('society_activity_change_log')->where('society_activity_pk', $a->pk)->where('field', 'venue')->value('changed_by_student_pk'));
        $this->asOt($other->student)->put(route('club.society.my_activities.update', $a->pk), $this->joinable($sec->body, ['on_the_spot' => [3408], 'join_close_at' => '']))
            ->assertSessionHasErrors('on_the_spot');
        $this->flushSession();

        // After the end, neither organiser can edit.
        $this->travelTo(Carbon::parse('2026-10-15 13:31', 'Asia/Kolkata'));
        $this->asOt($other->student)->get(route('club.society.my_activities.edit', $a->pk))->assertForbidden();
    }
}
