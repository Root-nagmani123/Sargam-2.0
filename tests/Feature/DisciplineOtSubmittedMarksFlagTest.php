<?php

namespace Tests\Feature;

use App\Models\MemoDiscipline;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * "Marks Submitted" on the OT's discipline memo page is off unless the Training
 * Section switches it on, and only the Training Section can switch it.
 */
class DisciplineOtSubmittedMarksFlagTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    private const OT_PAGE = '/memo/discipline/my-memos';
    private const SWITCH = '/memo/discipline/ot-marks-visibility';

    public function test_ot_page_hides_submitted_marks_until_the_flag_is_on(): void
    {
        $ot = $this->officerTrainee();

        MemoDiscipline::setOtCanSeeSubmittedMarks(false, null);
        $this->as($ot, ['Student-OT'])->get(self::OT_PAGE)->assertOk()->assertDontSee('Marks Submitted');

        MemoDiscipline::setOtCanSeeSubmittedMarks(true, null);
        $this->as($ot, ['Student-OT'])->get(self::OT_PAGE)->assertOk()->assertSee('Marks Submitted');
    }

    public function test_an_officer_trainee_cannot_flip_the_switch(): void
    {
        MemoDiscipline::setOtCanSeeSubmittedMarks(false, null);

        $this->as($this->officerTrainee(), ['Student-OT'])
            ->post(self::SWITCH, ['show' => 1])
            ->assertForbidden();

        $this->assertFalse(MemoDiscipline::otCanSeeSubmittedMarks());
    }

    public function test_training_section_flips_the_switch(): void
    {
        MemoDiscipline::setOtCanSeeSubmittedMarks(false, null);

        $admin = $this->staffWithRole('Super Admin');

        $this->as($admin, ['Super Admin'])->get('/memo/discipline')
            ->assertOk()->assertSee('Show submitted marks on OT page');

        $this->as($admin, ['Super Admin'])
            ->post(self::SWITCH, ['show' => 1])
            ->assertRedirect();

        $this->assertTrue(MemoDiscipline::otCanSeeSubmittedMarks());
    }
}
