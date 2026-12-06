<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\Master\ElectionDriveController;
use App\Http\Controllers\Admin\Master\NominationDriveController;
use App\Services\ClubSociety\OtNominationRows;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Nomination Drive and Election Drive (QA sheet 10–15):
 *  - a nomination drive offers, and accepts, only the clubs and posts mapped to its course;
 *  - picking a course fills the drive's dates from that course's Election Rules;
 *  - both View screens show the nominations OTs made on the OT panel for the course;
 *  - an election is held after nominations close.
 *
 * In-memory SQLite built by the module's own table migrations; the route gate is
 * covered by ClubSocietyRouteGateTest and switched off here.
 */
class ClubSocietyDriveRulesTest extends TestCase
{
    private const FC = 1;
    private const OTHER = 2;

    private ?string $previousConnection = null;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.cs_drive_probe' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        $this->previousConnection = DB::getDefaultConnection();
        DB::setDefaultConnection('cs_drive_probe');

        Schema::create('course_master', function ($t) {
            $t->increments('pk');
            $t->string('course_name')->nullable();
            $t->string('couse_short_name')->nullable();
            $t->integer('active_inactive')->default(1);
        });
        Schema::create('group_type_master_course_master_map', function ($t) {
            $t->increments('pk');
            $t->integer('type_name')->default(0);
            $t->string('group_name');
            $t->integer('course_name');
            $t->integer('active_inactive')->default(1);
        });
        Schema::create('student_master', function ($t) {
            $t->increments('pk');
            $t->string('display_name')->nullable();
            $t->string('first_name')->nullable();
            $t->string('middle_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('generated_OT_code')->nullable();
            $t->string('photo_path')->nullable();
        });
        Schema::create('employee_master', function ($t) {
            $t->increments('pk');
            $t->string('first_name')->nullable();
            $t->string('middle_name')->nullable();
            $t->string('last_name')->nullable();
        });
        foreach ([
            '2026_09_07_000001_create_club_society_master_table.php',
            '2026_09_07_000003_create_club_society_role_master_table.php',
            '2026_09_07_000005_create_club_society_programme_mapping_table.php',
            '2026_09_07_000007_create_club_society_role_programme_mapping_table.php',
            '2026_09_07_000009_create_nomination_drive_tables.php',
            '2026_09_07_000011_create_election_drive_tables.php',
            '2026_12_03_000015_create_election_setup_tables.php',
            '2026_12_04_000017_create_election_nomination_tables.php',
        ] as $file) {
            (include database_path('migrations/society/'.$file))->up();
        }

        DB::table('course_master')->insert([['pk' => self::FC, 'course_name' => 'FC101'], ['pk' => self::OTHER, 'course_name' => 'Phase II']]);
        DB::table('club_society_master')->insert([
            ['pk' => 1, 'club_society_name' => "Officers' Mess", 'active_inactive' => 1],
            ['pk' => 2, 'club_society_name' => 'Alumni Association', 'active_inactive' => 1],
            ['pk' => 3, 'club_society_name' => 'Old Club', 'active_inactive' => 0],
        ]);
        DB::table('club_society_role_master')->insert([
            ['pk' => 1, 'club_society_role_name' => 'Secretary', 'active_inactive' => 1],
            ['pk' => 2, 'club_society_role_name' => 'Member', 'active_inactive' => 1],
            ['pk' => 3, 'club_society_role_name' => 'Treasurer', 'active_inactive' => 1],
        ]);
        // FC101: the Mess (Secretary, Member) and the inactive Old Club (Secretary).
        // Alumni has a role mapping for FC101 but is mapped only to Phase II.
        DB::table('club_society_programme_mapping')->insert([
            ['course_master_pk' => self::FC, 'club_society_master_pk' => 1, 'active_inactive' => 1],
            ['course_master_pk' => self::FC, 'club_society_master_pk' => 3, 'active_inactive' => 1],
            ['course_master_pk' => self::OTHER, 'club_society_master_pk' => 2, 'active_inactive' => 1],
        ]);
        DB::table('club_society_role_programme_mapping')->insert([
            ['course_master_pk' => self::FC, 'club_society_master_pk' => 1, 'club_society_role_master_pk' => 1, 'number_of_post' => 1, 'active_inactive' => 1],
            ['course_master_pk' => self::FC, 'club_society_master_pk' => 1, 'club_society_role_master_pk' => 2, 'number_of_post' => 4, 'active_inactive' => 1],
            ['course_master_pk' => self::FC, 'club_society_master_pk' => 3, 'club_society_role_master_pk' => 1, 'number_of_post' => 1, 'active_inactive' => 1],
            ['course_master_pk' => self::FC, 'club_society_master_pk' => 2, 'club_society_role_master_pk' => 1, 'number_of_post' => 1, 'active_inactive' => 1],
        ]);

        $this->withoutMiddleware();
    }

    protected function tearDown(): void
    {
        DB::purge('cs_drive_probe');
        DB::setDefaultConnection($this->previousConnection);

        parent::tearDown();
    }

    // ---- QA 10, 12, 13: what a nomination drive offers ----------------------

    public function test_course_setup_offers_only_active_clubs_and_roles_mapped_to_the_course(): void
    {
        $this->getJson(route('master.nomination.drive.course.setup', self::FC))
            ->assertOk()
            ->assertExactJson(['societies' => ['1' => [1, 2]], 'window' => null]);

        $this->getJson(route('master.nomination.drive.course.setup', self::OTHER))
            ->assertOk()->assertContent('{"societies":{},"window":null}');

        $this->getJson(route('master.nomination.drive.course.setup', 'not-a-pk'))
            ->assertOk()->assertContent('{"societies":{},"window":null}');
    }

    public function test_course_setup_gives_the_nomination_window_from_the_election_rules(): void
    {
        DB::table('election_rule')->insert([
            'course_master_pk'    => self::FC,
            'nomination_open_at'  => '2026-08-25 09:00:00',
            'nomination_close_at' => '2026-08-27 22:30:00',
        ]);

        $this->getJson(route('master.nomination.drive.course.setup', self::FC))
            ->assertOk()
            ->assertJsonPath('window', ['start_date' => '2026-08-25', 'end_date' => '2026-08-27']);
    }

    private function saveNominationDrive(array $societyPks, array $posts)
    {
        return $this->postJson(route('master.nomination.drive.store'), [
            'drive_name'            => 'FC101 drive',
            'course_master_pk'      => self::FC,
            'start_date'            => '2026-08-25',
            'end_date'              => '2026-08-27',
            'self_nomination_allow' => 1,
            'same_date_for_all'     => 1,
            'society_pks'           => $societyPks,
            'society_posts'         => $posts,
        ]);
    }

    public function test_a_nomination_drive_refuses_a_club_with_no_mapping_for_the_course(): void
    {
        $this->saveNominationDrive([2], [2 => [1]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['society_posts.2' => 'no role mapping for the selected course']);

        // The inactive Old Club is refused too.
        $this->saveNominationDrive([3], [3 => [1]])
            ->assertStatus(422)->assertJsonValidationErrors('society_posts.3');

        $this->assertSame(0, DB::table('nomination_drive')->count());
    }

    public function test_a_nomination_drive_refuses_a_post_not_mapped_to_the_club(): void
    {
        $this->saveNominationDrive([1], [1 => [1, 3]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['society_posts.1' => 'Choose only posts mapped']);

        $this->assertSame(0, DB::table('nomination_drive')->count());
    }

    public function test_a_nomination_drive_with_mapped_clubs_and_posts_is_saved(): void
    {
        $this->saveNominationDrive([1], [1 => [1, 2]])->assertOk();

        $this->assertSame(1, DB::table('nomination_drive')->count());
        $this->assertSame(2, DB::table('nomination_drive_society_post')->count());
    }

    // ---- QA 11, 15: the View screens show the OT panel nominations ----------

    private function seedOtNominations(): int
    {
        $drivePk = (int) DB::table('nomination_drive')->insertGetId([
            'drive_name' => 'FC101 drive', 'course_master_pk' => self::FC, 'start_date' => '2026-08-25', 'end_date' => '2026-08-27',
        ]);
        DB::table('nomination_drive_society')->insert(['nomination_drive_pk' => $drivePk, 'club_society_master_pk' => 1]);

        $house = (int) DB::table('group_type_master_course_master_map')->insertGetId(['group_name' => 'Nanda Devi', 'course_name' => self::FC]);
        $mess  = (int) DB::table('election_body')->insertGetId(['course_master_pk' => self::FC, 'kind' => 'SOCIETY', 'name' => "Officers' Mess", 'club_society_master_pk' => 1]);
        $steward = (int) DB::table('election_post')->insertGetId(['course_master_pk' => self::FC, 'title' => 'Steward', 'display_order' => 1]);
        $messRep = (int) DB::table('election_post')->insertGetId(['course_master_pk' => self::FC, 'title' => 'Mess Representative', 'feeds_body_pk' => $mess, 'display_order' => 2]);
        // Another course's post: never shown on this drive.
        $other = (int) DB::table('election_post')->insertGetId(['course_master_pk' => self::OTHER, 'title' => 'Steward', 'display_order' => 1]);

        DB::table('student_master')->insert([
            ['pk' => 11, 'first_name' => 'Meera', 'last_name' => 'Nair', 'generated_OT_code' => 'C11'],
            ['pk' => 12, 'first_name' => 'Rohan', 'last_name' => 'Mehta', 'generated_OT_code' => 'A19'],
            ['pk' => 13, 'first_name' => 'Other', 'last_name' => 'Course', 'generated_OT_code' => 'Z99'],
        ]);
        DB::table('employee_master')->insert(['pk' => 501, 'first_name' => 'Radhika', 'last_name' => 'Menon']);

        foreach ([
            ['course_master_pk' => self::FC, 'election_post_pk' => $steward, 'house_group_pk' => $house, 'nominee_student_pk' => 11,
             'source' => 'SELF', 'status' => 'SUBMITTED', 'submitted_at' => '2026-08-25 10:00:00'],
            ['course_master_pk' => self::FC, 'election_post_pk' => $messRep, 'house_group_pk' => $house, 'nominee_student_pk' => 12,
             'source' => 'PEER', 'nominated_by_student_pk' => 11, 'status' => 'SUBMITTED', 'submitted_at' => '2026-08-25 11:00:00'],
            ['course_master_pk' => self::FC, 'election_post_pk' => $steward, 'house_group_pk' => $house, 'nominee_student_pk' => 12,
             'source' => 'DN_ADN', 'nominated_by_employee_pk' => 501, 'status' => 'WITHDRAWN', 'submitted_at' => '2026-08-26 09:00:00'],
            ['course_master_pk' => self::OTHER, 'election_post_pk' => $other, 'house_group_pk' => $house, 'nominee_student_pk' => 13,
             'source' => 'SELF', 'status' => 'SUBMITTED', 'submitted_at' => '2026-08-25 10:00:00'],
        ] as $row) {
            DB::table('election_nomination')->insert($row);
        }

        return $drivePk;
    }

    public function test_ot_rows_are_the_course_nominations_with_who_nominated_and_the_body(): void
    {
        $this->seedOtNominations();

        $rows = OtNominationRows::forCourse(self::FC);

        $this->assertSame(['C11', 'A19', 'A19'], $rows->pluck('ot_code')->all());
        $this->assertSame(['Steward', 'Steward', 'Mess Representative'], $rows->pluck('post_name')->all());
        // A House post shows the House; a society post shows the society it feeds.
        $this->assertSame(['Nanda Devi', 'Nanda Devi', "Officers' Mess"], $rows->pluck('club_society_name')->all());
        $this->assertSame([['Self'], ['DN/ADN: Radhika Menon'], ['Meera Nair']], $rows->pluck('nominated_by')->all());
        $this->assertSame(['submitted', 'withdrawn', 'submitted'], $rows->pluck('status')->all());
    }

    public function test_ot_rows_follow_the_drive_screens_filters(): void
    {
        $this->seedOtNominations();

        $this->assertCount(2, OtNominationRows::forCourse(self::FC, ['status' => 'accepted']));
        $this->assertCount(1, OtNominationRows::forCourse(self::FC, ['status' => 'withdrawn']));
        $this->assertCount(0, OtNominationRows::forCourse(self::FC, ['status' => 'pending']));
        $this->assertSame(['A19'], OtNominationRows::forCourse(self::FC, ['club_society_master_pk' => 1])->pluck('ot_code')->all());
        $this->assertCount(1, OtNominationRows::forCourse(self::FC, ['from' => '2026-08-26']));
        $this->assertCount(0, OtNominationRows::forCourse(0));
    }

    public function test_the_nomination_drive_view_lists_the_ot_panel_nominations(): void
    {
        $drivePk = $this->seedOtNominations();

        $rows = NominationDriveController::nomineeRows($drivePk);

        $this->assertCount(3, $rows);
        $this->assertSame(['ot'], $rows->pluck('source')->unique()->values()->all());
        $this->assertSame('-', $rows->first()->required_nomination);
        $this->assertNull($rows->first()->nomination_pk);
    }

    public function test_the_election_drive_view_lists_the_ot_panel_nominations_by_post(): void
    {
        $drivePk = $this->seedOtNominations();

        $groups = ElectionDriveController::nominationGroups($drivePk);

        $this->assertSame(['Steward', 'Mess Representative'], $groups->keys()->all());
        $this->assertCount(2, $groups['Steward']);
        $this->assertSame('2026-08-25 10:00:00', $groups['Steward']->first()->first_nominated_at);
    }

    // ---- QA 14: the election is held after nominations close ----------------

    private function nominationDriveClosing(?string $messEnd = null): int
    {
        $drivePk = (int) DB::table('nomination_drive')->insertGetId([
            'drive_name' => 'FC101 drive', 'course_master_pk' => self::FC, 'start_date' => '2026-08-25', 'end_date' => '2026-08-27',
        ]);
        DB::table('nomination_drive_society')->insert([
            ['nomination_drive_pk' => $drivePk, 'club_society_master_pk' => 1, 'end_date' => $messEnd],
            ['nomination_drive_pk' => $drivePk, 'club_society_master_pk' => 2, 'end_date' => null],
        ]);

        return $drivePk;
    }

    private function saveElectionDrive(int $nominationDrivePk, array $overrides = [])
    {
        return $this->postJson(route('master.election.drive.store'), $overrides + [
            'election_drive_name' => 'FC101 election',
            'nomination_drive_pk' => $nominationDrivePk,
            'drive_date'          => '2026-08-28',
            'start_time'          => '09:00',
            'end_time'            => '17:00',
            'same_date_for_all'   => 1,
            'same_time_for_all'   => 1,
            'society_pks'         => [1, 2],
        ]);
    }

    public function test_an_election_on_or_before_the_last_nomination_day_is_refused(): void
    {
        $drivePk = $this->nominationDriveClosing();

        $this->saveElectionDrive($drivePk, ['drive_date' => '2026-08-27'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['drive_date' => 'after nominations close (27/08/2026)']);

        $this->saveElectionDrive($drivePk, ['drive_date' => '2026-08-28'])->assertOk();
    }

    public function test_a_society_whose_nominations_close_later_needs_a_later_election(): void
    {
        $drivePk = $this->nominationDriveClosing('2026-08-30');

        $this->saveElectionDrive($drivePk, ['drive_date' => '2026-08-29'])
            ->assertStatus(422)->assertJsonValidationErrors(['drive_date' => '30/08/2026']);

        $this->saveElectionDrive($drivePk, [
            'same_date_for_all' => 0,
            'society_date'      => [1 => '2026-08-30', 2 => '2026-08-28'],
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['society_date.1' => '30/08/2026'])
          ->assertJsonMissingValidationErrors('society_date.2');
    }

    public function test_the_society_list_gives_the_last_nomination_day(): void
    {
        $drivePk = $this->nominationDriveClosing('2026-08-30');

        $this->getJson(route('master.election.drive.societies', encrypt($drivePk)))
            ->assertOk()->assertJsonPath('nomination_end_date', '2026-08-30');
    }
}
