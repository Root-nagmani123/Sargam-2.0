<?php

namespace Tests\Feature;

use App\Models\EmployeeMasterHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The Change History screens of the Member View page: the latest-five timeline, View All History,
 * Print History and Download PDF — the same layout as FacultyHistoryViewTest covers. History rows
 * are written by the real triggers, against the .env database inside a transaction that is rolled
 * back.
 */
class MemberHistoryViewTest extends TestCase
{
    use DatabaseTransactions;

    private int $memberPk;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $hasTrigger = Schema::hasTable('employee_master_history')
            && Schema::hasColumn('employee_master_history', 'snapshot')
            && DB::selectOne("SHOW TRIGGERS WHERE `Trigger` = 'trg_employee_master_history'");
        if (! $hasTrigger) {
            $this->markTestSkipped('employee_master_history "before" triggers are not installed.');
        }

        $pk = DB::table('employee_master')->orderBy('pk')->value('pk');
        $user = User::query()->orderBy('pk')->first();
        if (! $pk || ! $user) {
            $this->markTestSkipped('No employee or user to exercise.');
        }

        $this->memberPk = (int) $pk;
        $this->user = $user;
        DB::statement('SET @sargam_user_id = '.(int) $user->getAuthIdentifier());
    }

    protected function tearDown(): void
    {
        DB::statement('SET @sargam_user_id = NULL, @sargam_history_source = NULL');
        parent::tearDown();
    }

    /** The member routes are gated on member.pii; Super Admin is entitled. */
    private function actAsAdmin(): static
    {
        $this->actingAs($this->user);
        session(['user_roles' => ['Super Admin']]);

        return $this;
    }

    /** What MemberController::withMemberFormHistory() does around its writes. */
    private function setAddressViaForm(string $value): void
    {
        DB::statement("SET @sargam_history_source = 'member_form'");
        try {
            DB::table('employee_master')->where('pk', $this->memberPk)->update(['current_address' => $value]);
        } finally {
            DB::statement('SET @sargam_history_source = NULL');
        }
    }

    /** Only this test's history, so rows already in the database do not get in the way. */
    private function onlyThisTestsHistory(): void
    {
        DB::table('employee_master_history')->where('employee_master_pk', $this->memberPk)->delete();
    }

    private function id(): string
    {
        return encrypt($this->memberPk);
    }

    public function test_previous_and_updated_values_follow_the_change_chain(): void
    {
        // Outside the form: not recorded, just the starting value.
        DB::table('employee_master')->where('pk', $this->memberPk)->update(['current_address' => 'MHISTUI-ORIG']);
        $this->onlyThisTestsHistory();

        $this->setAddressViaForm('MHISTUI-SECOND');
        $this->setAddressViaForm('MHISTUI-THIRD');

        $html = $this->actAsAdmin()->get(route('member.history', ['id' => $this->id()]))
            ->assertOk()
            ->assertSee('Back to Member Details')
            ->getContent();

        // Newest first: SECOND -> THIRD, then ORIG -> SECOND.
        $this->assertMatchesRegularExpression(
            '/MHISTUI-SECOND.*?MHISTUI-THIRD.*?MHISTUI-ORIG.*?MHISTUI-SECOND/s',
            $html
        );
        $this->assertSame(2, substr_count($html, '<li class="fh-entry">'));
        $this->assertSame(1, substr_count($html, 'MHISTUI-ORIG'));
    }

    public function test_view_page_shows_latest_five_below_uploaded_documents(): void
    {
        $this->onlyThisTestsHistory();
        foreach (range(1, 7) as $n) {
            $this->setAddressViaForm("MHISTUI-V{$n}");
        }

        $html = $this->actAsAdmin()->get(route('member.show', ['id' => $this->id()]))
            ->assertOk()
            ->assertSee('View All History')
            ->assertSee('Print History')
            ->assertSee('Download PDF')
            ->assertSee('Latest 5 changes')
            // Change History is the last card, after Assigned Roles and Uploaded Documents.
            ->assertSeeInOrder(['Assigned Roles', 'Uploaded Documents', 'Change History'])
            ->getContent();

        $this->assertSame(5, substr_count($html, '<li class="fh-entry">'));
        $this->assertStringContainsString('MHISTUI-V7', $html);
        $this->assertDoesNotMatchRegularExpression('/MHISTUI-V1\b/', $html);
    }

    public function test_view_all_history_paginates_newest_first(): void
    {
        $this->onlyThisTestsHistory();
        foreach (range(1, 12) as $n) {
            $this->setAddressViaForm(sprintf('MHISTUI-P%02d', $n));
        }

        $page1 = $this->actAsAdmin()->get(route('member.history', ['id' => $this->id()]))
            ->assertOk()->assertSee('of 12 changes')->getContent();
        $this->assertSame(10, substr_count($page1, '<li class="fh-entry">'));
        $this->assertStringContainsString('MHISTUI-P12', $page1);

        $page2 = $this->actAsAdmin()->get(route('member.history', ['id' => $this->id(), 'page' => 2]))
            ->assertOk()->getContent();
        $this->assertSame(2, substr_count($page2, '<li class="fh-entry">'));
        $this->assertMatchesRegularExpression('/MHISTUI-P01.*?MHISTUI-P02/s', $page2);
    }

    public function test_print_and_pdf(): void
    {
        $this->onlyThisTestsHistory();
        $this->setAddressViaForm('MHISTUI-PRINT');

        $this->actAsAdmin()->get(route('member.history.print', ['id' => $this->id()]))
            ->assertOk()
            ->assertSee('Employee Change History')
            ->assertSeeInOrder(['Field Name', 'Previous Value', 'Updated Value', 'Current Address', 'MHISTUI-PRINT'])
            ->assertSee('window.print()', false);

        $pdf = $this->actAsAdmin()->get(route('member.history.pdf', ['id' => $this->id()]));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_history_pages_need_login_entitlement_and_a_valid_id(): void
    {
        $this->get(route('member.history', ['id' => $this->id()]))->assertRedirect();
        $this->get(route('member.history.print', ['id' => $this->id()]))->assertRedirect();
        $this->get(route('member.history.pdf', ['id' => $this->id()]))->assertRedirect();

        // Logged in but not entitled to member personal data.
        $this->actingAs($this->user);
        session(['user_roles' => ['FC-Sec-Audit']]);
        if (! isSidebarPrivilegedUser()) {
            $this->get(route('member.history', ['id' => $this->id()]))->assertForbidden();
            $this->get(route('member.history.pdf', ['id' => $this->id()]))->assertForbidden();
        }

        $this->actAsAdmin()->get(route('member.history', ['id' => 'not-an-id']))->assertNotFound();
    }

    public function test_viewing_history_writes_nothing(): void
    {
        $this->setAddressViaForm('MHISTUI-RO');
        $before = EmployeeMasterHistory::where('employee_master_pk', $this->memberPk)->count();

        $this->actAsAdmin()->get(route('member.show', ['id' => $this->id()]))->assertOk();
        $this->actAsAdmin()->get(route('member.history', ['id' => $this->id()]))->assertOk();
        $this->actAsAdmin()->get(route('member.history.print', ['id' => $this->id()]))->assertOk();

        $this->assertSame($before, EmployeeMasterHistory::where('employee_master_pk', $this->memberPk)->count());
    }
}
