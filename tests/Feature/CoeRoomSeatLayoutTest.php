<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\COE\VenueAllocationController;
use App\Models\BuildingFloorRoomMapping;
use App\Models\BuildingMaster;
use App\Models\COE\VenueSeatLayout;
use App\Models\FloorMaster;
use App\Models\User;
use App\Services\COE\SeatLayout;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * COE → Room Master: a room's own seating layout (Excel only), uploaded with
 * Add / Edit Room, and the seat map / labels that follow it (SeatLayout).
 */
class CoeRoomSeatLayoutTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private array $room;

    private int $venueId;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::role('Super Admin')->first();
        // An active venue no Room Master room uses yet (compared in PHP: the collations differ).
        $venue = DB::table('venue_master')->where('active_inactive', 1)->get(['venue_id', 'venue_short_name'])
            ->map(fn ($v) => [(int) $v->venue_id, trim((string) $v->venue_short_name)])
            ->filter(fn ($v) => $v[1] !== '')
            ->reject(fn ($v) => BuildingFloorRoomMapping::pluck('room_name')->map(fn ($s) => trim((string) $s))->contains($v[1]))
            ->first();
        if ($admin === null || $venue === null || ! FloorMaster::exists()) {
            $this->markTestSkipped('Needs a Super Admin, a floor and an unmapped active venue.');
        }
        // The venue's short name must lead back to it (an older venue with the same name would win).
        if ((int) DB::table('venue_master')->whereRaw('TRIM(venue_short_name) = ?', [$venue[1]])
            ->orderByRaw('active_inactive = 1 DESC')->orderBy('venue_id')->value('venue_id') !== $venue[0]) {
            $this->markTestSkipped('The free venue shares its short name with another.');
        }

        Storage::fake('local');
        $this->admin = $admin;
        [$this->venueId, $name] = $venue;
        $building = BuildingMaster::create(['building_name' => 'ZZ Hall ' . uniqid(), 'building_type' => 'Classroom', 'active_inactive' => 1]);
        $this->room = ['room_name' => $name, 'building_master_pk' => $building->pk, 'floor_master_pk' => FloorMaster::value('pk'),
            'room_type' => 'Classroom', 'capacity' => 10, 'laptop_count' => 2, 'scriber_count' => 1, 'active_inactive' => '1'];
        SeatLayout::forget();
    }

    /** An .xlsx drawn line by line: one char per cell, "." / " " = empty. */
    private function excel(array $lines, string $name = 'layout.xlsx'): UploadedFile
    {
        return $this->cells(array_map(fn ($line) => array_map(fn ($ch) => $ch === '.' || $ch === ' ' ? null : $ch, str_split($line)), $lines), $name);
    }

    /** An .xlsx from rows of cell values (null = empty cell). */
    private function cells(array $rows, string $name = 'layout.xlsx'): UploadedFile
    {
        $book = new Spreadsheet();
        foreach ($rows as $r => $row) {
            foreach ($row as $c => $value) {
                if ($value !== null) {
                    $book->getActiveSheet()->setCellValueByColumnAndRow($c + 1, $r + 1, $value);
                }
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'coe-layout') . '.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function save(array $data)
    {
        return $this->actingAs($this->admin)->post(route('admin.coe.room.store'), $data + $this->room, ['Accept' => 'application/json']);
    }

    private function layout(): ?VenueSeatLayout
    {
        return VenueSeatLayout::where('venue_id', $this->venueId)->first();
    }

    public function test_the_template_downloads_and_reads_back_as_a_layout(): void
    {
        // Add / Edit Room carry one Excel upload (no image), the template link and the grid's Seating Layout column.
        $this->actingAs($this->admin)->get(route('admin.coe.room.index'))->assertOk()
            ->assertSee('Download Excel template')->assertSee('Seating Layout (Excel)')
            ->assertSee('name="layout_file"', false)->assertSee('accept=".xlsx,.xls"', false)->assertDontSee('Image)')
            ->assertSee('Seating Layout</th>', false);

        $response = $this->actingAs($this->admin)->get(route('admin.coe.room.layout-template'))->assertOk();
        $this->assertStringContainsString('Room_Seating_Layout_Template.xlsx', $response->headers->get('content-disposition'));

        $path = tempnam(sys_get_temp_dir(), 'coe-tpl') . '.xlsx';
        (new Xlsx(SeatLayout::template()))->save($path);
        $read = SeatLayout::readExcel($path);
        // Vivekanand Hall as its plan: 188 desks, rows A (front, 15) … H, three blocks, labels as in the hall.
        $this->assertSame(188, SeatLayout::deskCount($read['grid']));
        $this->assertSame([[], []], [$read['laptop'], $read['scriber']]);
        $hall = SeatLayout::build(188, $read['grid']);
        $this->assertSame(['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'], $hall['rows']);
        $this->assertSame(['LEFT', 'CENTRE', 'RIGHT'], array_column($hall['blocks'], 'label'));
        $labels = SeatLayout::labels($hall);
        $this->assertSame(['A01', 'A15', 'B01', 'F29', 'H23'], [$labels[1], $labels[15], $labels[16], $labels[140], $labels[188]]);
        $this->assertSame(['label' => 'A01', 'desk' => 'A01', 'block' => 'Right'], SeatLayout::describe(1, $read['grid']));
        $this->assertSame('Left', SeatLayout::describe(15, $read['grid'])['block']);
        // A label with L / S marks the desk; notes are skipped; a stray value is refused.
        $marked = $this->cells([['ENTRANCE'], [], ['B03', null, 'B02 L', null, 'B01'], [], ['A03 S', null, 'A02', null, 'A01'], [null, null, 'SPEAKER']]);
        $read = SeatLayout::readExcel($marked->getRealPath());
        $this->assertSame([['D.D.D', 'D.D.D'], [5], [3]], [$read['grid'], $read['laptop'], $read['scriber']]);
    }

    public function test_a_room_takes_its_own_layout_and_the_seat_labels_follow_it(): void
    {
        // Back row on top: 2 blocks split by an aisle; front row = the bottom line.
        $lines = ['DDD.DD', 'LLD.DS'];

        // Desks must number the capacity.
        $this->save(['capacity' => 12, 'layout_file' => $this->excel($lines)])
            ->assertStatus(422)->assertJsonValidationErrors('layout_file');
        // L desks at most the laptop count; anything but D / L / S is refused with its cell.
        $this->save(['laptop_count' => 1, 'layout_file' => $this->excel($lines)])
            ->assertStatus(422)->assertJsonValidationErrors('layout_file');
        $this->save(['layout_file' => $this->excel(['DDD.DD', 'LLX.DS'])])
            ->assertStatus(422)->assertJsonFragment(['layout_file' => ['A cell must be a desk (D or its label like A01), L (laptop desk), S (scriber desk) or left empty; found something else in C2.']]);
        // Excel only: an image is refused.
        $this->save(['layout_file' => UploadedFile::fake()->image('hall.jpg')])
            ->assertStatus(422)->assertJsonValidationErrors('layout_file');

        $this->save(['layout_file' => $this->excel($lines)])->assertOk();
        $layout = $this->layout();
        $this->assertSame(['DDD.DD', 'DDD.DD'], SeatLayout::decode($layout->layout_grid));
        // Front row, numbered from the right: S D | D L L → scriber desk 1, laptop desks 4, 5.
        $this->assertSame([4, 5], $layout->laptopSeatNumbers());
        $this->assertSame([1], $layout->scriberSeatNumbers());
        Storage::disk('local')->assertExists($layout->layout_file);
        $this->assertSame(2, (int) DB::table('venue_master')->where('venue_id', $this->venueId)->value('laptop_capacity'));

        // Labels: row + number across the row from the right.
        SeatLayout::forget();
        $this->assertSame('A01', VenueAllocationController::seatLabel(1, $this->venueId));
        $this->assertSame('A05', VenueAllocationController::seatLabel(5, $this->venueId));
        $this->assertSame('B01', VenueAllocationController::seatLabel(6, $this->venueId));
        $this->assertSame('B05', VenueAllocationController::seatLabel(10, $this->venueId));
        $built = SeatLayout::build(10, SeatLayout::gridOf($this->venueId));
        $this->assertSame(['LEFT', 'RIGHT'], array_column($built['blocks'], 'label'));
        // Without a layout the fixed hall's labels stay as they were.
        $this->assertSame('B-A01', VenueAllocationController::seatLabel(5));

        // Room Master row: the Excel link, and it downloads.
        $room = BuildingFloorRoomMapping::where('room_name', $this->room['room_name'])->firstOrFail();
        $row = collect($this->actingAs($this->admin)->getJson(route('admin.coe.room.index', [
            'draw' => 1, 'start' => 0, 'length' => 500, 'search' => ['value' => $this->room['room_name']],
        ]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data'))
            ->first(fn ($r) => $r['DT_RowAttr']['data-coe-val-name'] === $this->room['room_name']);
        $this->assertStringContainsString('Excel', $row['seating_layout']);
        $this->assertNotSame('', $row['DT_RowAttr']['data-coe-file-layout_file']);
        $this->actingAs($this->admin)->get(route('admin.coe.room.layout-file', ['id' => encrypt($room->pk)]))->assertOk();

        // Edit: the capacity must keep matching the saved layout.
        $this->save(['pk' => encrypt($room->pk), 'capacity' => 11])->assertStatus(422)->assertJsonValidationErrors('capacity');
        // A sheet with no L / S keeps the marked desks.
        $old = $layout->layout_file;
        $this->save(['pk' => encrypt($room->pk), 'layout_file' => $this->excel(['DDDDD', 'DDDDD'])])->assertOk();
        $layout = $this->layout();
        $this->assertSame(['DDDDD', 'DDDDD'], SeatLayout::decode($layout->layout_grid));
        $this->assertSame([4, 5], $layout->laptopSeatNumbers());
        Storage::disk('local')->assertMissing($old);

        // Remove: back to the standard hall; the file goes.
        $files = [$layout->layout_file];
        $this->save(['pk' => encrypt($room->pk), 'remove_layout' => '1'])->assertOk();
        $this->assertNull($this->layout()->layout_grid);
        Storage::disk('local')->assertMissing($files);
        SeatLayout::forget();
        $this->assertSame('B-A01', VenueAllocationController::seatLabel(5, $this->venueId));
    }

    public function test_the_entrance_and_podium_are_drawn_where_the_excel_puts_them(): void
    {
        $desks = [['D', 'D', 'D', 'D', 'D'], [], ['D', 'D', 'D', 'D', 'D']];
        // Speaker above the desks (Ambedkar Hall); a title naming neither end; entrance below.
        $top = array_merge([['Hall - SEATING PLAN (SPEAKER ON TOP)'], [null, null, 'SPEAKER'], []], $desks, [[], ['ENTRANCE']]);
        $this->save(['layout_file' => $this->cells($top)])->assertOk();
        SeatLayout::forget();
        $this->assertSame(['entrance' => 'bottom', 'podium' => 'top'], SeatLayout::marksOf($this->venueId));

        // An upload from before the ends were stored gets them from its saved Excel.
        $layout = $this->layout();
        $layout->forceFill(['layout_grid' => json_encode(['at' => now()->subHour()->format('Y-m-d H:i:s'), 'rows' => ['DDDDD', 'DDDDD']])])->save();
        SeatLayout::forget();
        $this->assertSame(['entrance' => 'bottom', 'podium' => 'top'], SeatLayout::marksOf($this->venueId));

        // View, Edit and Print draw them at those ends.
        $student = DB::table('student_master')->value('pk');
        $course = DB::table('course_master')->value('pk');
        if ($student === null || $course === null) {
            $this->markTestSkipped('Needs a student and a course.');
        }
        $plan = DB::table('coe_seat_plans')->insertGetId(['course_master_pk' => $course, 'batch' => 2026,
            'plan_name' => 'ZZ podium test ' . uniqid(), 'exam_date' => now()->addDays(3)->toDateString()]);
        $room = DB::table('coe_seat_plan_venues')->insertGetId(['seat_plan_pk' => $plan, 'venue_id' => $this->venueId,
            'seating_mode' => 1, 'display_order' => 1, 'created_date' => now()->addMinute()]);
        DB::table('coe_seat_allocations')->insert(['seat_plan_pk' => $plan, 'student_master_pk' => $student,
            'venue_id' => $this->venueId, 'seat_number' => 3]);
        foreach (['show' => 'id="vspSeatMap"', 'edit' => 'id="espSeatMap"', 'print' => 'class="sp-blocks"'] as $page => $map) {
            $this->actingAs($this->admin)->get(route('admin.coe.venue-allocation.' . $page, ['id' => $room]))->assertOk()
                ->assertSeeInOrder(['SPEAKER / PODIUM', $map, 'ENTRANCE'], false);
        }

        // A sheet that names neither, and the fixed hall: entrance on top, podium at the bottom.
        $pk = encrypt(BuildingFloorRoomMapping::where('room_name', $this->room['room_name'])->value('pk'));
        $this->save(['pk' => $pk, 'layout_file' => $this->cells($desks)])->assertOk();
        SeatLayout::forget();
        $this->assertSame(['entrance' => 'top', 'podium' => 'bottom'], SeatLayout::marksOf($this->venueId));
        $this->assertSame(['top', 'bottom'], [SeatLayout::build(10)['entrance'], SeatLayout::build(10)['podium']]);
    }

    public function test_plans_made_before_the_upload_keep_their_hall_and_new_plans_follow_the_layout(): void
    {
        $student = DB::table('student_master')->value('pk');
        $course = DB::table('course_master')->value('pk');
        if ($student === null || $course === null) {
            $this->markTestSkipped('Needs a student and a course.');
        }
        $this->save([])->assertOk();
        $room = BuildingFloorRoomMapping::where('room_name', $this->room['room_name'])->firstOrFail();

        // A plan the room joined before any layout: an OT on seat 3 of an exam to come.
        $seat = function (string $joined) use ($course, $student) {
            $plan = DB::table('coe_seat_plans')->insertGetId(['course_master_pk' => $course, 'batch' => 2026, 'plan_name' => 'ZZ layout test ' . uniqid(),
                'exam_date' => now()->addDays(3)->toDateString()]);
            DB::table('coe_seat_plan_venues')->insert(['seat_plan_pk' => $plan, 'venue_id' => $this->venueId, 'seating_mode' => 1,
                'display_order' => 1, 'created_date' => $joined]);
            DB::table('coe_seat_allocations')->insert(['seat_plan_pk' => $plan, 'student_master_pk' => $student,
                'venue_id' => $this->venueId, 'seat_number' => 3]);

            return $plan;
        };
        $old = $seat(now()->subHour()->format('Y-m-d H:i:s'));

        // Seated OTs do not stop the upload.
        $this->save(['pk' => encrypt($room->pk), 'layout_file' => $this->excel(['DDDDD', 'LLDDS'])])->assertOk();
        SeatLayout::forget();

        // The old plan stays on the fixed hall; a plan the room joins now follows the layout.
        $this->assertNull(SeatLayout::forPlan($old, $this->venueId));
        $this->assertSame('A-A03', VenueAllocationController::seatLabel(3, $this->venueId, $old));
        $new = $seat(now()->addMinute()->format('Y-m-d H:i:s'));
        $this->assertSame(['DDDDD', 'DDDDD'], SeatLayout::forPlan($new, $this->venueId));
        $this->assertSame('A03', VenueAllocationController::seatLabel(3, $this->venueId, $new));

        // View Seating Plan draws each with its own hall.
        $view = fn (int $plan) => $this->actingAs($this->admin)->get(route('admin.coe.venue-allocation.show', [
            'id' => DB::table('coe_seat_plan_venues')->where('seat_plan_pk', $plan)->value('pk')]))->assertOk()->viewData('allocation');
        $this->assertFalse($view($old)['layout']['custom']);
        $this->assertTrue($view($new)['layout']['custom']);
        $this->assertSame('A03', collect($view($new)['seats'])->first()['label']);

        // Remove works with seated OTs too.
        $this->save(['pk' => encrypt($room->pk), 'remove_layout' => '1'])->assertOk();
    }
}
