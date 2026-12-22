<?php

namespace Tests\Feature;

use App\Models\COE\ParticipantCode;
use App\Models\CourseMaster;
use App\Models\ExaminationDrive;
use App\Models\ExaminationDriveComponentMap;
use App\Models\User;
use App\Services\COE\CourseParticipants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * COE → Unique Participant Code → one OT's codes → Edit (design): a pending code is corrected
 * by hand. Own fixture (CoeParticipantCodeFlowTest needs a cohort with no codes at all): any
 * active course + batch of 2+ OTs and a subject without codes there. Development database,
 * in a transaction.
 */
class CoeParticipantCodeEditTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private int $course;

    private int $batch;

    private int $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::where('user_category', '!=', 'S')->first();
        $active = CourseMaster::activeRunning()->pluck('pk')->map(fn ($pk) => (int) $pk)->all();
        $cohort = CourseParticipants::cohorts()
            ->first(fn ($c) => in_array($c->course_master_pk, $active, true) && $c->n >= 2 && $c->n <= 2000);
        $subject = $cohort === null ? null : DB::table('subject_master')->where('active_inactive', 1)
            ->whereNotIn('pk', ParticipantCode::where('course_master_pk', $cohort->course_master_pk)
                ->where('batch', $cohort->batch)->pluck('subject_master_pk'))
            ->orderBy('pk')->value('pk');

        if ($admin === null || $cohort === null || $subject === null) {
            $this->markTestSkipped('Needs a non-OT user, an active course + batch of 2..2000 OTs and an active subject without codes there.');
        }

        $this->admin = $admin;
        $this->course = (int) $cohort->course_master_pk;
        $this->batch = (int) $cohort->batch;
        $this->subject = (int) $subject;

        $this->actingAs($this->admin)->postJson(route('admin.coe.unique-participant-code.generate'), [
            'course' => $this->course,
            'batch' => $this->batch,
            'subject' => $this->subject,
            'prefix' => 'ZZT-',
            'count_start' => '0324',
        ])->assertOk();
    }

    /**
     * The first row of an exam master (Exam Type / Term / Component), or one added for the test when
     * the table is empty (a database freshly migrated for COE); rolled back with the transaction.
     */
    private function masterPk(string $table, string $nameColumn): int
    {
        return (int) (DB::table($table)->value('pk')
            ?? DB::table($table)->insertGetId([$nameColumn => 'ZZ Test '.uniqid(), 'active_inactive' => 1]));
    }

    /**
     * Only the code changes; the same characters as a prefix; no other OT of the course + batch +
     * subject may hold it; a frozen code, or one already given to a faculty on a (not Closed)
     * drive, is refused.
     */
    public function test_a_pending_code_is_edited_by_hand_with_the_same_rules(): void
    {
        [$a, $b] = ParticipantCode::where('course_master_pk', $this->course)->where('batch', $this->batch)
            ->where('subject_master_pk', $this->subject)->orderBy('unique_code')->take(2)->get()->all();
        $put = fn ($code, $value) => $this->actingAs($this->admin)
            ->putJson(route('admin.coe.unique-participant-code.update', $code->pk), ['unique_code' => $value]);

        // The OT's page offers Edit on a pending code, with the dialog.
        $this->actingAs($this->admin)
            ->get(route('admin.coe.unique-participant-code.ot', ['student' => $a->student_master_pk]))
            ->assertOk()
            ->assertSee('class="coe-act coe-act--edit"', false)
            ->assertSee('id="upcEditModal"', false);

        // Edited (trimmed); nothing else of the row changes.
        $old = trim($a->unique_code);
        $put($a, ' ZZE-0001 ')->assertOk()
            ->assertJsonPath('unique_code', 'ZZE-0001')
            ->assertJsonPath('message', "Code {$old} changed to ZZE-0001.");
        $fresh = $a->fresh();
        $this->assertSame('ZZE-0001', trim($fresh->unique_code));
        $this->assertSame(
            [(int) $a->student_master_pk, (int) $a->course_master_pk, (int) $a->batch, (int) $a->subject_master_pk, ParticipantCode::STATUS_PENDING],
            [(int) $fresh->student_master_pk, (int) $fresh->course_master_pk, (int) $fresh->batch, (int) $fresh->subject_master_pk, (int) $fresh->status]);

        // Invalid input is refused and changes nothing.
        $put($a, '')->assertStatus(422)->assertJsonPath('message', 'Enter the unique code.');
        $put($a, 'ZZ E#1')->assertStatus(422)->assertJsonPath('message', 'The unique code may contain letters, digits, - and / only.');
        $put($a, str_repeat('Z', 51))->assertStatus(422);

        // Another OT's code in the same subject is refused.
        $taken = trim($b->unique_code);
        $put($a, $taken)->assertStatus(422)
            ->assertJsonPath('message', "Code {$taken} is already used by another OT for this subject. Choose a different code.");
        $this->assertSame('ZZE-0001', trim($a->fresh()->unique_code));

        // Given to a faculty on a drive of the course: refused until it is removed there.
        $drive = ExaminationDrive::create([
            'drive_name' => 'ZZ Edit Code Drive',
            'examination_type_master_pk' => $this->masterPk('examination_type_master', 'exam_type_name'),
            'term_master_pk' => $this->masterPk('term_master', 'term_name'),
            'course_master_pk' => $this->course,
            'phase' => '2026',
            'academic_session' => 2026,
            'status' => ExaminationDrive::STATUS_ACTIVE,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-05',
            'created_date' => now(),
        ]);
        ExaminationDriveComponentMap::create([
            'examination_drive_id' => $drive->id,
            'subject_master_pk' => $this->subject,
            'component_master_pk' => $this->masterPk('component_master', 'component_name'),
            'max_marks' => 50,
            'passing_marks' => 25,
            'source' => 'Faculty',
            'weightage' => 100,
            'faculty_unique_codes' => ['ZZ Test Faculty' => ['ZZE-0001']],
            'created_date' => now(),
        ]);
        $put($a, 'ZZE-0002')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_starts_with($m,
            'Code ZZE-0001 is already given to ZZ Test Faculty on the examination drive ZZ Edit Code Drive'));
        $this->assertSame('ZZE-0001', trim($a->fresh()->unique_code));

        // A Closed drive no longer holds it.
        $drive->update(['status' => ExaminationDrive::STATUS_CLOSED]);
        $put($a, 'ZZE-0002')->assertOk();

        // Frozen: no edit, and no Edit button.
        $this->actingAs($this->admin)->postJson(route('admin.coe.unique-participant-code.freeze'), ['ids' => [$b->pk]])->assertOk();
        $put($b, 'ZZE-0003')->assertStatus(422)->assertJsonPath('message', 'This code is frozen and can no longer be edited.');
        $this->assertSame($taken, trim($b->fresh()->unique_code));
    }
}
