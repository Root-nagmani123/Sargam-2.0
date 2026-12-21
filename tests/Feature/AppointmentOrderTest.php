<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\Master\OfficeBearerController;
use App\Services\ClubSociety\AppointmentOrderService as Orders;
use App\Services\ClubSociety\DrawService as Draw;
use App\Services\ClubSociety\ElectionSetupService as Setup;
use App\Services\ClubSociety\NominationService as Nominations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Concerns\PublishedElectionFixture;
use Tests\TestCase;

/**
 * Club/ Society Election, Phase 3: Stage 2 (positions per society), the appointment
 * order (BRD Feature A) and the Office Bearers list built on its assignments.
 *
 * The course is PublishedElectionFixture's 101st FC; Stage 2 of the Officers' Mess uses
 * a fixed order (Figma 10).
 */
class AppointmentOrderTest extends TestCase
{
    use PublishedElectionFixture;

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

    // ---- Stage 2 ------------------------------------------------------------------

    public function test_stage2_waits_for_every_house_then_the_draw_order_sets_the_position(): void
    {
        $mess = $this->body("Officers' Mess");
        $this->refused(fn () => Draw::runStage2(self::FC, (int) $mess->pk, $this->meta((int) $mess->pk), 1), 'Stage 1');

        $this->drawHouses();

        $members = Draw::stage2Members(self::FC, (int) $mess->pk);
        $this->assertCount(8, $members, 'two Mess Representatives from each of the four Houses');

        $this->messOrder = array_reverse($members->pluck('pk')->map(fn ($p) => (int) $p)->all());
        $this->refused(fn () => Draw::runStage2(self::FC, (int) $mess->pk, ['venue' => 'Ambedkar Hall', 'run_at' => '2026-08-28T11:00', 'run_by' => self::IT_TA, 'witness' => self::IT_TA], 1),
            "Choose the DN or ADN of Officers' Mess");

        $run = Draw::runStage2(self::FC, (int) $mess->pk, $this->meta((int) $mess->pk), 1);
        $this->assertSame('RND-FC101-MS-01', $run->run_code);

        $ranks = DB::table('election_draw_rank')->where('election_draw_run_pk', $run->pk)->orderBy('rank_no')->get();
        $this->assertSame($this->messOrder, $ranks->pluck('student_pk')->map(fn ($p) => (int) $p)->all());
        $this->assertSame(['President (PMC)', 'Secretary', 'Treasurer', 'Member', 'Member', 'Member', 'Member', 'Member'], $ranks->pluck('remark')->all());
        $this->assertSame(['POSITION'], $ranks->pluck('outcome')->unique()->values()->all());
        $this->assertSame($this->posts['Mess Representative'], (int) $ranks[0]->election_post_pk);

        $this->refused(fn () => Draw::runStage2(self::FC, (int) $mess->pk, $this->meta((int) $mess->pk), 1), 'already been run');

        $row = Draw::stage2Overview(self::FC)->firstWhere('pk', $mess->pk);
        $this->assertSame('Done', $row->status);
        $this->assertSame('Ready for Stage 2', Draw::stage2Overview(self::FC)->firstWhere('name', 'Alumni Association')->status);

        $this->get(route('master.election.draw.index', ['course' => self::FC, 'body' => $mess->pk]))
            ->assertOk()
            ->assertSee('RND-FC101-MS-01')
            ->assertSee('President (PMC)');
    }

    // ---- the order ------------------------------------------------------------------

    public function test_the_order_lists_87_office_bearers_in_body_order_and_blocks_until_every_draw_is_run(): void
    {
        $this->drawHouses();
        $this->assertContains("Officers' Mess: Stage 2 has not been run.", Orders::blocking(self::FC));

        $this->drawSocieties();
        $this->assertSame([], Orders::blocking(self::FC));

        $built = Orders::build(self::FC);
        $this->assertSame([64, 23, 0], [$built->ot, $built->staff, $built->vacant]);
        $this->assertSame(87, $built->bodies->sum(fn ($b) => count($b->rows)));
        $this->assertSame(Setup::bodies(self::FC)->pluck('name')->all(), $built->bodies->pluck('name')->all());

        foreach ($built->bodies as $body) {
            $types = collect($body->rows)->pluck('type')->all();
            $this->assertSame($types, collect($types)->sortBy(fn ($t) => $t === 'STAFF' ? 0 : 1)->values()->all(), "{$body->name}: staff first");
        }

        $house = $built->bodies->firstWhere('name', 'Kangchendjunga');
        $ot = collect($house->rows)->where('type', 'OT')->values();
        $this->assertSame('Chief Steward', $ot[0]->responsibility);
        $this->refused(fn () => Orders::publish(self::FC, 1), 'Save the order details');

        $this->get(route('master.election.draw.order.show', ['course' => self::FC]))
            ->assertOk()
            ->assertSee('Preview')
            ->assertSee('87 office bearers: 64 OTs and 23 staff');
    }

    public function test_publishing_locks_the_order_and_the_office_bearers_list_matches_it_row_for_row(): void
    {
        $this->drawHouses();
        $this->drawSocieties();
        $draft = $this->saveOrder();
        $this->assertSame('DRAFT', $draft->status);

        $this->refused(fn () => Orders::saveDraft(self::FC, ['order_no' => 'X', 'order_date' => '2026-02-30', 'signed_by' => self::SIGNER,
            'signer_designation' => 'DD', 'intro' => 'x'], 1), 'date');

        $pdf = Orders::pdf(self::FC, $draft);
        $this->assertStringStartsWith('%PDF', $pdf);

        $built = Orders::build(self::FC);
        $order = Orders::publish(self::FC, 1);

        $this->assertSame('PUBLISHED', $order->status);
        Storage::disk('private')->assertExists($order->pdf_path);
        $this->assertStringStartsWith('%PDF', Storage::disk('private')->get($order->pdf_path));

        $notice = DB::table('notices_notification')->where('pk', $order->notice_pk)->first();
        $this->assertSame(['All', 'all', $order->pdf_path, 'Office order'], [$notice->target_audience, $notice->audience_mode, $notice->document, $notice->notice_type]);

        $this->assertSame(87, DB::table('office_bearer_assignment')->where('course_master_pk', self::FC)->where('status', 'ACTIVE')->count());
        $this->assertSame(0, DB::table('office_bearer_assignment')->where('status', 'DRAFT')->count());
        $this->assertSame(['2026-09-01'], DB::table('office_bearer_assignment')->pluck('start_date')->map(fn ($d) => substr((string) $d, 0, 10))->unique()->values()->all());

        $change = DB::table('office_bearer_change')->where('course_master_pk', self::FC)->get();
        $this->assertCount(1, $change);
        $this->assertSame(['PUBLISH', (int) $order->pk], [$change[0]->change_type, (int) $change[0]->appointment_order_pk]);

        // Locked.
        $this->refused(fn () => $this->saveOrder(), 'can no longer be edited');
        $this->refused(fn () => Orders::publish(self::FC, 1), 'already been published');
        $this->refused(fn () => Setup::saveStaff(self::FC, [], 1), 'The appointment order is published');

        // Office Bearers: the same people, in the same order.
        $expected = $built->bodies->flatMap(fn ($b) => collect($b->rows)->map(fn ($r) => [$b->name, $r->responsibility, $r->name, $r->code]))->values()->all();
        $listed = OfficeBearerController::rows('active', self::FC)
            ->map(fn ($r) => [$r->club_society_name, $r->role_name, $r->officer_bearer_name, $r->ot_code])->values()->all();
        $this->assertCount(87, $listed);
        $this->assertSame($expected, $listed);

        $this->get(route('master.election.draw.order.show', ['course' => self::FC]))
            ->assertOk()
            ->assertSee("This order is published and can't be edited", false)
            ->assertSee('Change History')
            ->assertDontSee('Save details');

        $this->get(route('master.election.draw.order.pdf', ['course' => self::FC]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_the_order_reads_as_the_printed_establishment_order(): void
    {
        $this->assertSame('100वां आधारिक पाठ्यक्रम', Orders::hindiCourseName('100th Foundation Course'));
        $this->assertSame('Phase II', Orders::hindiCourseName('Phase II'));
        $this->assertSame('02 सितंबर, 2025', Orders::hindiDate('2025-09-02'));

        // Staff carry their appellation and designation: "Shri Staff 600, Deputy Director".
        Schema::table('employee_master', function ($t) {
            $t->integer('appellation')->nullable();
            $t->integer('designation_master_pk')->nullable();
        });
        Schema::create('appellation_master', function ($t) {
            $t->increments('pk');
            $t->string('appettation_name');
        });
        Schema::create('designation_master', function ($t) {
            $t->increments('pk');
            $t->string('designation_name');
        });
        DB::table('appellation_master')->insert(['pk' => 1, 'appettation_name' => 'Shri']);
        DB::table('designation_master')->insert(['pk' => 1, 'designation_name' => 'Deputy Director']);
        DB::table('employee_master')->where('pk', 600)->update(['appellation' => 1, 'designation_master_pk' => 1]);

        $this->drawHouses();
        $this->drawSocieties();
        $draft = $this->saveOrder();

        $built = Orders::build(self::FC);
        $chief = collect($built->bodies->firstWhere('name', 'Kangchendjunga')->rows)->firstWhere('responsibility', 'Chief Steward');

        $this->get(route('master.election.draw.order.show', ['course' => self::FC]))
            ->assertOk()
            ->assertSee('लाल बहादुर शास्त्री राष्ट्रीय प्रशासन अकादमी, मसूरी')
            ->assertSee('स्थापना अनुभाग')
            ->assertSee('101वां आधारिक पाठ्यक्रम')
            ->assertSee('दिनांक: ' . Orders::hindiDate($draft->order_date))
            ->assertSee('Name of the Officer, Staff &amp; O.T.s', false)
            ->assertSee('Shri Staff 600, Deputy Director')
            ->assertSee("{$chief->name} {$chief->code}")
            ->assertSee('All LBSNAA through Sargam');

        $this->assertStringStartsWith('%PDF', Orders::pdf(self::FC, $draft));
    }

}
