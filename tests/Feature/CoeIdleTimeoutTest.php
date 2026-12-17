<?php

namespace Tests\Feature;

use App\Models\FacultyMaster;
use App\Models\User;
use App\Services\COE\RajbhashaPaperService;
use App\Support\COE\IdleTimeout;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Inactivity screen-out on the question paper screens: a screen with minutes in
 * config('coe.idle_timeout.screens') starts CoeIdleTimeout; the sign-out route ends the
 * session and leaves the message for the sign-in page.
 */
class CoeIdleTimeoutTest extends TestCase
{
    use DatabaseTransactions;

    private User $faculty;

    protected function setUp(): void
    {
        parent::setUp();

        $this->faculty = User::role('Faculty')->get()
            ->first(fn (User $u) => FacultyMaster::where('employee_master_pk', $u->user_id)->exists())
            ?? $this->markTestSkipped('No Faculty-role user linked to faculty_master.');
    }

    public function test_the_faculty_question_paper_list_starts_the_screen_out_with_its_minutes(): void
    {
        config(['coe.idle_timeout.screens.faculty_question_paper' => 2]);

        $this->actingAs($this->faculty)
            ->get(route('admin.coe.faculty-question-paper.index'))
            ->assertOk()
            ->assertSee('js/coe-idle-timeout.js', false)
            ->assertSee('CoeIdleTimeout.start(', false)
            ->assertSee('"screen":"faculty_question_paper"', false)
            ->assertSee('"minutes":2', false)
            ->assertSee('"label":"2 minutes"', false);
    }

    public function test_the_rajbhasha_question_paper_list_starts_the_screen_out_with_its_own_minutes(): void
    {
        // Rajbhasha is whoever holds the permission; given directly here, rolled back with the test.
        $rajbhasha = User::whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['Faculty', 'Super Admin']))
            ->where('user_category', '!=', 'F')
            ->first()
            ?? $this->markTestSkipped('No non-faculty user to act as Rajbhasha.');
        $rajbhasha->givePermissionTo(RajbhashaPaperService::PERMISSION);

        // A time of its own: the faculty list's minutes don't apply here.
        config([
            'coe.idle_timeout.screens.faculty_question_paper' => 2,
            'coe.idle_timeout.screens.rajbhasha_question_paper' => 3,
        ]);

        $this->actingAs($rajbhasha)
            ->get(route('admin.coe.my-question-paper.index'))
            ->assertOk()
            ->assertSee('CoeIdleTimeout.start(', false)
            ->assertSee('"screen":"rajbhasha_question_paper"', false)
            ->assertSee('"minutes":3', false)
            ->assertSee('"label":"3 minutes"', false);
    }

    public function test_a_screen_set_to_zero_has_no_screen_out(): void
    {
        config(['coe.idle_timeout.screens.faculty_question_paper' => 0]);

        $this->actingAs($this->faculty)
            ->get(route('admin.coe.faculty-question-paper.index'))
            ->assertOk()
            ->assertDontSee('CoeIdleTimeout.start(', false);
    }

    public function test_sign_out_ends_the_session_and_tells_the_sign_in_page_why(): void
    {
        config(['coe.idle_timeout.screens.faculty_question_paper' => 2]);

        $this->actingAs($this->faculty)
            ->postJson(route('admin.coe.idle-timeout.sign-out'), ['screen' => 'faculty_question_paper'])
            ->assertOk()
            ->assertJson(['redirect' => route('login')])
            ->assertSessionHas('error', 'You were signed out after 2 minutes of inactivity. Please sign in again.');

        $this->assertGuest();
    }

    public function test_sign_out_needs_a_login(): void
    {
        $this->postJson(route('admin.coe.idle-timeout.sign-out'), ['screen' => 'faculty_question_paper'])
            ->assertUnauthorized();
    }

    public function test_labels_read_naturally(): void
    {
        $this->assertSame('2 minutes', IdleTimeout::label(2));
        $this->assertSame('1 minute', IdleTimeout::label(1));
        $this->assertSame('1.5 minutes', IdleTimeout::label(1.5));
        $this->assertSame('30 seconds', IdleTimeout::label(0.5));
        $this->assertNull(IdleTimeout::minutes('no_such_screen'));
    }
}
