<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\Master\OfficeBearerController;
use App\Services\ClubSociety\AppointmentOrderService as Orders;
use App\Services\ClubSociety\CarryForwardService as CarryForward;
use App\Services\ClubSociety\ElectionSetupService as Setup;
use App\Services\ClubSociety\OfficeBearerChangeService as Changes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\PublishedElectionFixture;
use Tests\TestCase;

/**
 * Club/ Society Election, Phase 5: Copy to Next Course (BRD Feature C).
 *
 * The 101st FC of PublishedElectionFixture, order published (87 office bearers: 64 OTs,
 * 23 staff), carried to "IAS Phase I" (102), which starts later and has no Election
 * Rules. Six OT office bearers are not enrolled in Phase I (other services), so the
 * Figma example holds: 87 seats, 81 copied, 6 vacant.
 */
class CarryForwardTest extends TestCase
{
    use PublishedElectionFixture;

    private const PHASE1 = 102;
    private const EARLIER = 99;
    /** OT office bearers not enrolled in Phase I: two Stewards (one the Chief), a Mess member, HJ and SSS members. */
    private const NOT_ENROLLED = [3101, 3102, 3311, 3413, 3415, 3416];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootElection();

        DB::table('course_master')->insert([
            ['pk' => self::PHASE1, 'course_name' => 'IAS Professional Course Phase I', 'couse_short_name' => 'IAS Phase I', 'start_year' => '2026-12-15'],
            ['pk' => self::EARLIER, 'course_name' => '100th Foundation Course', 'couse_short_name' => '100th FC', 'start_year' => '2025-08-20'],
        ]);
        foreach (DB::table('student_master')->pluck('pk') as $pk) {
            if (! in_array((int) $pk, self::NOT_ENROLLED, true)) {
                DB::table('student_master_course__map')->insert(['student_master_pk' => $pk, 'course_master_pk' => self::PHASE1]);
            }
        }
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

    private function snapshot(int $coursePk): array
    {
        return DB::table('office_bearer_assignment')->where('course_master_pk', $coursePk)->orderBy('pk')
            ->get(['pk', 'student_pk', 'employee_pk', 'status', 'end_date'])->map(fn ($r) => (array) $r)->all();
    }

    // ---- C-01: targets ----------------------------------------------------------------

    public function test_only_later_courses_without_office_bearers_are_offered(): void
    {
        $this->publish();
        $this->assertSame([self::PHASE1], CarryForward::targets(self::FC)->pluck('pk')->all(), 'not the FC itself, not the 100th FC');

        CarryForward::copy(self::FC, self::PHASE1, [], 1);
        $this->assertSame([], CarryForward::targets(self::FC)->pluck('pk')->all(), 'Phase I now has office bearers');
        $this->refused(fn () => CarryForward::copy(self::FC, self::PHASE1, [], 1), 'no office bearers yet');
    }

    public function test_a_later_course_is_offered_only_when_at_least_half_the_ot_office_bearers_are_enrolled(): void
    {
        $this->publish();
        $holders = DB::table('office_bearer_assignment')->where('course_master_pk', self::FC)->where('status', 'ACTIVE')
            ->where('person_type', 'OT')->pluck('student_pk')->map(fn ($p) => (int) $p)->all();
        $this->assertCount(64, $holders);

        // An unrelated in-service course (nobody enrolled), one with 31 of 64, one with 32 of 64 through Houses.
        DB::table('course_master')->insert([
            ['pk' => 104, 'course_name' => 'In-Service Programme', 'couse_short_name' => 'IST-2027', 'start_year' => '2027-01-10'],
            ['pk' => 105, 'course_name' => 'Short Attachment', 'couse_short_name' => 'ATT-2027', 'start_year' => '2027-02-01'],
            ['pk' => 106, 'course_name' => 'IAS Professional Course Phase II', 'couse_short_name' => 'IAS Phase II', 'start_year' => '2027-03-01'],
        ]);
        foreach (array_slice($holders, 0, 31) as $pk) {
            DB::table('student_master_course__map')->insert(['student_master_pk' => $pk, 'course_master_pk' => 105]);
        }
        $house = (int) DB::table('group_type_master_course_master_map')->insertGetId(['type_name' => 20, 'group_name' => 'Phase II House', 'course_name' => 106]);
        foreach (array_slice($holders, 0, 32) as $pk) {
            DB::table('student_course_group_map')->insert(['student_master_pk' => $pk, 'group_type_master_course_master_map_pk' => $house]);
        }

        $targets = CarryForward::targets(self::FC)->keyBy('pk');
        $this->assertSame([self::PHASE1, 106], $targets->keys()->all(), 'not the in-service course, not 31 of 64');
        $this->assertSame([58, 64], [$targets[self::PHASE1]->enrolled, $targets[self::PHASE1]->of]);
        $this->assertSame(32, $targets[106]->enrolled);
        $this->refused(fn () => CarryForward::copy(self::FC, 105, [], 1), 'no office bearers yet');

        $admin = (new \App\Models\User())->forceFill(['pk' => 1, 'user_id' => 1, 'user_category' => 'E']);
        $this->actingAs($admin)->withSession(['user_roles' => ['Super Admin']]);
        $this->get(route('master.office.bearer.course', ['course' => self::FC]))->assertOk()
            ->assertSee('IAS Phase I · 58 of 64 OT office bearers enrolled')
            ->assertDontSee('IST-2027');
    }

    // ---- C-04 to C-08, C-11 ---------------------------------------------------------------

    public function test_the_101st_fc_is_copied_to_phase_i_81_copied_and_6_vacant(): void
    {
        $this->publish();
        $before = $this->snapshot(self::FC);

        $review = CarryForward::review(self::FC, self::PHASE1, ['ot' => true, 'staff' => true]);
        $this->assertSame([87, 81, 6, 6, true], [$review->total, $review->copy, $review->notEnrolled, $review->attention, $review->createsRules]);
        $this->assertEqualsCanonicalizing(self::NOT_ENROLLED, $review->rows->where('status', 'NOT_ENROLLED')->pluck('studentPk')->all());
        $this->assertSame(0, DB::table('office_bearer_assignment')->where('course_master_pk', self::PHASE1)->count(), 'the review writes nothing');

        $result = CarryForward::copy(self::FC, self::PHASE1, ['ot' => '1', 'staff' => '1'], 1);
        $this->assertSame([81, 6, null], [$result->copied, $result->vacant, $result->order]);

        // The source is untouched.
        $this->assertSame($before, $this->snapshot(self::FC));

        // Phase I has its own Election Rules, bodies and seats, copied from the FC.
        $this->assertSame(self::FC, (int) Setup::rule(self::PHASE1)->copied_from_course_pk);
        $this->assertSame(Setup::bodies(self::FC)->pluck('name')->all(), Setup::bodies(self::PHASE1)->pluck('name')->all());

        $rows = DB::table('office_bearer_assignment')->where('course_master_pk', self::PHASE1)->get();
        $this->assertSame(['ACTIVE' => 81, 'VACANT' => 6], $rows->countBy('status')->sortKeys()->all());
        $this->assertSame(87, $rows->whereNotNull('source_assignment_pk')->count());
        $this->assertSame(0, $rows->whereIn('student_pk', self::NOT_ENROLLED)->count());

        // The Office Bearers list of Phase I matches the FC, minus the six.
        $fc = OfficeBearerController::rows('active', self::FC)->map(fn ($r) => [$r->club_society_name, $r->role_name, $r->officer_bearer_name]);
        $p1 = OfficeBearerController::rows('active', self::PHASE1)->map(fn ($r) => [$r->club_society_name, $r->role_name, $r->officer_bearer_name]);
        $this->assertCount(81, $p1);
        $this->assertSame(81, $p1->filter(fn ($r) => $fc->contains($r))->count());

        // C-11: the copy is the first entry of Phase I's Change History.
        $history = Changes::history(self::PHASE1);
        $this->assertSame(['COPY'], $history->pluck('type')->all());
        $this->assertSame('Copied (no order)', $history[0]->status);
        $base = Changes::baseline(self::PHASE1);
        $this->assertSame(['101st FC', null], [$base->source->short, $base->order]);
        $this->assertSame([self::PHASE1, self::FC], array_map('intval', [DB::table('office_bearer_change')->where('change_type', 'COPY')->value('course_master_pk'), DB::table('office_bearer_change')->where('change_type', 'COPY')->value('source_course_pk')]));
    }

    public function test_c07_the_copy_takes_the_list_as_changed_through_feature_b(): void
    {
        $this->publish();
        DB::table('student_course_group_map')->where('student_master_pk', 3202)->update(['active_inactive' => 0]);
        Changes::apply((int) DB::table('office_bearer_assignment')->where('student_pk', 3202)->where('status', 'ACTIVE')->value('pk'), [
            'action' => 'REPLACE', 'student' => 3217, 'reason' => 'LEFT', 'effective_date' => '2026-09-15', 'revised_order' => true,
        ], 1);

        CarryForward::copy(self::FC, self::PHASE1, [], 1);
        $copied = DB::table('office_bearer_assignment')->where('course_master_pk', self::PHASE1)->where('status', 'ACTIVE')->pluck('student_pk')->map(fn ($p) => (int) $p)->all();
        $this->assertContains(3217, $copied, 'Dev Chauhan');
        $this->assertNotContains(3202, $copied, 'Yash Thakur');
    }

    public function test_c05_an_enrolled_ot_can_take_a_seat_whose_holder_is_not_enrolled(): void
    {
        $this->publish();
        $review = CarryForward::review(self::FC, self::PHASE1, []);
        $seat = $review->rows->firstWhere('studentPk', 3102);
        $this->assertTrue($review->options->contains('pk', 3117), 'an enrolled OT without a post');
        $this->assertFalse($review->options->contains('pk', 3103), 'already copied with a post');

        $this->refused(fn () => CarryForward::copy(self::FC, self::PHASE1, ['choice' => [$seat->pk => 3101]], 1), 'choose an OT enrolled in IAS Phase I');
        $other = $review->rows->firstWhere('studentPk', 3101);
        $this->refused(fn () => CarryForward::copy(self::FC, self::PHASE1, ['choice' => [$seat->pk => 3117, $other->pk => 3117]], 1), 'already chosen for another seat');

        $result = CarryForward::copy(self::FC, self::PHASE1, ['choice' => [$seat->pk => 3117]], 1);
        $this->assertSame([82, 5], [$result->copied, $result->vacant]);
        $row = DB::table('office_bearer_assignment')->where('course_master_pk', self::PHASE1)->where('student_pk', 3117)->first();
        $this->assertSame(['ACTIVE', 'MANUAL', (int) $seat->pk], [$row->status, $row->appointed_via, (int) $row->source_assignment_pk]);
    }

    public function test_c03_staff_left_out_and_an_order_published_with_the_copy(): void
    {
        $this->publish();
        $result = CarryForward::copy(self::FC, self::PHASE1, [
            'ot' => '1', 'staff' => '0', 'publish' => '1',
            'order_no' => 'B-12/2026-ADM', 'order_date' => '2026-12-20', 'signed_by' => self::SIGNER, 'signer_designation' => 'Deputy Director',
        ], 1);

        $this->assertSame([58, 29], [$result->copied, $result->vacant], '58 enrolled OTs; 23 staff seats and 6 OT seats vacant');
        $order = $result->order;
        $this->assertSame(['ORIGINAL', 'PUBLISHED', 'B-12/2026-ADM'], [$order->type, $order->status, $order->order_no]);
        Storage::disk('private')->assertExists($order->pdf_path);
        $this->assertNotNull(DB::table('notices_notification')->where('pk', $order->notice_pk)->value('pk'));
        $this->assertSame(['2026-12-20'], DB::table('office_bearer_assignment')->where('course_master_pk', self::PHASE1)->pluck('start_date')->map(fn ($d) => substr((string) $d, 0, 10))->unique()->values()->all());
        $this->assertSame('Original order · Published', Changes::history(self::PHASE1)[0]->status);

        // Feature B on Phase I: fill a vacant staff seat; it can go into a corrigendum of Phase I's order.
        $dnSeat = DB::table('office_bearer_assignment as a')->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->where('a.course_master_pk', self::PHASE1)->where('a.status', 'VACANT')->where('r.title', "Director's Nominee")->value('a.pk');
        $this->refused(fn () => Changes::apply((int) $dnSeat, ['action' => 'REPLACE', 'employee' => 600, 'reason' => 'OTHER', 'remarks' => 'x', 'effective_date' => '2026-12-19'], 1), 'cannot be before the order date (20/12/2026)');
        Changes::apply((int) $dnSeat, ['action' => 'REPLACE', 'employee' => 600, 'reason' => 'OTHER', 'remarks' => 'Seat filled', 'effective_date' => '2026-12-21', 'revised_order' => true], 1);
        $this->assertCount(1, Changes::pending(self::PHASE1));
        $corr = Changes::publishRevised(self::PHASE1, ['order_date' => '2026-12-22', 'signed_by' => self::SIGNER, 'signer_designation' => 'DD'], 1);
        $this->assertSame('B-12/2026-ADM (Corr. 1)', $corr->order_no);
    }

    public function test_a_target_with_its_own_rules_keeps_them_and_unmatched_seats_are_not_copied(): void
    {
        $this->publish();
        // Phase I set up its own rules; two of its four Houses are named differently.
        foreach (['Nanda Devi', 'Stok Kangri', 'Annapurna', 'Rohtang'] as $name) {
            DB::table('group_type_master_course_master_map')->insert(['type_name' => 20, 'group_name' => $name, 'course_name' => self::PHASE1]);
        }
        $this->seedDefaultClubMapping(self::PHASE1);
        Setup::createDefaults(self::PHASE1, 1);
        $this->assertSame(4, Setup::bodies(self::PHASE1)->where('kind', 'HOUSE')->count());

        $review = CarryForward::review(self::FC, self::PHASE1, []);
        $this->assertFalse($review->createsRules);
        $this->assertSame(26, $review->rows->where('status', 'NOT_IN_RULES')->count(), 'Kangchendjunga and Namcha Barwa: 2 × 13 seats');
        $this->assertSame(['Kangchendjunga', 'Namcha Barwa'], $review->rows->where('status', 'NOT_IN_RULES')->pluck('body')->unique()->sort()->values()->all());

        $result = CarryForward::copy(self::FC, self::PHASE1, [], 1);
        $this->assertSame(61, $result->copied + $result->vacant, 'two Houses and the four societies');
        $this->assertSame(8, Setup::bodies(self::PHASE1)->count(), 'no body added');
        $this->assertSame(0, DB::table('office_bearer_assignment as a')->join('election_responsibility as r', 'r.pk', '=', 'a.election_responsibility_pk')
            ->where('r.election_body_pk', Setup::bodies(self::PHASE1)->firstWhere('name', 'Rohtang')->pk)->count(), 'Rohtang gets nothing');
    }

    public function test_a_copied_list_without_an_order_can_still_be_changed_without_a_revised_order(): void
    {
        $this->publish();
        CarryForward::copy(self::FC, self::PHASE1, [], 1);

        $vacant = DB::table('office_bearer_assignment')->where('course_master_pk', self::PHASE1)->where('status', 'VACANT')->where('person_type', 'OT')->first();
        $seat = Changes::seat((int) $vacant->pk);
        $this->assertNull($seat->order);
        $this->assertNull(Changes::suggestions($seat)->next, 'no Stage 1 in Phase I');
        $this->assertTrue(Changes::manualOptions($seat)->contains('pk', 3117), 'Phase I enrolled OTs');

        [$pk] = Changes::apply((int) $vacant->pk, ['action' => 'REPLACE', 'student' => 3117, 'reason' => 'OTHER', 'remarks' => 'Fill Seat', 'effective_date' => now('Asia/Kolkata')->toDateString(), 'revised_order' => true], 1);
        $this->assertSame(0, (int) DB::table('office_bearer_change')->where('pk', $pk)->value('in_revised_order'));
        $this->assertCount(0, Changes::pending(self::PHASE1));
    }

    // ---- screens --------------------------------------------------------------------------

    public function test_the_dialog_review_and_copied_list_screens(): void
    {
        $this->publish();
        $admin = (new \App\Models\User())->forceFill(['pk' => 1, 'user_id' => 1, 'user_category' => 'E']);
        $this->actingAs($admin)->withSession(['user_roles' => ['Super Admin']]);

        $this->get(route('master.office.bearer.course', ['course' => self::FC]))->assertOk()
            ->assertSee('Copy to Next Course')
            ->assertSee('IAS Phase I')
            ->assertSee('OT office bearers (64)')
            ->assertSee('DN/ADN and Accountant-cum-clerks (23)')
            ->assertSee('Run a new election drive');

        $this->get(route('master.office.bearer.copy.review', ['course' => self::FC, 'to' => self::PHASE1, 'method' => 'NEW_DRIVE']))
            ->assertRedirect(route('master.election.rules.index', ['course' => self::PHASE1]));

        $this->get(route('master.office.bearer.copy.review', ['course' => self::FC, 'to' => self::PHASE1, 'method' => 'COPY', 'ot' => 1, 'staff' => 1]))->assertOk()
            ->assertSee('Review before copying')
            ->assertSee('Needs attention (6)')
            ->assertSee('Not enrolled in IAS Phase I.')
            ->assertSee('Leave seat vacant')
            ->assertSee('Copy 81 Office Bearers')
            ->assertSee('Copy Office Bearers – 101st FC to IAS Phase I')->assertSee('64 OTs · 23 staff')->assertSee('58 OTs · 23 staff')
            ->assertSee('6 office bearers are not enrolled in IAS Phase I')->assertSee('OT Code A01');

        $this->post(route('master.office.bearer.copy', ['course' => self::FC]), ['to' => self::PHASE1, 'ot' => 1, 'staff' => 1, 'publish' => 0])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('master.office.bearer.course', ['course' => self::PHASE1]));

        $this->get(route('master.office.bearer.course', ['course' => self::PHASE1]))->assertOk()
            ->assertSee('Office Bearers – IAS Phase I')
            ->assertSee('Copied from the 101st FC on')
            ->assertSee('81 office bearers in place;')
            ->assertSee('6 seats are vacant because those OTs are not in IAS Phase I; use Fill Seat', false)
            ->assertSee('No appointment order for this course');
        // Figma B5: the vacant seat names whose it was and why (A01 is Nanda Devi's Chief Steward, not in Phase I).
        $nandaDevi = (int) DB::table('election_body')->where('course_master_pk', self::PHASE1)->where('name', 'like', 'Nanda Devi%')->value('pk');
        $this->get(route('master.office.bearer.course', ['course' => self::PHASE1, 'body' => $nandaDevi]))->assertOk()
            ->assertSee('Seat vacant')->assertSee('A01 · not in IAS Phase I')->assertSee('btn-primary text-nowrap" href', false);
        $this->get(route('master.office.bearer.course', ['course' => self::PHASE1, 'tab' => 'history']))->assertOk()->assertSee('Copied from another course');
        $this->get(route('master.office.bearer.copy.review', ['course' => self::FC, 'to' => self::EARLIER]))->assertSessionHasErrors('to');
    }
}
