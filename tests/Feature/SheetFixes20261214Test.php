<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Fixes for the tester's sheet re-check of 14-12-2026 (Employee / Faculty Master):
 *   row 13      — Member and Faculty listings show active records first, then inactive;
 *   rows 6, 15  — Faculty Type comes from Faculty Type Master (active only; an inactive current
 *                 type is still offered on Edit so the record opens with its own type);
 *   rows 7, 16  — Last Name is optional on the Faculty Add and Edit forms;
 *   row 17      — Faculty View shows the uploaded documents.
 *
 * Runs against the .env database inside a transaction that is rolled back.
 */
class SheetFixes20261214Test extends TestCase
{
    use RollsBackAgainstAppDatabase;

    private function admin()
    {
        return $this->as($this->staffWithRole('Super Admin'), ['Super Admin']);
    }

    /** Badge sequence (Active / Inactive) of one grid's JSON feed, as the page requests it. */
    private function gridStatuses(string $route, array $order): array
    {
        $json = $this->admin()
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route($route, [
                'draw' => 1, 'start' => 0, 'length' => 5000,
                'search' => ['value' => '', 'regex' => 'false'],
                'order' => $order,
            ]))
            ->assertOk()
            ->json();

        return collect($json['data'])
            ->map(fn ($row) => str_contains($row['status'], 'Inactive') ? 'Inactive' : 'Active')
            ->all();
    }

    private function assertActiveBeforeInactive(array $statuses, string $what): void
    {
        $firstInactive = array_search('Inactive', $statuses, true);
        if ($firstInactive === false || ! in_array('Active', $statuses, true)) {
            $this->markTestSkipped("{$what}: needs both active and inactive rows to check the order.");
        }

        $this->assertNotContains('Active', array_slice($statuses, $firstInactive), "{$what}: an active row comes after an inactive one");
    }

    public function test_member_listing_shows_active_first(): void
    {
        $this->assertActiveBeforeInactive($this->gridStatuses('member.index', []), 'Member list');
    }

    public function test_faculty_listing_shows_active_first(): void
    {
        // The faculty grid's builder sends order on column 1 by default; check both shapes.
        $this->assertActiveBeforeInactive($this->gridStatuses('faculty.index', []), 'Faculty list');
        $this->assertActiveBeforeInactive(
            $this->gridStatuses('faculty.index', [['column' => 1, 'dir' => 'asc']]),
            'Faculty list (default client order)'
        );
    }

    private function anyFacultyPk(): int
    {
        $pk = DB::table('faculty_master')->orderBy('pk')->value('pk');
        if (! $pk) {
            $this->markTestSkipped('No faculty to exercise.');
        }

        return (int) $pk;
    }

    public function test_faculty_type_comes_from_the_master_on_add_and_edit(): void
    {
        $inactivePk = DB::table('faculty_type_master')->insertGetId([
            'faculty_type_name' => 'SHEET-TEST INACTIVE TYPE',
            'shot_faculty_type_name' => 'STI',
            'active_inactive' => 0,
        ], 'pk');
        $activeName = DB::table('faculty_type_master')->where('active_inactive', 1)->orderByDesc('pk')->value('faculty_type_name');

        $create = $this->admin()->get(route('faculty.create'))->assertOk()->getContent();
        $this->assertStringNotContainsString('SHEET-TEST INACTIVE TYPE', $create, 'Add form lists an inactive Faculty Type');
        $this->assertStringContainsString(e($activeName), $create);

        $facultyPk = $this->anyFacultyPk();
        DB::table('faculty_master')->where('pk', $facultyPk)->update(['faculty_type' => $inactivePk]);

        $edit = $this->admin()->get(route('faculty.edit', encrypt($facultyPk)))->assertOk()->getContent();
        $this->assertStringContainsString('SHEET-TEST INACTIVE TYPE (Inactive)', $edit, 'Edit form drops the faculty\'s own (inactive) type');
        $this->assertStringContainsString(e($activeName), $edit, 'Edit form does not list the master\'s types');
    }

    public function test_last_name_is_not_required_on_add_or_edit(): void
    {
        $pages = [
            'Add' => $this->admin()->get(route('faculty.create'))->assertOk()->getContent(),
            'Edit' => $this->admin()->get(route('faculty.edit', encrypt($this->anyFacultyPk())))->assertOk()->getContent(),
        ];

        foreach ($pages as $form => $html) {
            $this->assertSame(1, preg_match('/<input\b[^>]*name="lastname"[^>]*>/s', $html, $m), "{$form}: lastname input not found");
            $this->assertDoesNotMatchRegularExpression('/\srequired\b/', $m[0], "{$form}: Last Name input is still required");
        }

        $js = file_get_contents(public_path('admin_assets/js/custom.js'));
        $this->assertDoesNotMatchRegularExpression("/name:\s*'lastname'/", $js, 'custom.js still blocks Save on an empty Last Name');
    }

    public function test_faculty_view_shows_uploaded_documents(): void
    {
        $facultyPk = $this->anyFacultyPk();
        DB::table('faculty_master')->where('pk', $facultyPk)->update([
            'Doc_uplode_path' => 'faculty/faculty_documents/sheet-test-doc.pdf',
            'Rech_Publi_Upload_path' => null,
            'Professional_Memberships_doc_upload_path' => 'faculty/professional_memberships/sheet-test-pm.pdf',
        ]);

        $html = $this->admin()->get(route('faculty.show', encrypt($facultyPk)))->assertOk()->getContent();

        $this->assertStringContainsString('Uploaded Documents', $html);
        $this->assertStringContainsString(asset('storage/faculty/faculty_documents/sheet-test-doc.pdf'), $html);
        $this->assertStringContainsString(asset('storage/faculty/professional_memberships/sheet-test-pm.pdf'), $html);
        $this->assertStringContainsString('Not uploaded', $html);
    }
}
