<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\COE\CoeDutyPayController;
use App\Http\Controllers\Admin\COE\VenueAllocationController;
use App\Models\COE\EvaluationMark;
use App\Models\COE\SeatPlan;
use App\Models\User;
use App\Services\COE\DutyPayService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * COE › Duty Pay (2026-12-30): rates (save / revise / deactivate), the Invigilation Duty Report from
 * frozen seating plans, Payment status, Honorarium with evaluation scripts, exports.
 * Development database, in a transaction; fixtures built on existing course / venue / employees.
 */
class CoeDutyPayPagesTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    private DutyPayService $pay;

    /** @var array{course: int, chief: int, mts: int, faculty: int, drive: int, venue: int, designation: int} */
    private array $fx;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::where('user_category', '!=', 'S')->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Super Admin'))->first();
        $course = DB::table('course_master')->value('pk');
        $venue = DB::table('venue_master')->value('venue_id');
        $facultyRow = DB::table('faculty_master as fm')->join('employee_master as em', 'em.pk', '=', 'fm.employee_master_pk')->first(['fm.pk', 'fm.employee_master_pk']);
        $mts = DB::table('employee_master')->whereNotIn('pk', DB::table('faculty_master')->whereNotNull('employee_master_pk')->select('employee_master_pk'))->value('pk');
        $designation = DB::table('designation_master')->where('active_inactive', 1)->value('pk');
        if (! $user || ! $course || ! $venue || ! $facultyRow || ! $mts || ! $designation) {
            $this->markTestSkipped('Needs a user, course, venue, faculty with an employee, another employee and a designation.');
        }

        $this->user = $user;
        $role = Role::create(['name' => 'ZZ Duty Pay Test '.uniqid(), 'guard_name' => 'web']);
        $user->syncRoles([$role]);
        $user->syncPermissions([]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Start from no rates / payments so the figures are this test's own.
        DB::table('coe_duty_rates')->delete();
        DB::table('coe_duty_payments')->delete();
        DB::table('coe_duty_pay_rules')->delete();

        $drive = DB::table('examination_drives')->insertGetId([
            'drive_name' => 'ZZ Duty Pay Drive', 'course_master_pk' => $course, 'phase' => 2026, 'academic_session' => 2026,
            'start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'status' => 1, 'created_date' => now(),
        ]);
        $this->fx = ['course' => (int) $course, 'chief' => (int) $facultyRow->employee_master_pk, 'faculty' => (int) $facultyRow->pk,
            'mts' => (int) $mts, 'drive' => $drive, 'venue' => (int) $venue, 'designation' => (int) $designation];
        $this->pay = app(DutyPayService::class);
    }

    private function grant(): void
    {
        Permission::firstOrCreate(['name' => 'coe_duty_pay', 'guard_name' => 'web']);
        $this->user->roles->first()->givePermissionTo('coe_duty_pay');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->user->refresh();
    }

    private function rate(string $role, float $rate, string $from, string $basis = 'session_completed'): void
    {
        $this->pay->saveRate(['duty_role' => $role, 'rate' => $rate,
            'pay_basis' => $basis, 'effective_from' => $from], $this->user->pk);
    }

    /** A frozen plan with one room: the chief faculty and the MTS on duty. */
    private function frozenPlan(string $examDate, string $publishedAt): void
    {
        $plan = DB::table('coe_seat_plans')->insertGetId([
            'plan_name' => 'ZZ plan '.$examDate, 'course_master_pk' => $this->fx['course'], 'batch' => 2026,
            'exam_name' => 'Written', 'exam_date' => $examDate, 'status' => SeatPlan::STATUS_PUBLISHED, 'published_at' => $publishedAt,
        ]);
        $room = DB::table('coe_seat_plan_venues')->insertGetId(['seat_plan_pk' => $plan, 'venue_id' => $this->fx['venue']]);
        DB::table('coe_seat_plan_venue_invigilator_members')->insert([
            ['seat_plan_venue_pk' => $room, 'role' => 'chief', 'employee_pk' => $this->fx['chief'], 'faculty_pk' => null],
            ['seat_plan_venue_pk' => $room, 'role' => 'mts', 'employee_pk' => $this->fx['mts'], 'faculty_pk' => null],
        ]);
    }

    public function test_without_coe_duty_pay_every_page_is_refused(): void
    {
        foreach (['settings', 'invigilation-duty', 'honorarium'] as $page) {
            $this->actingAs($this->user)->get(route('admin.coe.duty-pay.'.$page))->assertForbidden();
        }
        $this->actingAs($this->user)->postJson(route('admin.coe.duty-pay.rates.store'), [])->assertForbidden();
    }

    public function test_every_page_renders_under_duty_pay(): void
    {
        $this->grant();

        foreach (CoeDutyPayController::PAGES as $page => [$title, , $parent, $crumb]) {
            $this->actingAs($this->user)->get(route('admin.coe.duty-pay.'.$page))
                ->assertOk()->assertSee($title)->assertSeeInOrder(['COE', $parent, $crumb]);
        }
    }

    public function test_the_duty_roles_are_venue_allocations_roles_then_evaluation(): void
    {
        $this->grant();
        $venue = VenueAllocationController::INVIGILATOR_ROLES;
        $roles = DutyPayService::roles();

        // Same keys, order and labels as Venue Allocation, per session; the per-script roles only while evaluation pay is on.
        $evaluation = DutyPayService::WITH_EVALUATION ? ['evaluation'] : [];
        $this->assertSame(array_merge(array_keys($venue), $evaluation), array_keys($roles));
        $this->assertSame(array_keys($venue), DutyPayService::invigilationRoles());
        foreach ($venue as $key => $def) {
            $this->assertSame($def['label'], $roles[$key]['label']);
            $this->assertSame('session', $roles[$key]['kind']);
        }

        // Rate dropdown and both Duty role filters list them.
        $labels = array_column($venue, 'label');
        $settings = $this->actingAs($this->user)->get(route('admin.coe.duty-pay.settings'))->assertOk()->assertSeeInOrder($labels);
        if (DutyPayService::WITH_EVALUATION) {
            $this->assertSame('script', $roles['evaluation']['kind']);
            $settings->assertSeeInOrder([...$labels, 'Evaluation (answer sheets)'])->assertDontSee('Hindi evaluation');
        } else {
            $settings->assertDontSee('Hindi evaluation');
            $this->assertArrayNotHasKey('evaluation', $roles);
            try {
                $this->rate('evaluation', 15, '2026-04-01', 'script');
                $this->fail('an evaluation rate is refused while evaluation pay is off');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('duty_role', $e->errors());
            }
        }
        $this->actingAs($this->user)->get(route('admin.coe.duty-pay.invigilation-duty'))->assertOk()
            ->assertSeeInOrder(['All roles', ...$labels]);
        // A key Venue Allocation no longer has still reads as a name.
        $this->assertSame('Invigilator', DutyPayService::roleLabel('invigilator'));
    }

    public function test_applicable_to_is_read_from_venue_allocations_role_rules(): void
    {
        $applicable = $this->pay->applicableTo();
        $this->assertStringContainsString('Group A-Gazetted', $applicable['chief']);
        $this->assertStringContainsString('Upper Division Clerk', $applicable['assistant']);
        $this->assertStringContainsString('Multi Tasking Staff', $applicable['mts']);

        $this->grant();
        $this->rate('mts', 100, '2026-01-01');
        $this->actingAs($this->user)->get(route('admin.coe.duty-pay.settings'))
            ->assertOk()->assertSee('Multi Tasking Staff')->assertDontSee('name="designation"', false);
    }

    public function test_a_new_rate_archives_the_old_one_and_shows_in_the_history(): void
    {
        $this->grant();

        $this->actingAs($this->user)->postJson(route('admin.coe.duty-pay.rates.store'), [
            'duty_role' => 'chief', 'rate' => 250,
            'pay_basis' => 'session_completed', 'effective_from' => '2026-04-01', 'remarks' => 'O.O. 1/2026',
        ])->assertOk();
        $this->actingAs($this->user)->postJson(route('admin.coe.duty-pay.rates.store'), [
            'duty_role' => 'chief', 'rate' => 300,
            'pay_basis' => 'session_completed', 'effective_from' => '2026-10-01',
        ])->assertOk();

        $this->assertSame(1, DB::table('coe_duty_rates')->where('duty_role', 'chief')->where('status', DutyPayService::STATUS_ACTIVE)->count());
        $this->assertSame(250.0, (float) $this->pay->rateOn('chief', '2026-09-30')->rate);
        $this->assertSame(300.0, (float) $this->pay->rateOn('chief', '2026-10-01')->rate);

        $this->actingAs($this->user)->get(route('admin.coe.duty-pay.settings'))
            ->assertSee('Active (1)')->assertSee('Deactivated (0)')->assertDontSee('Archived')->assertSeeInOrder(['Rate revision history', 'Chief Invigilator', '250 → 300', '01 Oct 2026']);

        // The same effective date corrects the current rate; the old one goes to the history (2027-01-01).
        $rows = DB::table('coe_duty_rates')->where('duty_role', 'chief')->count();
        $this->actingAs($this->user)->postJson(route('admin.coe.duty-pay.rates.store'), [
            'duty_role' => 'chief', 'rate' => 310,
            'pay_basis' => 'session_completed', 'effective_from' => '2026-10-01',
        ])->assertOk();
        $this->assertSame(310.0, (float) (new DutyPayService)->rateOn('chief', '2026-10-01')->rate);
        $this->assertSame($rows + 1, DB::table('coe_duty_rates')->where('duty_role', 'chief')->count(), 'the old rate is kept, archived');
        $this->actingAs($this->user)->get(route('admin.coe.duty-pay.settings'))->assertSee('Active (1)')->assertSee('Deactivated (0)')
            ->assertSee('300 → 310')->assertSee('250 → 300');
        // Only the remarks changed: in place.
        $this->actingAs($this->user)->postJson(route('admin.coe.duty-pay.rates.store'), [
            'duty_role' => 'chief', 'rate' => 310,
            'pay_basis' => 'session_completed', 'effective_from' => '2026-10-01', 'remarks' => 'O.O. 2/2026',
        ])->assertOk();
        $this->assertSame($rows + 1, DB::table('coe_duty_rates')->where('duty_role', 'chief')->count());

        // A revision must take effect after the current rate; a script basis does not fit an invigilator.
        $this->actingAs($this->user)->postJson(route('admin.coe.duty-pay.rates.store'), [
            'duty_role' => 'chief', 'rate' => 320,
            'pay_basis' => 'session_completed', 'effective_from' => '2026-09-01',
        ])->assertStatus(422)->assertJsonValidationErrors('effective_from');
        $this->actingAs($this->user)->postJson(route('admin.coe.duty-pay.rates.store'), [
            'duty_role' => 'mts', 'rate' => 100,
            'pay_basis' => 'script', 'effective_from' => '2026-04-01',
        ])->assertStatus(422)->assertJsonValidationErrors('pay_basis');

        $active = DB::table('coe_duty_rates')->where('duty_role', 'chief')->where('status', 1)->value('pk');
        $this->actingAs($this->user)->postJson(route('admin.coe.duty-pay.rates.deactivate', $active))->assertOk();
        $this->assertSame(250.0, (float) $this->pay->rateOn('chief', '2026-09-30')->rate, 'the archived rate still prices its period');
        $fresh = app(DutyPayService::class);
        $this->assertSame(310.0, (float) $fresh->rateOn('chief', now()->subDay()->toDateString())->rate, 'before the deactivation it still prices');
        $this->assertNull($fresh->rateOn('chief', now()->toDateString()), 'from the deactivation day, no rate (the archived 250 does not come back)');
        $this->actingAs($this->user)->get(route('admin.coe.duty-pay.settings'))->assertSee('310 → Deactivated');
    }

    public function test_a_deactivated_rate_can_be_activated_again_while_the_role_has_no_active_rate(): void
    {
        $this->grant();
        $this->rate('chief', 700, '2026-10-01');
        $old = DB::table('coe_duty_rates')->where('duty_role', 'chief')->value('pk');
        $this->actingAs($this->user);
        $activate = fn () => $this->postJson(route('admin.coe.duty-pay.rates.activate', $old));
        $tab = fn () => $this->get(route('admin.coe.duty-pay.settings', ['status' => DutyPayService::STATUS_DEACTIVATED]))->assertOk();

        $activate()->assertStatus(422);   // it is active
        $this->postJson(route('admin.coe.duty-pay.rates.deactivate', $old))->assertOk();
        $this->assertNull((new DutyPayService)->rateOn('chief', now()->toDateString()));
        $tab()->assertSee('Deactivated (1)')->assertSee(route('admin.coe.duty-pay.rates.activate', $old));

        $activate()->assertOk()->assertJsonPath('message', 'Chief Invigilator rate activated.');
        $this->assertSame(700.0, (float) (new DutyPayService)->rateOn('chief', now()->toDateString())->rate);
        $this->assertSame(1, DB::table('coe_duty_rates')->where('duty_role', 'chief')->where('status', DutyPayService::STATUS_ACTIVE)->count());
        // The history keeps the deactivation; with an active rate there is nothing to activate.
        $tab()->assertSee('700 → Deactivated')->assertDontSee(route('admin.coe.duty-pay.rates.activate', $old));
        $activate()->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'already has an active rate'));
    }

    /** Tester 2027-01-01: Settings showed an Active rate, the report "No rate". */
    public function test_a_rate_saved_after_a_deactivation_applies_from_its_own_earlier_date(): void
    {
        $save = fn (float $rate, string $from) => (new DutyPayService)->saveRate([
            'duty_role' => 'chief', 'rate' => $rate, 'pay_basis' => 'session_completed', 'effective_from' => $from], null);
        $old = $save(700, '2026-12-01');
        (new DutyPayService)->deactivate((int) $old->pk, null);
        DB::table('coe_duty_rates')->where('pk', $old->pk)->update(['modified_date' => '2026-12-31 10:00:00']);
        $save(750, '2026-10-01');

        $rate = fn (string $day) => (float) (new DutyPayService)->rateOn('chief', $day)?->rate;
        $this->assertSame([750.0, 700.0, 750.0, 750.0], array_map($rate, ['2026-11-15', '2026-12-30', '2026-12-31', '2027-01-05']));
    }

    public function test_the_duty_report_prices_completed_sessions_at_the_rate_notified(): void
    {
        $this->grant();
        $this->rate('chief', 300, '2026-04-01');
        $this->rate('chief', 350, '2026-11-05'); // after the freeze: the November duty keeps 300
        $this->rate('mts', 100, '2026-04-01');
        $this->frozenPlan('2026-11-10', '2026-11-01 10:00:00');
        $this->frozenPlan('2026-11-12', '2026-11-01 10:00:00');
        // A plan not frozen gives no duty.
        $this->frozenPlan('2026-11-14', '2026-11-01 10:00:00');
        DB::table('coe_seat_plans')->where('exam_date', '2026-11-14')->update(['status' => SeatPlan::STATUS_ALLOCATED]);

        $report = $this->pay->dutyReport(['month' => '2026-11', 'course' => $this->fx['course']]);
        $chief = collect($report['rows'])->firstWhere('person', $this->fx['chief']);
        $this->assertEquals(['notified' => 2, 'completed' => 2, 'rate' => 300.0, 'amount' => 600.0, 'status' => 'Completed', 'dates' => '10, 12 Nov 2026'],
            array_intersect_key($chief, array_flip(['notified', 'completed', 'rate', 'amount', 'status', 'dates'])));
        $this->assertSame(800.0, $report['kpi']['amount']);

        $this->actingAs($this->user)->get(route('admin.coe.duty-pay.invigilation-duty', ['month' => '2026-11', 'course' => $this->fx['course']]))
            ->assertOk()->assertSee('INVIGILATION DUTY REPORT – NOVEMBER 2026')->assertSee('Rs. 800')
            ->assertSee('Rupees Eight Hundred only')->assertSee('Paid 0 · Pending 0 · Unpaid 0');
    }

    public function test_a_session_whose_exam_is_ahead_is_upcoming_and_not_paid(): void
    {
        $this->rate('chief', 300, '2026-04-01');
        $ahead = now()->addDays(5)->toDateString();
        $this->frozenPlan($ahead, now()->toDateTimeString());

        $row = collect($this->pay->dutyReport(['month' => substr($ahead, 0, 7)])['rows'])->firstWhere('person', $this->fx['chief']);
        $this->assertEquals(['completed' => 0, 'amount' => 0.0, 'status' => 'Upcoming'], array_intersect_key($row, array_flip(['completed', 'amount', 'status'])));
    }

    public function test_coe_marks_pay_paid_pending_or_unpaid_and_every_change_is_logged(): void
    {
        $this->grant();
        $this->rate('chief', 300, '2026-04-01');
        $this->rate('mts', 100, '2026-04-01');
        $this->frozenPlan('2026-11-10', '2026-11-01 10:00:00');
        $route = route('admin.coe.duty-pay.payment-status');
        $chief = $this->fx['chief'];
        $mts = $this->fx['mts'];

        // Nobody marked yet: both Not updated.
        $p = $this->pay->payments('2026-11');
        $this->assertSame(2, $p['not_updated']['persons']);
        $this->assertSame(400.0, $p['total']['amount']);

        // Each status asks for its own details and the confirmation.
        $this->actingAs($this->user)->postJson($route, ['month' => '2026-11', 'status' => 1, 'persons' => [$chief], 'confirm' => 1])
            ->assertStatus(422)->assertJsonValidationErrors(['paid_on', 'payment_mode', 'reference']);
        $this->actingAs($this->user)->postJson($route, ['month' => '2026-11', 'status' => 2, 'persons' => [$chief], 'bill_no' => 'B/1'])
            ->assertStatus(422)->assertJsonValidationErrors('confirm');

        // Pending (bill sent), then Paid: same row, both changes logged.
        $this->actingAs($this->user)->postJson($route, ['month' => '2026-11', 'status' => 2, 'persons' => [$chief, $mts], 'bill_no' => 'COE/INV/NOV/1', 'confirm' => 1])
            ->assertOk()->assertJson(['message' => '2 persons marked as Pending.']);
        $this->actingAs($this->user)->postJson($route, ['month' => '2026-11', 'status' => 1, 'persons' => [$chief], 'confirm' => 1,
            'paid_on' => '2026-12-01', 'payment_mode' => 'Cheque', 'reference' => 'Cheque 004512'])
            ->assertOk()->assertJson(['message' => '1 person marked as Paid.']);
        $this->actingAs($this->user)->postJson($route, ['month' => '2026-11', 'status' => 3, 'persons' => [$mts], 'confirm' => 1,
            'reason' => 'Bank details missing'])->assertOk();

        $this->assertDatabaseHas('coe_duty_payments', ['pay_month' => '2026-11', 'employee_pk' => $chief, 'status' => 1, 'amount' => 300,
            'bill_reference' => 'Cheque 004512', 'payment_mode' => 'Cheque', 'bill_no' => null]);
        $this->assertDatabaseHas('coe_duty_payments', ['pay_month' => '2026-11', 'employee_pk' => $mts, 'status' => 3, 'amount' => null, 'unpaid_reason' => 'Bank details missing']);
        $this->assertSame([[null, 2], [2, 1]], DB::table('coe_duty_payment_logs')->where('pay_month', '2026-11')->where('employee_pk', $chief)
            ->orderBy('pk')->get(['old_status', 'new_status'])->map(fn ($l) => [$l->old_status, (int) $l->new_status])->all());

        $p = $this->pay->payments('2026-11');
        $this->assertSame([1, 300.0], [$p['paid']['persons'], $p['paid']['amount']]);
        $this->assertSame([1, 100.0], [$p['unpaid']['persons'], $p['unpaid']['amount']]);
        $this->assertSame(0, $p['pending']['persons']);
        $this->assertSame(['Unpaid'], array_column($this->pay->payments('2026-11', ['pay_status' => 'Unpaid'])['rows'], 'status'));

        $this->actingAs($this->user)->get(route('admin.coe.duty-pay.invigilation-duty', ['month' => '2026-11', 'tab' => 'payment']))->assertOk()
            ->assertSee('Paid 1 · Pending 0 · Unpaid 1')->assertSee('Mark selected as:')->assertSee('Cheque 004512')->assertSee('Bank details missing');
    }

    public function test_honorarium_adds_evaluation_scripts_to_invigilation(): void
    {
        $this->grant();
        $this->rate('chief', 300, '2026-04-01');
        $this->rate('mts', 100, '2026-04-01');
        if (DutyPayService::WITH_EVALUATION) {
            $this->rate('evaluation', 15, '2026-04-01', 'script');
        }
        $this->frozenPlan('2026-11-10', '2026-11-01 10:00:00');

        $plain = DB::table('subject_master')->insertGetId(['subject_name' => 'ZZ Economics', 'active_inactive' => 1]);
        $hindi = DB::table('subject_master')->insertGetId(['subject_name' => 'ZZ Hindi', 'active_inactive' => 1]);
        $students = DB::table('student_master')->limit(4)->pluck('pk');
        if ($students->count() < 4) {
            $this->markTestSkipped('Needs four students.');
        }
        foreach ($students as $i => $student) {
            DB::table('coe_evaluation_marks')->insert([
                'examination_drive_id' => $this->fx['drive'], 'subject_master_pk' => $i < 3 ? $plain : $hindi, 'component_master_pk' => 1,
                'student_master_pk' => $student, 'marks' => 40, 'is_absent' => 0, 'status' => EvaluationMark::STATUS_APPROVED,
                'evaluated_by_faculty_pk' => $this->fx['faculty'], 'approved_at' => '2026-11-20 10:00:00',
            ]);
        }
        // A draft and an absent mark are not scripts paid for.
        DB::table('coe_evaluation_marks')->where('student_master_pk', $students[1])->where('subject_master_pk', $plain)->update(['is_absent' => 1, 'marks' => null]);

        $data = $this->pay->honorarium($this->fx['course'], null);
        $chief = collect($data['people'])->first(fn ($p) => collect($p['duties'])->contains('duty', 'Invigilation – Chief Invigilator'));
        $this->assertSame('Faculty', $chief['category']);
        if (! DutyPayService::WITH_EVALUATION) {
            // Evaluation pay off: approved scripts are not paid, invigilation only.
            $this->assertSame([['duty' => 'Invigilation – Chief Invigilator', 'n' => 1, 'rate' => 300.0, 'amount' => 300.0]], $chief['duties']);
            $this->assertSame(400.0, $data['total']); // + the MTS's 100
            $this->actingAs($this->user)->get(route('admin.coe.duty-pay.honorarium', ['course' => $this->fx['course'], 'drive' => $this->fx['drive']]))
                ->assertOk()->assertDontSee('answer sheets ·')->assertDontSee('data-placeholder="Duty type"', false)->assertSee('Source: Venue Allocation');
        } else {
        $this->assertSame([
            // The Hindi subject's script is paid at the same Evaluation rate.
            ['duty' => 'Evaluation (answer sheets)', 'n' => 3, 'rate' => 15.0, 'amount' => 45.0],
            ['duty' => 'Invigilation – Chief Invigilator', 'n' => 1, 'rate' => 300.0, 'amount' => 300.0],
        ], $chief['duties']);
        $this->assertSame(345.0, $chief['total']);
        $this->assertSame(445.0, $data['total']); // + the MTS's 100

        $this->actingAs($this->user)->get(route('admin.coe.duty-pay.honorarium', ['course' => $this->fx['course'], 'drive' => $this->fx['drive']]))
            ->assertOk()->assertSee('Evaluation: 3 answer sheets · Rs. 45')->assertDontSee('Hindi evaluation');
        }

        $this->actingAs($this->user)->get(route('admin.coe.duty-pay.export', ['honorarium', 'excel', 'course' => $this->fx['course']]))
            ->assertOk()->assertHeader('content-disposition');
        $this->actingAs($this->user)->get(route('admin.coe.duty-pay.export', ['invigilation-duty', 'excel', 'month' => '2026-11']))
            ->assertOk()->assertHeader('content-disposition');
    }

    public function test_amounts_read_in_indian_words(): void
    {
        $this->assertSame('Rupees Six Thousand One Hundred and Fifty only', DutyPayService::amountInWords(6150));
        $this->assertSame('Rupees Ten Thousand Two Hundred and Eighty only', DutyPayService::amountInWords(10280));
        $this->assertSame('Rupees One Lakh Fifty Thousand only', DutyPayService::amountInWords(150000));
        $this->assertSame('07–09, 12 Nov 2026; 02 Dec 2026', DutyPayService::dayList(['2026-11-12', '2026-11-07', '2026-11-08', '2026-11-09', '2026-12-02']));
    }

    public function test_the_signatures_come_from_signature_master_on_the_page_and_the_pdf(): void
    {
        $this->grant();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        $path = 'coe/signatures/zz-duty-pay-test-'.uniqid().'.png';
        \Illuminate\Support\Facades\Storage::disk('local')->put($path, $png);
        try {
            DB::table('coe_signature_master')->update(['active_inactive' => 2]);
            // Rows without an image, older and newer, lose to the one with an image.
            DB::table('coe_signature_master')->insert(['designation_name' => 'UDC', 'person_name' => 'ZZ OLD', 'signature_path' => 'coe/signatures/zz-gone.png', 'active_inactive' => 1, 'created_date' => now()]);
            DB::table('coe_signature_master')->insert(['designation_name' => 'UDC', 'person_name' => 'ZZ SIGNER', 'signature_path' => $path, 'active_inactive' => 1, 'created_date' => now()]);
            DB::table('coe_signature_master')->insert(['designation_name' => 'UPPER DIVISION CLERK', 'person_name' => 'ZZ NEW', 'signature_path' => '', 'active_inactive' => 1, 'created_date' => now()]);

            $signers = $this->pay->signers();
            $this->assertSame('ZZ SIGNER', $signers[0][0]);
            $this->assertSame('data:image/png;base64,'.base64_encode($png), $signers[0][2]);
            $this->assertNull($signers[1][2]); // no AAO row: a blank line

            $this->actingAs($this->user)->get(route('admin.coe.duty-pay.invigilation-duty'))->assertOk()
                ->assertSee('Signature of ZZ SIGNER', false);
            if (extension_loaded('gd')) { // the PDF's LBSNAA logo needs GD (not in every CLI build here)
                $this->actingAs($this->user)->get(route('admin.coe.duty-pay.export', ['page' => 'invigilation-duty', 'format' => 'pdf']))->assertOk();
            }
        } finally {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($path);
        }
    }
}
