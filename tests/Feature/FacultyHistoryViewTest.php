<?php

namespace Tests\Feature;

use App\Models\FacultyMasterHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The Change History screens of the Faculty View page: the latest-five timeline, View All History,
 * Print History and Download PDF. History rows are written by the real triggers (as
 * FacultyMasterHistoryTest does), against the .env database inside a transaction that is rolled
 * back.
 */
class FacultyHistoryViewTest extends TestCase
{
    use DatabaseTransactions;

    private int $facultyPk;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $hasTrigger = Schema::hasTable('faculty_master_history')
            && Schema::hasColumn('faculty_master_history', 'snapshot')
            && DB::selectOne("SHOW TRIGGERS WHERE `Trigger` = 'trg_faculty_master_history'");
        if (! $hasTrigger) {
            $this->markTestSkipped('faculty_master_history "before" triggers are not installed.');
        }

        $pk = DB::table('faculty_master')->orderBy('pk')->value('pk');
        $user = User::first();
        if (! $pk || ! $user) {
            $this->markTestSkipped('No faculty or user to exercise.');
        }

        $this->facultyPk = (int) $pk;
        $this->user = $user;
        DB::statement('SET @sargam_user_id = '.(int) $user->getAuthIdentifier());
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

    private function setDesignationViaForm(string $value): void
    {
        $this->asFacultyForm(fn () => DB::table('faculty_master')
            ->where('pk', $this->facultyPk)->update(['current_designation' => $value]));
    }

    /** Only this test's history, so rows already in the database do not get in the way. */
    private function onlyThisTestsHistory(): void
    {
        DB::table('faculty_master_history')->where('faculty_master_pk', $this->facultyPk)->delete();
    }

    private function id(): string
    {
        return encrypt($this->facultyPk);
    }

    public function test_previous_and_updated_values_follow_the_change_chain(): void
    {
        // Outside the form: not recorded, just the starting value.
        DB::table('faculty_master')->where('pk', $this->facultyPk)->update(['current_designation' => 'HISTUI-ORIG']);
        $this->onlyThisTestsHistory();

        $this->setDesignationViaForm('HISTUI-SECOND');
        $this->setDesignationViaForm('HISTUI-THIRD');

        $html = $this->actingAs($this->user)->get(route('faculty.history', ['id' => $this->id()]))
            ->assertOk()
            ->assertSee('Back to Faculty Details')
            ->getContent();

        // Newest first: SECOND -> THIRD (updated = current record), then ORIG -> SECOND
        // (updated = the record as it stood before the newer change) — never the current
        // value THIRD for the older change.
        $this->assertMatchesRegularExpression(
            '/HISTUI-SECOND.*?HISTUI-THIRD.*?HISTUI-ORIG.*?HISTUI-SECOND/s',
            $html
        );
        $this->assertSame(2, substr_count($html, '<li class="fh-entry">'));
        // ORIG is only ever a previous value, once.
        $this->assertSame(1, substr_count($html, 'HISTUI-ORIG'));
    }

    public function test_one_save_changing_designation_and_experience_is_one_entry(): void
    {
        $rows = fn (string $pos) => [[
            'Years_Of_Experience' => 3, 'Specialization' => 'HISTUI-SPEC', 'pre_Institutions' => 'X',
            'Position_hold' => $pos, 'duration' => 2, 'Nature_of_Work' => 'W',
            'faculty_master_pk' => $this->facultyPk,
        ]];

        // Starting state, outside the form (not recorded).
        DB::table('faculty_master')->where('pk', $this->facultyPk)->update(['current_designation' => 'HISTUI-D-OLD']);
        DB::table('faculty_experience_map')->where('faculty_master_pk', $this->facultyPk)->delete();
        DB::table('faculty_experience_map')->insert($rows('HISTUI-POS-OLD'));
        $this->onlyThisTestsHistory();

        // What update() does in one Save: faculty_master first, then the experience rewrite.
        $this->asFacultyForm(function () use ($rows) {
            DB::table('faculty_master')->where('pk', $this->facultyPk)->update(['current_designation' => 'HISTUI-D-NEW']);
            DB::table('faculty_experience_map')->where('faculty_master_pk', $this->facultyPk)->delete();
            DB::table('faculty_experience_map')->insert($rows('HISTUI-POS-NEW'));
        });

        $this->assertSame(2, FacultyMasterHistory::where('faculty_master_pk', $this->facultyPk)->count(), 'two stored rows');

        $html = $this->actingAs($this->user)->get(route('faculty.history', ['id' => $this->id()]))
            ->assertOk()->assertSee('2 fields changed')->getContent();

        $this->assertSame(1, substr_count($html, '<li class="fh-entry">'), 'shown as one change');
        $this->assertMatchesRegularExpression('/Current Designation.*?HISTUI-D-OLD.*?HISTUI-D-NEW/s', $html);
        $this->assertMatchesRegularExpression('/Position Held.*?HISTUI-POS-OLD.*?HISTUI-POS-NEW/s', $html);
    }

    /**
     * Rows written before 2026_12_30_000001 can hold changes to other form fields (field_changes):
     * those are not shown, and a row with nothing else is not an entry at all.
     */
    public function test_unlisted_fields_in_old_rows_are_not_shown(): void
    {
        DB::table('faculty_master')->where('pk', $this->facultyPk)->update(['current_designation' => 'HISTUI-OLDROW']);
        $this->onlyThisTestsHistory();
        $this->setDesignationViaForm('HISTUI-OLDROW-NEW');

        // Like the old trigger wrote them: one row with only a mobile change, and the
        // designation row carrying an Email change as well.
        $designationRow = FacultyMasterHistory::where('faculty_master_pk', $this->facultyPk)->value('pk');
        DB::table('faculty_master_history')->where('pk', $designationRow)->update([
            'changed_fields' => 'current_designation,email',
            'field_changes' => json_encode(['email' => ['old' => 'a@example.invalid', 'new' => 'b@example.invalid']]),
        ]);
        $copy = (array) DB::table('faculty_master_history')->where('pk', $designationRow)->first();
        unset($copy['pk']);
        DB::table('faculty_master_history')->insert(array_merge($copy, [
            'changed_fields' => 'mobile',
            'field_changes' => json_encode(['mobile' => ['old' => '9000000000', 'new' => '9000012345']]),
        ]));

        $html = $this->actingAs($this->user)->get(route('faculty.history', ['id' => $this->id()]))
            ->assertOk()
            ->assertSee('1 field changed')
            ->assertDontSee('Mobile Number')
            ->assertDontSee('9000012345')
            ->assertDontSee('b@example.invalid')
            ->getContent();

        $this->assertSame(1, substr_count($html, '<li class="fh-entry">'));
    }

    public function test_view_page_shows_latest_five_and_links_to_all(): void
    {
        $this->onlyThisTestsHistory();
        foreach (range(1, 7) as $n) {
            $this->setDesignationViaForm("HISTUI-V{$n}");
        }

        $html = $this->actingAs($this->user)->get(route('faculty.show', ['id' => $this->id()]))
            ->assertOk()
            ->assertSee('View All History')
            ->assertSee('Print History')
            ->assertSee('Download PDF')
            ->assertSee('Latest 5 changes')
            // The rest of the page is still there.
            ->assertSee('Personal Information')
            ->assertSee('Uploaded Documents')
            ->getContent();

        $this->assertSame(5, substr_count($html, '<li class="fh-entry">'));
        $this->assertStringContainsString('HISTUI-V7', $html);
        // V1 is only the previous value of the 6th change, which is not shown.
        $this->assertDoesNotMatchRegularExpression('/HISTUI-V1\b/', $html);
    }

    public function test_view_all_history_paginates_newest_first(): void
    {
        $this->onlyThisTestsHistory();
        foreach (range(1, 12) as $n) {
            $this->setDesignationViaForm(sprintf('HISTUI-P%02d', $n));
        }

        $page1 = $this->actingAs($this->user)->get(route('faculty.history', ['id' => $this->id()]))
            ->assertOk()->assertSee('of 12 changes')->getContent();
        $this->assertSame(10, substr_count($page1, '<li class="fh-entry">'));
        $this->assertStringContainsString('HISTUI-P12', $page1);

        $page2 = $this->actingAs($this->user)->get(route('faculty.history', ['id' => $this->id(), 'page' => 2]))
            ->assertOk()->getContent();
        $this->assertSame(2, substr_count($page2, '<li class="fh-entry">'));
        // The oldest change: P01 -> P02, worked out across the page edge.
        $this->assertMatchesRegularExpression('/HISTUI-P01.*?HISTUI-P02/s', $page2);
    }

    public function test_print_and_pdf(): void
    {
        $this->onlyThisTestsHistory();
        $this->setDesignationViaForm('HISTUI-PRINT');

        $this->actingAs($this->user)->get(route('faculty.history.print', ['id' => $this->id()]))
            ->assertOk()
            ->assertSee('Faculty Change History')
            ->assertSeeInOrder(['Field Name', 'Previous Value', 'Updated Value', 'Current Designation', 'HISTUI-PRINT'])
            ->assertSee('window.print()', false);

        $pdf = $this->actingAs($this->user)->get(route('faculty.history.pdf', ['id' => $this->id()]));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_history_pages_need_login_and_a_valid_id(): void
    {
        $this->get(route('faculty.history', ['id' => $this->id()]))->assertRedirect();
        $this->get(route('faculty.history.print', ['id' => $this->id()]))->assertRedirect();
        $this->get(route('faculty.history.pdf', ['id' => $this->id()]))->assertRedirect();

        $this->actingAs($this->user)->get(route('faculty.history', ['id' => 'not-an-id']))->assertNotFound();
    }

    public function test_viewing_history_writes_nothing(): void
    {
        $this->setDesignationViaForm('HISTUI-RO');
        $before = FacultyMasterHistory::where('faculty_master_pk', $this->facultyPk)->count();

        $this->actingAs($this->user)->get(route('faculty.show', ['id' => $this->id()]))->assertOk();
        $this->actingAs($this->user)->get(route('faculty.history', ['id' => $this->id()]))->assertOk();
        $this->actingAs($this->user)->get(route('faculty.history.print', ['id' => $this->id()]))->assertOk();

        $this->assertSame($before, FacultyMasterHistory::where('faculty_master_pk', $this->facultyPk)->count());
    }
}
