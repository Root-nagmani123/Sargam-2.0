<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\IdleTimeout;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Screen inactivity time (config/idle_timeout.php, public/js/idle-timeout.js):
 * Student Medical Exemption stays signed in up to 8 hours idle, then signs out.
 * Runs against the real database (see phpunit.xml); writes roll back.
 */
class IdleTimeoutTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // The rules below are checked on 8 hours, whatever the screen is set to locally.
        config(['idle_timeout.screens.student_medical_exemption' => 480.0]);
    }

    private function superAdmin(): User
    {
        $user = User::query()->whereIn('pk', fn ($q) => $q->select('model_id')->from('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'Super Admin'))->first();
        if (! $user) {
            $this->markTestSkipped('No Super Admin user.');
        }

        return $user;
    }

    public function test_student_medical_exemption_has_eight_hours(): void
    {
        $this->assertSame(480.0, IdleTimeout::minutes('student_medical_exemption'));
        $this->assertSame('8 hours', IdleTimeout::label(480));
        $this->assertSame('1 hour 30 minutes', IdleTimeout::label(90));
        $this->assertSame('30 seconds', IdleTimeout::label(0.5));
        $this->assertNull(IdleTimeout::minutes('no_such_screen'));

        // Pings well inside the session's own idle limit.
        config(['session.lifetime' => 30]);
        $this->assertSame(300, IdleTimeout::keepAliveSeconds());
        config(['session.lifetime' => 2]);
        $this->assertSame(60, IdleTimeout::keepAliveSeconds());
    }

    public function test_the_partial_starts_the_timer_only_for_a_screen_with_a_time(): void
    {
        $this->actingAs($this->superAdmin());

        $html = view('partials.idle_timeout', ['screen' => 'student_medical_exemption'])->render();
        $this->assertStringContainsString('js/idle-timeout.js', $html);
        $this->assertStringContainsString('"minutes":480', $html);
        $this->assertStringContainsString('"keepAliveUrl"', $html);

        $this->assertSame('', trim(view('partials.idle_timeout', ['screen' => 'no_such_screen'])->render()));
    }

    public function test_the_medical_exemption_pages_load_the_timer(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('medical_case_master')) {
            $this->markTestSkipped('medical_case_master is missing on this database.');
        }
        $this->actingAs($this->superAdmin());

        foreach (['student.medical.exemption.index', 'student.medical.exemption.create'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertSee('js/idle-timeout.js', false)
                ->assertSee('"screen":"student_medical_exemption"', false)
                ->assertSee('"minutes":480', false);
        }
    }

    public function test_keep_alive_answers_only_for_a_screen_with_a_time(): void
    {
        $this->actingAs($this->superAdmin());

        $this->postJson(route('idle-timeout.keep-alive'), ['screen' => 'student_medical_exemption'])->assertNoContent();
        $this->postJson(route('idle-timeout.keep-alive'), ['screen' => 'no_such_screen'])->assertStatus(422);
    }

    public function test_keep_alive_without_a_session_is_401(): void
    {
        $this->postJson(route('idle-timeout.keep-alive'), ['screen' => 'student_medical_exemption'])->assertStatus(401);
    }

    public function test_sign_out_ends_the_session_with_a_message(): void
    {
        $this->actingAs($this->superAdmin());

        $this->postJson(route('idle-timeout.sign-out'), ['screen' => 'student_medical_exemption'])
            ->assertOk()->assertJson(['redirect' => route('login')])
            ->assertSessionHas('error', 'You were signed out after 8 hours of inactivity. Please sign in again.');
        $this->assertGuest();
    }
}
