<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\UserController;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * A faculty with a Tutor Group (no Counsellor Group, so typeScope cadre = false) and a
 * House Group: the role-based view steering moved My Counsellees / Tutor onto the House
 * view, so its export listed the house instead of the counsellees. The card views keep
 * their own view; a plain Cadre view is still steered.
 */
class OtParticipantsCardViewSteeringTest extends TestCase
{
    private function groupView(array $query, array $typeScope): string
    {
        $method = new \ReflectionMethod(UserController::class, 'otParticipantsGroupView');
        $method->setAccessible(true);

        return $method->invoke(app(UserController::class), Request::create('/', 'GET', $query), $typeScope);
    }

    public function test_card_views_are_never_steered(): void
    {
        $tutorWithHouse = ['cadre' => false, 'house' => true];

        $this->assertSame('cadre', $this->groupView(['view' => 'counsellees'], $tutorWithHouse));
        $this->assertSame('house', $this->groupView(['view' => 'house'], ['cadre' => true, 'house' => false]));
        // Still steered: a plain view the role does not reach.
        $this->assertSame('house', $this->groupView(['view' => 'cadre'], $tutorWithHouse));
        $this->assertSame('house', $this->groupView([], $tutorWithHouse));
    }
}
