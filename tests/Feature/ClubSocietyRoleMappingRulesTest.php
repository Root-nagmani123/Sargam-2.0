<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Club/ Society Role Programme Mapping (QA sheet 7–9): the Club/ Society picker
 * offers only the clubs mapped to the course, a role that needs nominations needs
 * at least as many as it has posts, and "create" never overwrites a mapped pair.
 *
 * In-memory SQLite built by the module's own table migrations; the route gate is
 * covered by ClubSocietyRouteGateTest and switched off here.
 */
class ClubSocietyRoleMappingRulesTest extends TestCase
{
    private ?string $previousConnection = null;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.cs_rpm_probe' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        $this->previousConnection = DB::getDefaultConnection();
        DB::setDefaultConnection('cs_rpm_probe');

        Schema::create('course_master', function ($t) {
            $t->increments('pk');
            $t->string('course_name')->nullable();
            $t->string('couse_short_name')->nullable();
            $t->integer('active_inactive')->default(1);
        });
        foreach ([
            '2026_09_07_000001_create_club_society_master_table.php',
            '2026_09_07_000003_create_club_society_role_master_table.php',
            '2026_09_07_000005_create_club_society_programme_mapping_table.php',
            '2026_09_07_000007_create_club_society_role_programme_mapping_table.php',
        ] as $file) {
            (include database_path('migrations/society/'.$file))->up();
        }

        DB::table('course_master')->insert([['pk' => 1, 'course_name' => 'FC100'], ['pk' => 2, 'course_name' => 'Phase II']]);
        DB::table('club_society_master')->insert([
            ['pk' => 1, 'club_society_name' => "Officers' Mess", 'active_inactive' => 1],
            ['pk' => 2, 'club_society_name' => 'Alumni Association', 'active_inactive' => 1],
            ['pk' => 3, 'club_society_name' => 'Old Club', 'active_inactive' => 0],
        ]);
        DB::table('club_society_role_master')->insert([
            ['pk' => 1, 'club_society_role_name' => 'Secretary', 'active_inactive' => 1],
            ['pk' => 2, 'club_society_role_name' => 'Member', 'active_inactive' => 1],
        ]);
        // FC100 is mapped to the Mess and to the (now inactive) Old Club; Alumni only to Phase II.
        DB::table('club_society_programme_mapping')->insert([
            ['course_master_pk' => 1, 'club_society_master_pk' => 1, 'active_inactive' => 1],
            ['course_master_pk' => 1, 'club_society_master_pk' => 3, 'active_inactive' => 1],
            ['course_master_pk' => 2, 'club_society_master_pk' => 2, 'active_inactive' => 1],
        ]);

        $this->withoutMiddleware();
    }

    protected function tearDown(): void
    {
        DB::purge('cs_rpm_probe');
        DB::setDefaultConnection($this->previousConnection);

        parent::tearDown();
    }

    private function save(array $overrides = [])
    {
        return $this->postJson(route('master.club.society.role.programme.mapping.store'), $overrides + [
            'course_master_pk'       => 1,
            'club_society_master_pk' => 1,
            'role_pks'               => [1, 2],
            'number_of_post'         => [1 => 1, 2 => 5],
            'required_nomination'    => [1 => 0, 2 => 1],
            'number_of_nomination'   => [2 => 5],
        ]);
    }

    public function test_the_club_picker_offers_only_active_clubs_mapped_to_the_course(): void
    {
        $this->getJson(route('master.club.society.role.programme.mapping.clubs', 1))
            ->assertOk()->assertExactJson(['clubs' => [['id' => 1, 'name' => "Officers' Mess"]]]);

        $this->getJson(route('master.club.society.role.programme.mapping.clubs', 2))
            ->assertOk()->assertExactJson(['clubs' => [['id' => 2, 'name' => 'Alumni Association']]]);

        $this->getJson(route('master.club.society.role.programme.mapping.clubs', 'x'))
            ->assertOk()->assertExactJson(['clubs' => []]);
    }

    public function test_a_club_not_mapped_to_the_course_is_refused(): void
    {
        $this->save(['club_society_master_pk' => 2])
            ->assertStatus(422)
            ->assertJsonPath('errors.club_society_master_pk.0', 'This club/ society is not mapped to the selected course. Map it in Club/ Society Programme Mapping first.');

        $this->assertSame(0, DB::table('club_society_role_programme_mapping')->count());
    }

    public function test_nominations_must_be_at_least_the_posts(): void
    {
        $this->save(['number_of_nomination' => [2 => 4]])
            ->assertStatus(422)
            ->assertJsonPath('errors', ['number_of_nomination.2' => ['Must be at least the number of posts (5).']]);

        // Equal is enough.
        $this->save()->assertOk();
        $this->assertSame(5, (int) DB::table('club_society_role_programme_mapping')->where('club_society_role_master_pk', 2)->value('number_of_nomination'));
    }

    public function test_create_on_a_mapped_pair_is_refused_and_edit_replaces_it(): void
    {
        $this->save()->assertOk();

        $this->save(['role_pks' => [1], 'number_of_post' => [1 => 3]])
            ->assertStatus(422)
            ->assertJsonPath('errors.club_society_master_pk.0', 'This club/ society already has a role mapping for this course. Use Edit on its row to change it.');
        $this->assertSame(2, DB::table('club_society_role_programme_mapping')->count(), 'the existing mapping is untouched');

        $this->save(['mode' => 'edit', 'role_pks' => [1], 'number_of_post' => [1 => 3]])->assertOk();
        $this->assertSame(
            [[1, 3]],
            DB::table('club_society_role_programme_mapping')->get()->map(fn ($r) => [(int) $r->club_society_role_master_pk, (int) $r->number_of_post])->all()
        );
    }
}
