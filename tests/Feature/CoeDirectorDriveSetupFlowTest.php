<?php

namespace Tests\Feature;

use App\Models\ExaminationDrive;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * COE → Examination Drive of a Director Assessment type: no Subject / Faculty mapping;
 * the Training Section (coe_evaluation_marks) is told to set it up, picks the subject,
 * adds several components each with its faculty and OTs, and the save sends it to the
 * Course Coordinator. Development database, in a transaction.
 */
class CoeDirectorDriveSetupFlowTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $ti;

    private User $faculty;

    private string $course;

    private int $coursePk;

    private int $batch;

    private int $subject;

    private string $type;

    private string $term;

    /** @var list<string> two internal faculty names */
    private array $names = [];

    /** @var list<string> two component names */
    private array $components = [];

    /** @var list<string> the course's Unique Participant Codes */
    private array $codes = [];

    protected function setUp(): void
    {
        parent::setUp();

        $cohort = DB::table('coe_participant_codes')->whereNotNull('subject_master_pk')
            ->groupBy('course_master_pk', 'batch')->havingRaw('count(*) >= 2')->first(['course_master_pk', 'batch']);
        $admin = User::role('Super Admin')->first();
        $faculty = DB::table('faculty_master as f')->join('user_credentials as u', 'u.user_id', '=', 'f.employee_master_pk')
            ->where('f.faculty_type', 1)->first(['f.pk', 'u.pk as user_pk']);
        $internal = DB::table('faculty_master')->where('faculty_type', 1)->where('active_inactive', 1)
            ->whereRaw("TRIM(full_name) <> ''")->orderBy('pk')->limit(2)->pluck('full_name')->map(fn ($n) => trim($n))->all();
        $ti = User::whereNotIn('user_id', DB::table('faculty_master')->whereNotNull('employee_master_pk')->select('employee_master_pk'))
            ->when($admin, fn ($q) => $q->where('pk', '<>', $admin->pk))->where('user_category', '<>', 'S')->first();
        $term = DB::table('term_master')->where('active_inactive', 1)->value('term_name');
        $subject = DB::table('subject_master')->where('active_inactive', 1)->value('pk');
        if (! $cohort || ! $admin || ! $faculty || count($internal) < 2 || ! $ti || ! $term || ! $subject) {
            $this->markTestSkipped('Needs participant codes, a Super Admin, two internal faculty (one with a login), another staff login, a term and a subject.');
        }

        $this->admin = $admin;
        $this->coursePk = (int) $cohort->course_master_pk;
        $this->batch = (int) $cohort->batch;
        $this->course = (string) DB::table('course_master')->where('pk', $this->coursePk)->value('course_name');
        $this->subject = (int) $subject;
        $this->term = (string) $term;
        $this->names = $internal;
        $this->codes = DB::table('coe_participant_codes')->where('course_master_pk', $this->coursePk)->where('batch', $this->batch)
            ->orderBy('pk')->limit(2)->pluck('unique_code')->map(fn ($c) => trim($c))->all();

        // The drive must sit inside the course dates; components inside the drive's.
        DB::table('course_master')->where('pk', $this->coursePk)->update([
            'active_inactive' => 1, 'start_year' => now()->subYear()->toDateString(), 'end_date' => now()->addYears(3)->toDateString(),
        ]);
        // A course has one Director drive only: the course's own step aside (rolled back).
        DB::table('examination_drives')->where('course_master_pk', $this->coursePk)
            ->whereIn('examination_type_master_pk', DB::table('examination_type_master')->where('exam_type_name', 'like', '%director%')->pluck('pk'))
            ->update(['examination_type_master_pk' => null]);
        DB::table('subject_max_marks_master')->where('subject_master_pk', $this->subject)->update(['active_inactive' => 0]);
        DB::table('subject_max_marks_master')->insert(['subject_master_pk' => $this->subject, 'max_marks' => 100, 'active_inactive' => 1]);

        $this->type = 'ZZ Director Assessment '.uniqid();
        DB::table('examination_type_master')->insert(['exam_type_name' => $this->type, 'active_inactive' => 1]);
        foreach (['ZZ DA Discipline', 'ZZ DA Journaling'] as $c) {
            $this->components[] = $name = $c.' '.uniqid();
            DB::table('component_master')->insert(['component_name' => $name, 'active_inactive' => 1]);
        }

        $role = fn (string $permission) => Role::create(['name' => 'ZZ DD Test '.uniqid(), 'guard_name' => 'web'])
            ->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        $this->ti = $ti->assignRole($role('coe_evaluation_marks'));
        $this->faculty = User::findOrFail($faculty->user_pk);
        if (! $this->faculty->hasRole('Faculty')) {
            $this->faculty->assignRole(Role::firstOrCreate(['name' => 'Faculty', 'guard_name' => 'web']));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function create(array $overrides = [])
    {
        return $this->actingAs($this->admin)->postJson(route('admin.coe.examination-drive.store'), $overrides + [
            'drive_name' => 'ZZ Director Drive', 'course' => $this->course, 'exam_type' => $this->type, 'term' => $this->term,
            'academic_session' => (string) $this->batch, 'status' => 'Active',
            'start_date' => now()->addDays(400)->toDateString(), 'end_date' => now()->addDays(420)->toDateString(),
        ]);
    }

    private function edit(int $driveId, array $overrides = [])
    {
        return $this->actingAs($this->admin)->putJson(route('admin.coe.examination-drive.update', $driveId), $overrides + [
            'drive_name' => 'ZZ Director Drive', 'course' => $this->course, 'exam_type' => $this->type, 'term' => $this->term,
            'academic_session' => (string) $this->batch, 'status' => 'Active',
            'start_date' => now()->addDays(400)->toDateString(), 'end_date' => now()->addDays(420)->toDateString(),
        ]);
    }

    private function bells(int $driveId, string $title)
    {
        return DB::table('notifications')->where('type', 'exam_drive')->where('reference_pk', $driveId)
            ->where('receiver_user_id', $this->ti->user_id)->where('title', $title);
    }

    /** The Training Section's save: two components, each with its own faculty and OTs. */
    private function setUpAs(User $user, int $driveId)
    {
        $day = fn (int $d) => now()->addDays($d)->toDateString();
        $row = fn (int $i) => [
            'component' => $this->components[$i], 'max_marks' => 40, 'source' => 'Faculty', 'faculty' => $this->names[$i],
            'weightage' => 40, 'exam_date' => $day(401 + $i), 'exam_end_date' => $day(401 + $i),
            'sub_faculty' => '[]', 'codes' => '{}',
            'unique_codes' => json_encode([$this->names[$i] => [$this->codes[$i]]]),
        ];

        return $this->actingAs($user)->putJson(route('admin.coe.examination-drive.components.save', $driveId), [
            'subject_master_pk' => $this->subject, 'rows' => [$row(0), $row(1)],
        ]);
    }

    public function test_academic_session_must_be_a_year_and_never_reaches_the_database_as_text(): void
    {
        foreach (['ewdsad', '20a6', '202', '99999'] as $bad) {
            $response = $this->create(['academic_session' => $bad])->assertStatus(422)->assertJsonValidationErrors('academic_session');
            $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
        }
        $this->create(['academic_session' => 'ewdsad'])
            ->assertJsonFragment(['academic_session' => ['Academic Session must be a year of 4 digits, e.g. 2026.']]);
        $this->assertFalse(DB::table('examination_drives')->where('drive_name', 'ZZ Director Drive')->exists());
    }

    public function test_examination_type_and_term_are_optional(): void
    {
        $subject = DB::table('subject_master')->where('pk', $this->subject)->value('subject_name');
        $id = $this->create([
            'drive_name' => 'ZZ No Type Drive', 'exam_type' => '', 'term' => '', 'status' => 'Draft',
            'mappings' => [['subject' => $subject, 'faculty' => $this->names[0]]],
        ])->assertOk()->json('id');

        $drive = DB::table('examination_drives')->where('id', $id)->first();
        $this->assertNull($drive->examination_type_master_pk);
        $this->assertNull($drive->term_master_pk);
    }

    public function test_a_director_drive_needs_no_mapping_and_tells_the_training_section(): void
    {
        $id = $this->create()->assertOk()->assertJsonPath('message', fn ($m) => str_contains($m, 'Training Section'))->json('id');

        $this->assertSame(0, DB::table('examination_drive_faculty_maps')->where('examination_drive_id', $id)->count());
        $bell = $this->bells($id, 'Director Assessment Drive to Set Up')->first();
        $this->assertNotNull($bell);
        $this->assertStringContainsString('ready for set up', $bell->message);

        // Any other drive still needs its Subject and Faculty Mapping.
        $this->create(['exam_type' => '', 'drive_name' => 'ZZ Plain Drive'])->assertStatus(422);

        // Mappings sent anyway are dropped.
        $this->deleteJson(route('admin.coe.examination-drive.destroy', $id))->assertOk();
        $id2 = $this->create(['drive_name' => 'ZZ Director Drive 2', 'mappings' => [['subject' => 'X', 'faculty' => $this->names[0]]]])->assertOk()->json('id');
        $this->assertSame(0, DB::table('examination_drive_faculty_maps')->where('examination_drive_id', $id2)->count());
    }

    /** 2026-12-28: a free-text Topic per component, optional, shown wherever the setup is. */
    public function test_a_component_takes_a_topic_and_every_setup_view_shows_it(): void
    {
        $id = $this->create()->assertOk()->json('id');
        $save = fn (array $extra) => $this->actingAs($this->admin)->putJson(route('admin.coe.examination-drive.components.save', $id), [
            'subject_master_pk' => $this->subject,
            'rows' => [$extra + ['component' => $this->components[0], 'max_marks' => 40, 'source' => 'Faculty', 'faculty' => $this->names[0],
                'exam_date' => now()->addDays(401)->toDateString(), 'exam_mode' => 'Online']],
        ]);
        $topic = fn () => DB::table('examination_drive_component_maps')->where('examination_drive_id', $id)->value('topic');

        $save(['topic' => '  ZZ Land & Reforms '])->assertOk();
        $this->assertSame('ZZ Land & Reforms', $topic());

        foreach (['admin.coe.faculty-examination-drive.setup', 'admin.coe.examination-drive.show'] as $page) {
            $this->get(route($page, ['id' => $id, 'subject' => $this->subject]))->assertOk()
                ->assertSee('Topic</th>', false)->assertSee('value="ZZ Land &amp; Reforms"', false);
        }
        $this->get(route('admin.coe.examination-drive.coordinates', $id))->assertOk()->assertSee('<td>ZZ Land &amp; Reforms</td>', false);
        $this->getJson(route('admin.coe.cc-examination-drive.details', $id))->assertOk()->assertJsonPath('components.0.topic', 'ZZ Land & Reforms');
        foreach (['admin.coe.faculty-examination-drive.setup.export', 'admin.coe.examination-drive.coordinates.export'] as $export) {
            $this->get(route($export, ['id' => $id, 'format' => 'print', 'subject' => $this->subject]))->assertOk()
                ->assertSee('Topic')->assertSee('ZZ Land &amp; Reforms', false);
        }

        // Not sent: kept. Too long: refused. Blank: cleared (it is optional).
        $save([])->assertOk();
        $this->assertSame('ZZ Land & Reforms', $topic());
        $save(['topic' => str_repeat('x', 256)])->assertStatus(422);
        $save(['topic' => ''])->assertOk();
        $this->assertNull($topic());
    }

    public function test_a_draft_tells_the_training_section_when_released(): void
    {
        $id = $this->create(['status' => 'Draft'])->assertOk()->json('id');
        $this->assertSame(0, $this->bells($id, 'Director Assessment Drive to Set Up')->count());

        $this->edit($id)->assertOk();
        $this->assertSame(1, $this->bells($id, 'Director Assessment Drive to Set Up')->count());
    }

    /** 2027-01-01: a course gets one Director Assessment drive, on create and on edit. */
    public function test_a_course_gets_only_one_director_drive(): void
    {
        $refused = fn ($response, string $state) => $response->assertStatus(422)->assertJsonPath('message',
            "This course already has a Director Assessment drive: “ZZ Director Drive” ({$state}). A course can have only one.");
        $drive = fn (int $id) => DB::table('examination_drives')->where('id', $id);
        $second = ['drive_name' => 'ZZ Second Director'];

        // Whatever the first one's status, from Draft on.
        $id = $this->create(['status' => 'Draft'])->assertOk()->json('id');
        $refused($this->create($second), 'Draft');
        $drive($id)->update(['status' => ExaminationDrive::STATUS_ACTIVE, 'cc_status' => ExaminationDrive::CC_APPROVED]);
        $refused($this->create($second), 'Approved by CC');
        // A re-exam of it, made before, is not "the other one".
        $copy = (array) $drive($id)->first();
        unset($copy['id']);
        DB::table('coe_reexams')->insert(['main_drive_id' => $id, 'reexam_no' => 1, 'created_at' => now(),
            'reexam_drive_id' => DB::table('examination_drives')->insertGetId(['drive_name' => 'ZZ Director Drive — Re-exam 1'] + $copy)]);
        $refused($this->create($second), 'Approved by CC');
        $drive($id)->update(['status' => ExaminationDrive::STATUS_CLOSED]);
        $refused($this->create($second), 'Closed');
        $this->assertFalse(DB::table('examination_drives')->where('drive_name', 'ZZ Second Director')->exists());

        // The course's other drives are free, but none can be turned into a second one.
        $plain = ['drive_name' => 'ZZ Written', 'exam_type' => '', 'status' => 'Draft', 'mappings' => [[
            'subject' => DB::table('subject_master')->where('pk', $this->subject)->value('subject_name'), 'faculty' => $this->names[0]]]];
        $written = $this->create($plain)->assertOk()->json('id');
        $refused($this->edit($written, ['exam_type' => $this->type]), 'Closed');
        $this->assertNull($drive($written)->value('examination_type_master_pk'));
        $this->assertSame(1, DB::table('examination_drive_faculty_maps')->where('examination_drive_id', $written)->count());

        // Another course has its own; it cannot be moved here.
        $course = (array) DB::table('course_master')->where('pk', $this->coursePk)->first();
        unset($course['pk']);
        $course['course_name'] = 'ZZ Other Course '.uniqid();
        DB::table('course_master')->insert($course);
        $other = $this->create($second + ['course' => $course['course_name']])->assertOk()->json('id');
        $refused($this->edit($other, $second), 'Closed');

        // A course that had several before keeps them, and each can still be edited.
        $drive($other)->update(['course_master_pk' => $this->coursePk]);
        $this->edit($other, ['drive_name' => 'ZZ Renamed'])->assertOk();
        $this->assertSame('ZZ Renamed', $drive($other)->value('drive_name'));
    }

    public function test_a_deleted_director_drive_makes_room_for_a_new_one(): void
    {
        $id = $this->create()->assertOk()->json('id');
        $this->create()->assertStatus(422);
        $this->deleteJson(route('admin.coe.examination-drive.destroy', $id))->assertOk();
        $this->create()->assertOk();
    }

    /** 2027-01-01: no Pass / Fail on a Director drive, so its pages and downloads name no Passing Marks. */
    public function test_a_director_drive_shows_no_passing_marks(): void
    {
        $id = $this->create()->assertOk()->json('id');
        $this->setUpAs($this->ti, $id)->assertOk();
        // (read as an ordinary drive below, which opens its setup by this mapping)
        DB::table('examination_drive_faculty_maps')->insert(['examination_drive_id' => $id, 'subject_master_pk' => $this->subject,
            'faculty_master_pk' => DB::table('faculty_master')->where('full_name', 'like', $this->names[0].'%')->value('pk'), 'created_date' => now()]);
        $shown = function () use ($id) {
            $this->actingAs($this->admin);
            $with = fn (string $route, array $extra = []) => $this->get(route($route, ['id' => $id, 'subject' => $this->subject] + $extra))->assertOk()
                ->assertSee('Max Marks')->getContent();
            $pages = [
                'setup' => $with('admin.coe.faculty-examination-drive.setup'),
                'coordinates' => $with('admin.coe.examination-drive.coordinates'),
                'setup print' => $with('admin.coe.faculty-examination-drive.setup.export', ['format' => 'print']),
                'coordinates print' => $with('admin.coe.examination-drive.coordinates.export', ['format' => 'print']),
            ];

            return array_map(fn ($html) => str_contains($html, 'Passing Marks') || str_contains($html, 'Passing: 50%'), $pages)
                + ['cc' => $this->getJson(route('admin.coe.cc-examination-drive.details', $id))->assertOk()->json('shows_passing')];
        };
        $on = fn (bool $v) => ['setup' => $v, 'coordinates' => $v, 'setup print' => $v, 'coordinates print' => $v, 'cc' => $v];

        $this->assertSame($on(false), $shown());

        // Any other drive shows them as before, and so does a re-exam of a Director drive made before.
        $type = DB::table('examination_drives')->where('id', $id)->value('examination_type_master_pk');
        DB::table('examination_drives')->where('id', $id)->update(['examination_type_master_pk' => null]);
        $this->assertSame($on(true), $shown());
        DB::table('examination_drives')->where('id', $id)->update(['examination_type_master_pk' => $type]);
        DB::table('coe_reexams')->insert(['main_drive_id' => DB::table('examination_drives')->where('id', '<>', $id)->value('id'),
            'reexam_drive_id' => $id, 'reexam_no' => 99, 'created_at' => now()]);
        $this->assertSame($on(true), $shown());
    }

    public function test_the_training_section_sets_it_up_and_it_goes_to_the_cc(): void
    {
        $id = $this->create()->assertOk()->json('id');
        // Waiting for the Training Section, not faculty (tester, 2026-11-30: CC list said "Pending at Faculty").
        $this->assertSame('Pending at Training Section', ExaminationDrive::find($id)->progress()[0]);

        // The setup page opens for the Training Section on any active subject they pick.
        $page = $this->actingAs($this->ti)->get(route('admin.coe.faculty-examination-drive.setup', ['id' => $id, 'subject' => $this->subject]))
            ->assertOk()->assertSee('set up by the', false);
        $this->assertSame($this->subject, $page->viewData('subjectPk'));
        $this->assertArrayHasKey($this->subject, $page->viewData('subjectOptions'));

        // A plain faculty may not set it up.
        $this->actingAs($this->faculty)->get(route('admin.coe.faculty-examination-drive.setup', ['id' => $id, 'subject' => $this->subject]))->assertNotFound();

        $this->setUpAs($this->ti, $id)->assertOk()->assertJsonPath('message', fn ($m) => str_contains($m, 'Course Coordinator'));

        $maps = DB::table('examination_drive_component_maps')->where('examination_drive_id', $id)->orderBy('id')->get();
        $this->assertCount(2, $maps);
        foreach ([0, 1] as $i) {
            $this->assertSame([$this->names[$i] => [$this->codes[$i]]], json_decode($maps[$i]->faculty_unique_codes, true));
        }
        $this->assertSame(ExaminationDrive::CC_PENDING, ExaminationDrive::find($id)->cc_status);
        $this->assertSame('Pending at CC', ExaminationDrive::find($id)->progress()[0]);
    }

    /**
     * 2026-12-02: on a Director drive each component has its own faculty, so the same OTs may
     * go to a different faculty on another component; within one component, still one faculty.
     */
    public function test_a_director_drive_gives_the_same_ots_to_another_faculty_on_another_component(): void
    {
        $id = $this->create()->assertOk()->json('id');
        $day = fn (int $d) => now()->addDays($d)->toDateString();
        $row = fn (int $i, array $codes) => [
            'component' => $this->components[$i], 'max_marks' => 40, 'source' => 'Faculty', 'faculty' => $this->names[$i],
            'weightage' => 40, 'exam_date' => $day(401 + $i), 'exam_end_date' => $day(401 + $i),
            'sub_faculty' => '[]', 'codes' => '{}', 'unique_codes' => json_encode($codes),
        ];
        $both = $this->codes;

        // Both OTs on both components, each component with its own faculty: allowed.
        $this->actingAs($this->ti)->putJson(route('admin.coe.examination-drive.components.save', $id), [
            'subject_master_pk' => $this->subject,
            'rows' => [$row(0, [$this->names[0] => $both]), $row(1, [$this->names[1] => $both])],
        ])->assertOk();
        $maps = DB::table('examination_drive_component_maps')->where('examination_drive_id', $id)->orderBy('id')->get();
        $this->assertSame([$this->names[1] => $both], json_decode($maps[1]->faculty_unique_codes, true));

        // Two faculty on one component holding the same OT: still refused.
        $this->actingAs($this->ti)->putJson(route('admin.coe.examination-drive.components.save', $id), [
            'subject_master_pk' => $this->subject,
            'rows' => [array_merge($row(0, [$this->names[0] => $both, $this->names[1] => [$both[0]]]), ['sub_faculty' => json_encode([$this->names[1]])]),
                $row(1, [$this->names[1] => $both])],
        ])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'more than one faculty'));
    }

    public function test_cc_reject_tells_the_training_section_and_approval_locks_them(): void
    {
        $id = $this->create()->assertOk()->json('id');
        $this->setUpAs($this->ti, $id)->assertOk();

        $this->actingAs($this->admin)->putJson(route('admin.coe.cc-examination-drive.reject', $id), ['remarks' => 'Fix the dates.'])->assertOk();
        $bell = $this->bells($id, 'Director Assessment Drive Rejected')->first();
        $this->assertNotNull($bell);
        $this->assertStringContainsString('Fix the dates.', $bell->message);

        // Saved again, it goes back to the CC; once approved the Training Section is locked.
        $this->setUpAs($this->ti, $id)->assertOk();
        $this->assertSame(ExaminationDrive::CC_PENDING, ExaminationDrive::find($id)->cc_status);
        DB::table('examination_drives')->where('id', $id)->update(['cc_status' => ExaminationDrive::CC_APPROVED]);
        $this->setUpAs($this->ti, $id)->assertStatus(422);
    }
}
