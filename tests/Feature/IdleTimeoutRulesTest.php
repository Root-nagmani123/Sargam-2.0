<?php

namespace Tests\Feature;

use App\Support\IdleTimeout;
use Tests\TestCase;

/**
 * Screen inactivity time: the rules that need no database (no DatabaseTransactions here,
 * so this file runs on a machine without one). The request-level limits are in
 * IdleTimeoutTest.
 */
class IdleTimeoutRulesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['idle_timeout.screens.student_medical_exemption' => 480.0]);
    }

    public function test_student_medical_exemption_has_eight_hours(): void
    {
        $this->assertSame(480.0, IdleTimeout::minutes('student_medical_exemption'));
        $this->assertSame('8 hours', IdleTimeout::label(480));
        $this->assertSame('1 hour 30 minutes', IdleTimeout::label(90));
        $this->assertSame('30 seconds', IdleTimeout::label(0.5));
        $this->assertNull(IdleTimeout::minutes('no_such_screen'));

        config(['session.lifetime' => 30]);
        $this->assertSame(300, IdleTimeout::keepAliveSeconds());
        $this->assertSame(1800, IdleTimeout::sessionLimitSeconds());
        config(['session.lifetime' => 2]);
        $this->assertSame(60, IdleTimeout::keepAliveSeconds());
    }

    public function test_only_the_screens_routes_get_its_minutes(): void
    {
        foreach (['index', 'create', 'edit', 'store', 'update', 'show', 'export'] as $action) {
            $this->assertSame('student_medical_exemption', IdleTimeout::screenForRoute('student.medical.exemption.'.$action));
        }
        $this->assertNull(IdleTimeout::screenForRoute('admin.dashboard'));
        $this->assertNull(IdleTimeout::screenForRoute(null));

        // A screen switched off (0 minutes) gives its routes nothing.
        config(['idle_timeout.screens.student_medical_exemption' => 0]);
        $this->assertNull(IdleTimeout::screenForRoute('student.medical.exemption.index'));
    }

    public function test_the_header_poll_is_a_background_request(): void
    {
        $this->assertTrue(IdleTimeout::isBackground('admin.notifications.panels'));
        $this->assertFalse(IdleTimeout::isBackground('student.medical.exemption.index'));
        $this->assertFalse(IdleTimeout::isBackground(null));
    }

    public function test_the_partial_starts_the_timer_only_for_a_screen_with_a_time(): void
    {
        $html = view('partials.idle_timeout', ['screen' => 'student_medical_exemption'])->render();
        $this->assertStringContainsString('js/idle-timeout.js', $html);
        $this->assertStringContainsString('"minutes":480', $html);
        $this->assertStringContainsString('"keepAliveUrl"', $html);

        $this->assertSame('', trim(view('partials.idle_timeout', ['screen' => 'no_such_screen'])->render()));
    }

    public function test_keep_alive_without_a_session_is_401(): void
    {
        $this->postJson(route('idle-timeout.keep-alive'), ['screen' => 'student_medical_exemption'])->assertStatus(401);
    }
}
