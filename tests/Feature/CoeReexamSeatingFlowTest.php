<?php

namespace Tests\Feature;

use App\Models\BuildingFloorRoomMapping;
use App\Models\BuildingMaster;
use App\Models\COE\Reexam;
use App\Models\COE\ReexamCandidate;
use App\Models\COE\RollNumberAllocation;
use App\Models\COE\SeatAllocation;
use App\Models\COE\SeatPlan;
use App\Models\ExaminationDrive;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * COE Re-exam and Venue Allocation: a re-exam is not seated (decided 2026-12-07: the venue
 * stays the same throughout the course). A re-exam drive is not offered or accepted, and a
 * plan made for one earlier is not listed; the main drive is unchanged (whole cohort).
 * Development database, in a transaction.
 *
 * Fixture (as CoeVenueAllocationFlowTest): roll numbers for an unnumbered batch of a course,
 * a throwaway examination room; then a main drive with one component and its re-exam
 * (the link and candidates written directly: creating a re-exam is CoeReexamFlowTest's job),
 * whose candidates are the first two OTs.
 */
class CoeReexamSeatingFlowTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private int $venueId;

    private int $building;

    private int $floor;

    private ExaminationDrive $main;

    private ExaminationDrive $reexam;

    private int $mainMapId;

    private int $reexamMapId;

    /** @var list<int> */
    private array $cohort = [];

    /** @var list<int> the re-exam's candidates */
    private array $candidates = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('coe_reexams')) {
            $this->markTestSkipped('Run the migrations first (coe_reexams).');
        }
        $admin = User::role('Super Admin')->first();
        $building = DB::table('building_master')->where('building_type', BuildingMaster::TYPE_CLASSROOM)
            ->where('active_inactive', 1)->value('pk')
            ?? DB::table('building_master')->insertGetId([
                'building_name' => 'PHPUnit Exam Block', 'building_type' => BuildingMaster::TYPE_CLASSROOM, 'active_inactive' => 1,
            ], 'pk');
        $floor = DB::table('floor_master')->where('active_inactive', 1)->value('pk');
        $cohort = DB::table('student_master as sm')
            ->leftJoin('coe_roll_number_allocations as rna', fn ($j) => $j
                ->on('rna.course_master_pk', '=', 'sm.course_master_pk')->on('rna.batch', '=', 'sm.batch'))
            ->whereNull('rna.pk')
            ->whereNotNull('sm.course_master_pk')
            ->where('sm.batch', '>', 0)
            ->whereNotIn('sm.course_master_pk', DB::table('coe_roll_number_allocations')->select('course_master_pk'))
            ->groupBy('sm.course_master_pk', 'sm.batch')
            ->havingRaw('count(*) between 4 and 60')
            ->first(['sm.course_master_pk', 'sm.batch']);
        $subject = DB::table('subject_master')->value('pk');
        $component = DB::table('component_master')->value('pk');
        $term = DB::table('term_master')->value('pk');
        $type = DB::table('examination_type_master')->value('pk');
        if (! $admin || ! $floor || ! $cohort || ! $subject || ! $component || ! $term || ! $type) {
            $this->markTestSkipped('Needs a Super Admin, a floor, an unnumbered batch of 4–60 OTs, a subject, a component and a term.');
        }
        $this->admin = $admin;
        $this->building = (int) $building;
        $this->floor = (int) $floor;
        $course = (int) $cohort->course_master_pk;
        $batch = (int) $cohort->batch;

        // Roll numbers are generated only for a running course.
        DB::table('course_master')->where('pk', $course)
            ->update(['active_inactive' => 1, 'end_date' => now()->addYear()->toDateString()]);
        $this->actingAs($this->admin)->postJson(route('admin.coe.roll-number.generate'), [
            'course' => $course, 'batch' => $batch, 'prefix' => 'RX', 'start_number' => '001',
            'strategy' => RollNumberAllocation::STRATEGY_SEQUENTIAL_BY_NAME,
        ])->assertOk();
        $this->cohort = DB::table('coe_roll_numbers as r')
            ->join('coe_roll_number_allocations as a', 'a.pk', '=', 'r.roll_number_allocation_pk')
            ->where('a.course_master_pk', $course)->where('a.batch', $batch)
            ->orderBy('r.serial_number')->pluck('r.student_master_pk')->map(fn ($pk) => (int) $pk)->all();
        if (count($this->cohort) < 4) {
            $this->markTestSkipped('The batch got fewer than 4 roll numbers.');
        }
        $this->candidates = array_slice($this->cohort, 0, 2);

        $drive = fn (string $name, string $day) => ExaminationDrive::create([
            'drive_name' => $name, 'examination_type_master_pk' => $type, 'term_master_pk' => $term, 'course_master_pk' => $course,
            'phase' => (string) $batch, 'academic_session' => $batch,
            'start_date' => $day, 'end_date' => $day,
            'status' => ExaminationDrive::STATUS_ACTIVE, 'cc_status' => ExaminationDrive::CC_APPROVED,
        ]);
        $map = fn (ExaminationDrive $d, string $day) => DB::table('examination_drive_component_maps')->insertGetId([
            'examination_drive_id' => $d->id, 'subject_master_pk' => $subject, 'component_master_pk' => $component,
            'max_marks' => 100, 'passing_marks' => 50, 'source' => 'Faculty', 'weightage' => 100,
            'exam_date' => $day, 'exam_end_date' => $day,
        ]);
        $mainDay = now()->addDays(300)->toDateString();
        $reexamDay = now()->addDays(320)->toDateString();
        $this->main = $drive('ZZ Seating Main', $mainDay);
        $this->mainMapId = $map($this->main, $mainDay);
        $this->reexam = $drive('ZZ Seating Main — Re-exam 1', $reexamDay);
        $this->reexamMapId = $map($this->reexam, $reexamDay);

        $link = Reexam::create(['main_drive_id' => $this->main->id, 'reexam_drive_id' => $this->reexam->id, 'reexam_no' => 1, 'created_at' => now()]);
        foreach ($this->candidates as $pk) {
            ReexamCandidate::create(['reexam_id' => $link->id, 'subject_master_pk' => $subject, 'student_master_pk' => $pk,
                'reason' => ReexamCandidate::REASON_FAILED, 'score_percent' => 20, 'created_at' => now()]);
        }

        $this->venueId = $this->addRoom('PHPUNITRX', count($this->cohort) + 5);
    }

    /** A throwaway examination room: a venue and its Room Master row, joined by the short name. */
    private function addRoom(string $code, int $capacity): int
    {
        $venueId = (int) DB::table('venue_master')->insertGetId([
            'venue_name' => 'PHPUnit Exam Hall '.$code, 'venue_short_name' => $code, 'room_number' => $code,
            'capacity' => $capacity, 'laptop_capacity' => 0, 'seating_capacity' => $capacity,
            'active_inactive' => 1, 'created_date' => now()->toDateString(),
        ], 'venue_id');
        DB::table('building_floor_room_mapping')->insert([
            'building_master_pk' => $this->building, 'floor_master_pk' => $this->floor, 'room_name' => $code,
            'room_type' => array_key_first(BuildingFloorRoomMapping::$roomTypes), 'capacity' => $capacity,
            'active_inactive' => 1, 'created_date' => now(), 'updated_date' => now(),
        ]);

        return $venueId;
    }

    private function driveData(ExaminationDrive $drive): array
    {
        return $this->actingAs($this->admin)->getJson(route('admin.coe.venue-allocation.drive', $drive->id))->assertOk()->json();
    }

    private function mapDrive(ExaminationDrive $drive, int $mapId, array $ots)
    {
        return $this->actingAs($this->admin)->postJson(route('admin.coe.venue-allocation.store-drive'), [
            'drive_id' => $drive->id,
            'rows' => [['component_map_id' => $mapId, 'venue_id' => $this->venueId, 'ots' => $ots]],
        ]);
    }

    public function test_a_reexam_drive_is_not_offered_for_seating(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.coe.venue-allocation.index'))->assertOk();
        $drives = collect($response->viewData('drives'))->pluck('id')->all();
        $this->assertContains((int) $this->main->id, $drives);
        $this->assertNotContains((int) $this->reexam->id, $drives);
        $response->assertDontSee('(Re-open)', false);

        // Nor by hand: the drive's data and Map Seating Plan are refused.
        $this->actingAs($this->admin)->getJson(route('admin.coe.venue-allocation.drive', $this->reexam->id))->assertStatus(422);
        $this->mapDrive($this->reexam, $this->reexamMapId, $this->candidates)->assertStatus(422);
        $this->assertFalse(SeatPlan::where('examination_drive_component_map_id', $this->reexamMapId)->exists());
    }

    public function test_the_main_drive_still_seats_the_whole_cohort(): void
    {
        $data = $this->driveData($this->main);
        $this->assertSame(count($this->cohort), $data['ot_count']);
        $this->assertArrayNotHasKey('only', $data['subjects'][0]['components'][0]);

        $this->mapDrive($this->main, $this->mainMapId, $this->cohort)->assertOk();
        $plan = SeatPlan::where('examination_drive_component_map_id', $this->mainMapId)->firstOrFail();
        $this->assertSame(count($this->cohort), SeatAllocation::where('seat_plan_pk', $plan->pk)->count());
    }

    public function test_a_plan_made_earlier_for_a_reexam_is_not_listed(): void
    {
        $this->mapDrive($this->main, $this->mainMapId, $this->cohort)->assertOk();
        $plan = SeatPlan::where('examination_drive_component_map_id', $this->mainMapId)->firstOrFail();
        $listed = fn () => $this->actingAs($this->admin)->get(route('admin.coe.venue-allocation.index'))
            ->assertOk()->viewData('rows')->pluck('drive')->all();
        $this->assertContains('ZZ Seating Main', $listed());

        // The same plan, as if it had been made on the re-exam's paper before 2026-12-07.
        DB::table('coe_seat_plans')->where('pk', $plan->pk)->update(['examination_drive_component_map_id' => $this->reexamMapId]);
        // A raw edit (no modified_date, no screen) bypasses the list cache's invalidation: bump it as a save would.
        \App\Http\Controllers\Admin\COE\VenueAllocationController::bumpIndexCache('venue_allocation');
        $this->assertNotContains('ZZ Seating Main', $listed());
        $this->assertNotContains('ZZ Seating Main — Re-exam 1', $listed());
    }
}
