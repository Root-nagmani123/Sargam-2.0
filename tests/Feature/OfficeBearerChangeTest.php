<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\Master\OfficeBearerController;
use App\Services\ClubSociety\AppointmentOrderService as Orders;
use App\Services\ClubSociety\OfficeBearerChangeService as Changes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\PublishedElectionFixture;
use Tests\TestCase;

/**
 * Club/ Society Election, Phase 4: changes after the order is published (BRD Feature B).
 *
 * PublishedElectionFixture's 101st FC with the order published. In Kangchendjunga the
 * Stewards are slots 1 to 10 (5 women, 5 men; slot 1 is Chief Steward); slots 17 (Dev
 * Chauhan, a man) and 18 (a woman) are nominees below the seat limit. Slot 2 is Yash
 * Thakur (Figma A1 to A5).
 */
class OfficeBearerChangeTest extends TestCase
{
    use PublishedElectionFixture;

    private const KJ = 2;
    private const YASH = 3202;
    private const DEV = 3217;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootElection();
    }

    protected function tearDown(): void
    {
        $this->shutElection();
        parent::tearDown();
    }

    private function publish(): object
    {
        $this->drawHouses();
        $this->drawSocieties();
        $this->saveOrder();

        return Orders::publish(self::FC, 1);
    }

    private function seatOf(int $studentPk): int
    {
        return (int) DB::table('office_bearer_assignment')->where('student_pk', $studentPk)->where('status', 'ACTIVE')->value('pk');
    }

    private function change(array $data): array
    {
        return array_merge(['reason' => 'LEFT', 'effective_date' => '2026-09-15', 'revised_order' => true], $data);
    }

    /** Yash Thakur leaves the course: his House drops him and Dev Chauhan takes the seat. */
    private function replaceYash(): array
    {
        DB::table('student_course_group_map')->where('student_master_pk', self::YASH)->update(['active_inactive' => 0]);

        return Changes::apply($this->seatOf(self::YASH), $this->change(['action' => 'REPLACE', 'student' => self::DEV]), 1);
    }

    // ---- B-13: replacement ------------------------------------------------------------

    public function test_figma_a1_to_a5_yash_thakur_is_replaced_by_the_next_eligible_nominee_dev_chauhan(): void
    {
        $order = $this->publish();
        $yashSeat = $this->seatOf(self::YASH);

        $seat = Changes::seat($yashSeat);
        $suggest = Changes::suggestions($seat);
        $this->assertSame('RND-FC101-KJ-01', $suggest->run->run_code);
        $this->assertSame(['Dev Chauhan', 11], [$suggest->next->name, $suggest->next->rank]);
        $this->assertStringContainsString('⅓ rule met', $suggest->next->check->text);
        $this->assertSame('Leaving this seat', collect($suggest->list)->firstWhere('studentPk', self::YASH)->status);
        $this->assertSame('Holds a post', collect($suggest->list)->firstWhere('studentPk', 3201)->status);

        $this->refused(fn () => Changes::apply($yashSeat, $this->change(['action' => 'REPLACE', 'student' => self::DEV, 'effective_date' => '2026-08-31']), 1), 'cannot be before the order date (01/09/2026)');
        $this->refused(fn () => Changes::apply($yashSeat, $this->change(['action' => 'REPLACE', 'student' => self::DEV, 'reason' => '']), 1), 'Choose the reason');
        $this->refused(fn () => Changes::apply($yashSeat, $this->change(['action' => 'REPLACE', 'student' => 3203]), 1), 'does not hold a post');
        $this->refused(fn () => Changes::apply($yashSeat, $this->change(['action' => 'REPLACE', 'student' => self::DEV, 'reason' => 'OTHER']), 1), 'Describe the reason');

        [$changePk] = $this->replaceYash();

        $old = DB::table('office_bearer_assignment')->where('pk', $yashSeat)->first();
        $this->assertSame(['ENDED', '2026-09-15'], [$old->status, substr((string) $old->end_date, 0, 10)]);
        $new = DB::table('office_bearer_assignment')->where('student_pk', self::DEV)->where('status', 'ACTIVE')->first();
        $this->assertSame(['REPLACEMENT', '2026-09-15', $yashSeat, (int) $old->draw_rank],
            [$new->appointed_via, substr((string) $new->start_date, 0, 10), (int) $new->source_assignment_pk, (int) $new->draw_rank]);

        $change = DB::table('office_bearer_change')->where('pk', $changePk)->first();
        $this->assertSame(['REPLACE', 'LEFT', 11, 1, null], [$change->change_type, $change->reason_code, (int) $change->draw_rank, (int) $change->in_revised_order, $change->appointment_order_pk]);
        $this->assertSame((int) $suggest->run->pk, (int) $change->draw_run_pk);

        // The list updates at once; the old record stays with its end date.
        $names = OfficeBearerController::rows('active', self::FC)->pluck('officer_bearer_name');
        $this->assertCount(87, $names);
        $this->assertContains('Dev Chauhan', $names);
        $this->assertNotContains('Yash Thakur', $names);

        $this->refused(fn () => Changes::apply($yashSeat, $this->change(['action' => 'REMOVE']), 1), 'already been changed');

        // The original order is untouched.
        $this->assertEquals($order, Orders::original(self::FC));
    }

    public function test_the_gender_rule_skips_a_nominee_and_a_manual_choice_that_breaks_it_needs_a_justification(): void
    {
        $this->publish();
        $this->replaceYash();

        // Slot 6 (a man) is removed: the Stewards are now 5 women and 4 men, the seat vacant.
        Changes::apply($this->seatOf(3206), $this->change(['action' => 'REMOVE', 'reason' => 'MEDICAL']), 1);
        $vacant = DB::table('office_bearer_assignment')->where('source_assignment_pk', DB::table('office_bearer_assignment')->where('student_pk', 3206)->value('pk'))->first();
        $this->assertSame('VACANT', $vacant->status);
        $this->refused(fn () => Changes::apply((int) $vacant->pk, $this->change(['action' => 'REMOVE']), 1), 'already vacant');

        // Replacing slot 4 (a man): slot 18, a woman, would leave 3 men against a minimum of 4.
        $seat = Changes::seat($this->seatOf(3204));
        $list = collect(Changes::suggestions($seat)->list)->keyBy('studentPk');
        $this->assertSame('Would break the ⅓ rule', $list[3218]->status);
        $this->assertSame('Holds a post', $list[self::DEV]->status);
        $this->assertSame('Has left the House', $list[self::YASH]->status);
        $this->assertSame([3206, 6], [Changes::suggestions($seat)->next->studentPk, Changes::suggestions($seat)->next->rank]);

        $this->assertNotNull(Changes::manualOptions($seat)->firstWhere('pk', 3218));
        $this->refused(fn () => Changes::apply($seat->a->pk, $this->change(['action' => 'REPLACE', 'student' => 3218]), 1), 'breaks the ⅓ rule. Enter a justification');

        [$pk] = Changes::apply($seat->a->pk, $this->change(['action' => 'REPLACE', 'student' => 3218, 'reason' => 'DN_REQUEST', 'justification' => 'DN asked for her; no man is available.']), 1);
        $change = DB::table('office_bearer_change')->where('pk', $pk)->first();
        $this->assertSame('DN asked for her; no man is available.', $change->justification);
        $this->assertNull($change->draw_rank, 'a manual choice is not from the Stage 1 order');
        $this->assertStringContainsString('breaks the ⅓ rule', $change->rule_check);
        $this->assertSame('MANUAL', DB::table('office_bearer_assignment')->where('pk', $change->new_assignment_pk)->value('appointed_via'));
    }

    public function test_a_steward_and_the_chief_steward_swap_responsibilities(): void
    {
        $this->publish();
        $this->replaceYash();

        $devSeat = $this->seatOf(self::DEV);
        $seat = Changes::seat($devSeat);
        $chief = Changes::swapTargets($seat)->firstWhere('responsibility', 'Chief Steward');
        $this->assertSame(3201, $chief->studentPk);

        $pks = Changes::apply($devSeat, $this->change(['action' => 'ROLE_CHANGE', 'target' => $chief->pk, 'reason' => 'DN_REQUEST', 'revised_order' => false]), 1);
        $this->assertCount(2, $pks);

        $role = fn (int $student) => DB::table('office_bearer_assignment as a')->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->where('a.student_pk', $student)->where('a.status', 'ACTIVE')->value('r.title');
        $this->assertSame(['Chief Steward', 'Steward'], [$role(self::DEV), $role(3201)]);

        $rows = DB::table('office_bearer_change')->whereIn('pk', $pks)->get();
        $this->assertSame([$pks[0]], $rows->pluck('change_group')->map(fn ($g) => (int) $g)->unique()->values()->all());
        $this->assertSame([0], $rows->pluck('in_revised_order')->map(fn ($v) => (int) $v)->unique()->values()->all());
    }

    // ---- B-20 to B-23: revised order and history -----------------------------------------

    public function test_several_changes_go_out_in_one_corrigendum_and_the_original_stays_untouched(): void
    {
        $original = $this->publish();
        $this->replaceYash();
        Changes::apply($this->seatOf(3206), $this->change(['action' => 'REMOVE', 'reason' => 'MEDICAL']), 1);
        Changes::apply($this->seatOf(3203), $this->change(['action' => 'REPLACE', 'student' => 3218, 'reason' => 'MEDICAL', 'revised_order' => false]), 1);

        $this->assertCount(2, Changes::pending(self::FC), 'the change without a revised order is not pending');

        $this->refused(fn () => Changes::publishRevised(self::FC, ['order_date' => '2026-08-30', 'signed_by' => self::SIGNER, 'signer_designation' => 'DD'], 1), 'before the original order');

        $corr = Changes::publishRevised(self::FC, ['order_date' => '2026-09-20', 'signed_by' => self::SIGNER, 'signer_designation' => 'Deputy Director'], 1);
        $this->assertSame(['CORRIGENDUM', 'A-50/21/2026-ADM (Corr. 1)', 1, 'PUBLISHED', (int) $original->pk],
            [$corr->type, $corr->order_no, (int) $corr->corr_no, $corr->status, (int) $corr->parent_order_pk]);
        Storage::disk('private')->assertExists($corr->pdf_path);
        $this->assertStringStartsWith('%PDF', Storage::disk('private')->get($corr->pdf_path));
        $notice = DB::table('notices_notification')->where('pk', $corr->notice_pk)->first();
        $this->assertSame(['All', $corr->pdf_path], [$notice->target_audience, $notice->document]);

        $this->assertCount(0, Changes::pending(self::FC));
        $this->refused(fn () => Changes::publishRevised(self::FC, ['order_date' => '2026-09-21', 'signed_by' => self::SIGNER, 'signer_designation' => 'DD'], 1), 'No change is waiting');
        $this->assertEquals($original, Orders::original(self::FC));

        $history = Changes::history(self::FC);
        $this->assertSame(['PUBLISH', 'REPLACE', 'REMOVE', 'REPLACE'], $history->pluck('type')->all());
        $this->assertSame(['Original order · Published', 'Corr. 1 · Published', 'Corr. 1 · Published', 'No revised order'], $history->pluck('status')->all());
        $this->assertSame(['Yash Thakur', 'Dev Chauhan'], [$history[1]->old->name, $history[1]->new->name]);
        $this->assertTrue($history[2]->new->vacant);

        // A second corrigendum numbers on.
        Changes::apply($this->seatOf(3205), $this->change(['action' => 'REMOVE', 'reason' => 'MEDICAL', 'effective_date' => '2026-09-25']), 1);
        $second = Changes::publishRevised(self::FC, ['order_date' => '2026-09-26', 'signed_by' => self::SIGNER, 'signer_designation' => 'Deputy Director'], 1);
        $this->assertSame('A-50/21/2026-ADM (Corr. 2)', $second->order_no);
    }

    public function test_a_staff_change_notifies_the_people_and_the_dn_adn(): void
    {
        $this->publish();
        $kjBody = $this->body('Kangchendjunga');
        $dnRow = DB::table('office_bearer_assignment as a')->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->where('r.election_body_pk', $kjBody->pk)->where('r.title', "Director's Nominee")->where('a.status', 'ACTIVE')->first(['a.pk', 'a.employee_pk']);

        $this->refused(fn () => Changes::apply((int) $dnRow->pk, $this->change(['action' => 'REPLACE', 'reason' => 'TRANSFERRED', 'employee' => $dnRow->employee_pk]), 1), 'different employee');
        $pks = Changes::apply((int) $dnRow->pk, $this->change(['action' => 'REPLACE', 'reason' => 'TRANSFERRED', 'employee' => self::SIGNER]), 1);
        Changes::notify($pks);

        $receivers = DB::table('notifications')->where('module_name', 'OfficeBearerChange')->pluck('receiver_user_id')->map(fn ($p) => (int) $p)->sort()->values()->all();
        $adn = (int) DB::table('office_bearer_assignment as a')->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->where('r.election_body_pk', $kjBody->pk)->where('r.title', "Director's Associate Nominee")->where('a.status', 'ACTIVE')->value('a.employee_pk');
        $this->assertSame(collect([self::SIGNER, (int) $dnRow->employee_pk, $adn])->sort()->values()->all(), $receivers);

        DB::table('notifications')->delete();
        Changes::notify($this->replaceYash());
        $receivers = DB::table('notifications')->pluck('receiver_user_id')->map(fn ($p) => (int) $p)->all();
        $this->assertContains(self::DEV, $receivers);
        $this->assertContains(self::YASH, $receivers);
        $this->assertContains(self::SIGNER, $receivers, 'the new DN of the House');

        DB::table('notifications')->delete();
        DB::table('election_rule')->where('course_master_pk', self::FC)->update(['notify_on_change' => 0]);
        Changes::notify(Changes::apply($this->seatOf(3203), $this->change(['action' => 'REMOVE']), 1));
        $this->assertSame(0, DB::table('notifications')->count(), 'B-41 off: nobody is notified');
    }

    // ---- screens ---------------------------------------------------------------------------

    public function test_the_screens_read_only_for_others_and_editable_for_the_super_admin(): void
    {
        $this->publish();
        $kj = $this->body('Kangchendjunga');
        $yashSeat = $this->seatOf(self::YASH);
        $url = route('master.office.bearer.course', ['course' => self::FC, 'body' => $kj->pk]);
        $editUrl = route('master.office.bearer.edit', ['assignment' => $yashSeat]);

        $this->get(route('master.office.bearer.index'))->assertOk()->assertSee(route('master.office.bearer.course', ['course' => self::FC]), false);

        $this->get($url)->assertOk()
            ->assertSee('Office Bearers – 101st FC')
            ->assertSee('Only Super Admin can edit')
            ->assertSee('Yash Thakur')
            ->assertSee('Current List')
            ->assertDontSee($editUrl, false);

        $admin = (new \App\Models\User())->forceFill(['pk' => 1, 'user_id' => 1, 'user_category' => 'E']);
        $this->actingAs($admin)->withSession(['user_roles' => ['Super Admin']]);
        $this->get($url)->assertOk()->assertSee($editUrl, false);

        $this->get($editUrl)->assertOk()
            ->assertSee('Update Office Bearer – Kangchendjunga')
            ->assertSee('RND-FC101-KJ-01')
            ->assertSee('Dev Chauhan')
            ->assertSee('Suggested')
            ->assertSee('Prepare a revised appointment order (corrigendum)');

        DB::table('student_course_group_map')->where('student_master_pk', self::YASH)->update(['active_inactive' => 0]);
        $this->post(route('master.office.bearer.update', ['assignment' => $yashSeat]), [
            'action' => 'REPLACE', 'student' => self::DEV, 'reason' => 'LEFT', 'effective_date' => '2026-09-15', 'revised_order' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect($url);

        $this->get($url)->assertOk()->assertSee('Dev Chauhan')->assertSee('obc-highlight', false)->assertSee('Publish Revised Order')->assertSee('(Corr. 1)');

        $this->get(route('master.office.bearer.course', ['course' => self::FC, 'tab' => 'history']))->assertOk()
            ->assertSee('Change History')->assertSee('Awaiting revised order')->assertSee('Rank 11 in RND-FC101-KJ-01')
            ->assertSee('Change History (1)')->assertSee('Showing 2 entries.')->assertSee('Every change made to the office bearers of the 101st FC');

        $this->post(route('master.office.bearer.revised', ['course' => self::FC]), [
            'order_date' => '2026-09-20', 'signed_by' => self::SIGNER, 'signer_designation' => 'Deputy Director',
        ])->assertSessionHasNoErrors();
        $corr = DB::table('appointment_order')->where('type', 'CORRIGENDUM')->first();

        $this->get(route('master.office.bearer.order.pdf', ['course' => self::FC, 'order' => $corr->pk]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('master.office.bearer.history.export', ['course' => self::FC, 'format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('master.office.bearer.history.export', ['course' => self::FC, 'format' => 'xlsx']))->assertOk();
    }
}
