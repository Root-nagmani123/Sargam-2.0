<?php

namespace Tests\Unit;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Tests\TestCase;

/**
 * The UX4G widget on admin.layouts.timetable runs Voice Navigation, so those pages may ask for
 * the microphone; every other page keeps it denied (PR #422 F-005).
 */
class SecurityHeadersMicrophoneTest extends TestCase
{
    public function test_microphone_is_denied_when_the_widget_layout_did_not_render(): void
    {
        $this->assertStringContainsString('microphone=()', $this->permissionsPolicy(false));
    }

    public function test_microphone_is_allowed_for_self_when_the_widget_layout_rendered(): void
    {
        $this->assertStringContainsString('microphone=(self)', $this->permissionsPolicy(true));
    }

    private function permissionsPolicy(bool $widgetLayoutRendered): string
    {
        $request = Request::create('/any-page');
        $this->app->instance('request', $request);

        if ($widgetLayoutRendered) {
            // Fires the layout's view composers without rendering it (rendering needs a signed-in user).
            $this->app['view']->callComposer($this->app['view']->make('admin.layouts.timetable'));
        }

        return (new SecurityHeaders)->handle($request, fn () => new Response('ok'))
            ->headers->get('Permissions-Policy');
    }
}
