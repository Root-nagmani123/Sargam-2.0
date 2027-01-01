<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The OT participants page's "Counsellor / Tutor" pair covers Tutor Groups, counsellor
 * types first (the tie-break when a student sits in both); the cadre resolution keeps
 * reading Counsellor Groups only, since a tutor group name ("O") is no cadre.
 */
class CounsellorTutorGroupTypesTest extends TestCase
{
    public function test_tutor_types_follow_counsellor_types_but_not_in_cadre_resolution(): void
    {
        $method = new \ReflectionMethod(UserController::class, 'counsellorGroupTypePks');
        $method->setAccessible(true);
        $controller = app(UserController::class);

        $types = fn (string $like) => DB::table('course_group_type_master')
            ->where('active_inactive', 1)->where('type_name', 'like', $like)->pluck('pk')->all();
        $counsellor = $types('%counsellor%');
        $tutor = $types('%tutor%');
        if ($tutor === []) {
            $this->markTestSkipped('no Tutor Group type');
        }

        $this->assertSame(array_values(array_unique([...$counsellor, ...$tutor])), $method->invoke($controller));
        $this->assertSame($counsellor, $method->invoke($controller, false));
    }
}
