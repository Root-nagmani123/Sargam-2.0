<?php

namespace Tests\Feature;

use App\Models\COE\ComponentExamType;
use App\Models\User;
use App\Support\COE\AnswerKey;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * COE → Master Data → Component Exam Type Master (2026-12-23): the component's Exam Type comes
 * from the master, whatever its Exam Mode; MCQs drives the answer key and the invigilator rules.
 * Development database, in a transaction.
 */
class CoeComponentExamTypeFlowTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('coe_component_exam_type_master')) {
            $this->markTestSkipped('Run migration 2026_12_23_000001 first.');
        }
        $admin = User::role('Super Admin')->first();
        if (! $admin) {
            $this->markTestSkipped('Needs a Super Admin.');
        }
        $this->admin = $admin;
    }

    public function test_the_master_lists_the_five_types_and_a_rename_follows_on_the_components(): void
    {
        foreach (ComponentExamType::DEFAULTS as $name) {
            $this->assertContains($name, ComponentExamType::activeNames());
        }
        $this->actingAs($this->admin)->get(route('admin.coe.component-exam-type.index'))->assertOk();

        $created = $this->actingAs($this->admin)->postJson(route('admin.coe.component-exam-type.store'),
            ['exam_type_name' => 'Viva Test X', 'active_inactive' => 1])->assertOk()->json('row');
        $this->assertContains('Viva Test X', ComponentExamType::activeNames());

        // A component holding it follows a rename.
        $map = DB::table('examination_drive_component_maps')->value('id');
        if ($map) {
            DB::table('examination_drive_component_maps')->where('id', $map)->update(['exam_type' => 'Viva Test X']);
        }
        $this->actingAs($this->admin)->postJson(route('admin.coe.component-exam-type.store'),
            ['pk' => $created['pk'], 'exam_type_name' => 'Viva Test Y', 'active_inactive' => 1])->assertOk();
        if ($map) {
            $this->assertSame('Viva Test Y', DB::table('examination_drive_component_maps')->where('id', $map)->value('exam_type'));
        }

        // Used by a component: cannot be deleted, even when inactive.
        $this->actingAs($this->admin)->patchJson(route('admin.coe.component-exam-type.toggle-status', $created['pk']), ['active' => 0])->assertOk();
        $this->assertNotContains('Viva Test Y', ComponentExamType::activeNames());
        if ($map) {
            $this->actingAs($this->admin)->deleteJson(route('admin.coe.component-exam-type.destroy', $created['pk']))->assertStatus(422);
        }
    }

    public function test_mcqs_cannot_be_renamed(): void
    {
        $pk = ComponentExamType::where('exam_type_name', ComponentExamType::MCQS)->value('pk');
        $this->actingAs($this->admin)->postJson(route('admin.coe.component-exam-type.store'),
            ['pk' => encrypt($pk), 'exam_type_name' => 'Objective', 'active_inactive' => 1])->assertStatus(422);
        $this->assertSame(ComponentExamType::MCQS, ComponentExamType::find($pk)->exam_type_name);
    }

    public function test_mcqs_alone_takes_the_answer_key_and_mode_plus_mcqs_sets_the_invigilators(): void
    {
        $this->assertTrue(AnswerKey::isObjective('MCQs'));
        $this->assertFalse(AnswerKey::isObjective('MCQs and Descriptive'));
        $this->assertFalse(AnswerKey::isObjective('Descriptive'));

        $this->assertTrue(ComponentExamType::takesNoInvigilators('Offline', 'MCQs'));
        $this->assertFalse(ComponentExamType::takesNoInvigilators('Online', 'MCQs'));
        $this->assertFalse(ComponentExamType::takesNoInvigilators('Offline', 'Descriptive'));
        $this->assertSame(['assistant'], ComponentExamType::rolesNotTaken('Online', 'MCQs'));
        $this->assertSame([], ComponentExamType::rolesNotTaken('Offline & Online', 'MCQs'));
        $this->assertSame([], ComponentExamType::rolesNotTaken('Online', 'Presentation'));
    }

    public function test_the_faculty_setup_offers_every_master_type_whatever_the_exam_mode(): void
    {
        $map = DB::table('examination_drive_component_maps as m')
            ->join('examination_drives as d', 'd.id', '=', 'm.examination_drive_id')
            ->where('d.status', '!=', 0)->first(['m.examination_drive_id', 'm.subject_master_pk']);
        if (! $map) {
            $this->markTestSkipped('Needs a drive with a component.');
        }

        $page = $this->actingAs($this->admin)->get(route('admin.coe.faculty-examination-drive.setup',
            ['id' => $map->examination_drive_id, 'subject' => $map->subject_master_pk]))->assertOk();
        $types = $page->viewData('componentExamTypes');
        foreach (ComponentExamType::activeNames() as $name) {
            $this->assertContains($name, $types);
        }
        $this->assertNotContains('Online Objective', $types);
    }
}
