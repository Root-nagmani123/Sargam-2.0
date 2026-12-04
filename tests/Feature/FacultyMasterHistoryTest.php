<?php

namespace Tests\Feature;

use App\Models\FacultyMasterHistory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The faculty_master_history triggers (2026_12_04_000001). Runs against the .env database inside
 * a transaction, so every row written here is rolled back.
 *
 * The triggers record only while @sargam_history_source = 'faculty_form', which
 * FacultyController::update() (the Faculty edit form) sets around its writes.
 */
class FacultyMasterHistoryTest extends TestCase
{
    use DatabaseTransactions;

    private int $facultyPk;

    protected function setUp(): void
    {
        parent::setUp();

        $hasTrigger = Schema::hasTable('faculty_master_history')
            && DB::selectOne("SHOW TRIGGERS WHERE `Trigger` = 'trg_faculty_master_history'");
        if (! $hasTrigger) {
            $this->markTestSkipped('faculty_master_history triggers are not installed.');
        }

        $pk = DB::table('faculty_master')->orderBy('pk')->value('pk');
        if (! $pk) {
            $this->markTestSkipped('No faculty to exercise.');
        }

        $this->facultyPk = (int) $pk;
        DB::statement('SET @sargam_user_id = 4242');
    }

    protected function tearDown(): void
    {
        DB::statement('SET @sargam_user_id = NULL, @sargam_history_source = NULL, '
            .'@sargam_fexp_faculty = NULL, @sargam_fexp_old = NULL, @sargam_fexp_hist_pk = NULL');
        parent::tearDown();
    }

    /** What FacultyController::update() does around its writes. */
    private function asFacultyForm(callable $writes): void
    {
        $reset = '@sargam_fexp_faculty = NULL, @sargam_fexp_old = NULL, @sargam_fexp_hist_pk = NULL';
        DB::statement("SET @sargam_history_source = 'faculty_form', {$reset}");
        try {
            $writes();
        } finally {
            DB::statement("SET @sargam_history_source = NULL, {$reset}");
        }
    }

    /** update()'s experience step: delete every row, insert the new list. */
    private function rewriteExperience(array $rows): void
    {
        DB::table('faculty_experience_map')->where('faculty_master_pk', $this->facultyPk)->delete();
        foreach ($rows as $row) {
            DB::table('faculty_experience_map')->insert($row + ['faculty_master_pk' => $this->facultyPk]);
        }
    }

    private function currentExperience(): array
    {
        return DB::table('faculty_experience_map')->where('faculty_master_pk', $this->facultyPk)->orderBy('pk')
            ->get(['Years_Of_Experience', 'Specialization', 'pre_Institutions', 'Position_hold', 'duration', 'Nature_of_Work'])
            ->map(fn ($r) => (array) $r)->all();
    }

    private function rowsAfter(int $pk)
    {
        return FacultyMasterHistory::where('faculty_master_pk', $this->facultyPk)->where('pk', '>', $pk)->orderBy('pk')->get();
    }

    public function test_faculty_form_change_is_recorded_with_fields_and_user(): void
    {
        $before = (int) FacultyMasterHistory::max('pk');

        $this->asFacultyForm(fn () => DB::table('faculty_master')->where('pk', $this->facultyPk)
            ->update(['current_designation' => 'HIST-TEST DESIGNATION', 'current_department' => 'HIST-TEST ORG']));

        $rows = $this->rowsAfter($before);
        $this->assertCount(1, $rows);
        $this->assertSame('faculty_master', $rows[0]->change_source);
        $this->assertSame(['current_designation', 'organisation'], $rows[0]->changedFieldList());
        $this->assertSame('HIST-TEST DESIGNATION', $rows[0]->current_designation);
        $this->assertSame('HIST-TEST ORG', $rows[0]->organisation);
        $this->assertSame(4242, (int) $rows[0]->changed_by);
    }

    public function test_changes_outside_the_faculty_form_are_not_recorded(): void
    {
        $before = (int) FacultyMasterHistory::max('pk');

        DB::table('faculty_master')->where('pk', $this->facultyPk)->update(['current_designation' => 'HIST-TEST OUTSIDE']);
        $this->rewriteExperience([['Years_Of_Experience' => 91, 'Specialization' => 'HIST-TEST OUTSIDE']]);

        $this->assertCount(0, $this->rowsAfter($before));
    }

    public function test_untracked_change_and_identical_experience_rewrite_write_nothing(): void
    {
        $before = (int) FacultyMasterHistory::max('pk');
        $same = $this->currentExperience();

        $this->asFacultyForm(function () use ($same) {
            DB::table('faculty_master')->where('pk', $this->facultyPk)->update(['landline_no' => '0000000']);
            $this->rewriteExperience($same);
        });

        $this->assertCount(0, $this->rowsAfter($before));
    }

    public function test_experience_change_writes_one_row_with_the_new_list(): void
    {
        $before = (int) FacultyMasterHistory::max('pk');

        $this->asFacultyForm(fn () => $this->rewriteExperience([
            ['Years_Of_Experience' => 97, 'Specialization' => 'HIST-TEST SPEC', 'pre_Institutions' => 'HIST-TEST INST',
                'Position_hold' => 'HIST-TEST POS 1', 'duration' => 96, 'Nature_of_Work' => 'HIST-TEST WORK'],
            ['Years_Of_Experience' => 95, 'Specialization' => 'HIST-TEST SPEC', 'pre_Institutions' => 'HIST-TEST INST',
                'Position_hold' => 'HIST-TEST POS 2', 'duration' => 94, 'Nature_of_Work' => 'HIST-TEST WORK'],
        ]));

        $rows = $this->rowsAfter($before);
        $this->assertCount(1, $rows, 'one save, one experience history row');
        $this->assertSame('faculty_experience_map', $rows[0]->change_source);
        $this->assertSame(
            ['years_of_experience', 'specialization', 'position_held', 'duration', 'nature_of_work'],
            $rows[0]->changedFieldList()
        );
        $this->assertSame(['97', '95'], $rows[0]->displayValue('years_of_experience'));
        $this->assertSame(['HIST-TEST POS 1', 'HIST-TEST POS 2'], $rows[0]->displayValue('position_held'));
    }

    public function test_one_changed_experience_field_is_the_only_one_flagged(): void
    {
        $base = [['Years_Of_Experience' => 93, 'Specialization' => 'HIST-TEST A', 'pre_Institutions' => 'X',
            'Position_hold' => 'P', 'duration' => 2, 'Nature_of_Work' => 'W']];
        $this->rewriteExperience($base); // outside the form: not recorded
        $before = (int) FacultyMasterHistory::max('pk');

        $changed = $base;
        $changed[0]['duration'] = 3;
        $this->asFacultyForm(fn () => $this->rewriteExperience($changed));

        $rows = $this->rowsAfter($before);
        $this->assertCount(1, $rows);
        $this->assertSame(['duration'], $rows[0]->changedFieldList());
        $this->assertSame(['3'], $rows[0]->displayValue('duration'));
    }

    /**
     * End to end through the route the Faculty edit form really uses: custom.js posts the edit to
     * faculty/store (FacultyController::store) with faculty_id, not to faculty/update.
     */
    public function test_edit_form_save_through_faculty_store_is_recorded(): void
    {
        $user = \App\Models\User::where('user_name', 'lbs0999')->first() ?? \App\Models\User::first();
        $f = DB::table('faculty_master')->where('pk', $this->facultyPk)->first();
        $sector = DB::table('faculty_sector_master')->where('active_inactive', 1)->value('pk');
        if (! $user || ! $f->country_master_pk || ! $f->faculty_type || ! $sector) {
            $this->markTestSkipped('Faculty or user data not complete enough to post the form.');
        }

        $before = (int) FacultyMasterHistory::max('pk');

        $response = $this->actingAs($user)->postJson(route('faculty.store'), [
            'faculty_id' => $this->facultyPk,
            'facultyType' => $f->faculty_type,
            'firstName' => $f->first_name,
            'lastname' => $f->last_name,
            'country' => $f->country_master_pk,
            'state' => $f->state_master_pk,
            'district' => $f->state_district_mapping_pk,
            'city' => $f->city_master_pk,
            'current_designation' => 'HIST-TEST VIA FORM',
            'current_department' => $f->current_department,
            'permanent_address' => $f->Permanent_Address,
            'current_sector' => $f->faculty_sector ?: $sector,
            'experience' => [88],
            'specialization' => ['HIST-TEST FORM SPEC'],
            'institution' => ['X'],
            'position' => ['HIST-TEST FORM POS'],
            'duration' => [7],
            'work' => ['W'],
        ]);

        $response->assertOk()->assertJson(['status' => true]);

        $rows = $this->rowsAfter($before);
        $this->assertGreaterThanOrEqual(1, $rows->count(), 'an edit saved through faculty/store must leave history');
        $master = $rows->firstWhere('change_source', 'faculty_master');
        $this->assertNotNull($master);
        $this->assertContains('current_designation', $master->changedFieldList());
        $this->assertSame('HIST-TEST VIA FORM', $master->current_designation);
        $this->assertSame((int) $user->getAuthIdentifier(), (int) $master->changed_by);
        $experience = $rows->firstWhere('change_source', 'faculty_experience_map');
        $this->assertNotNull($experience);
        $this->assertSame(['HIST-TEST FORM POS'], $experience->displayValue('position_held'));

        // The flag must not outlive the request.
        $this->assertNull(DB::selectOne('SELECT @sargam_history_source AS v')->v);
    }

    public function test_location_and_sector_changes_store_the_names(): void
    {
        $current = DB::table('faculty_master')->where('pk', $this->facultyPk)->first(['city_master_pk', 'faculty_sector']);
        $city = DB::table('city_master')->whereNotNull('city_name')->where('pk', '<>', (int) $current->city_master_pk)
            ->orderBy('pk')->first(['pk', 'city_name']);
        $sector = DB::table('faculty_sector_master')->where('pk', '<>', (int) $current->faculty_sector)
            ->orderBy('pk')->first(['pk', 'name']);
        if (! $city || ! $sector) {
            $this->markTestSkipped('Not enough city or sector master rows.');
        }

        $before = (int) FacultyMasterHistory::max('pk');
        $this->asFacultyForm(fn () => DB::table('faculty_master')->where('pk', $this->facultyPk)
            ->update(['city_master_pk' => $city->pk, 'faculty_sector' => $sector->pk]));

        $rows = $this->rowsAfter($before);
        $this->assertCount(1, $rows);
        $this->assertSame(['city', 'current_sector'], $rows[0]->changedFieldList());
        $this->assertSame($city->city_name, $rows[0]->city_name);
        $this->assertSame($sector->name, $rows[0]->current_sector);
    }
}
