<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\UserController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The dashboard card views (?view=counsellees, ?view=house) keep their own view whatever
 * the role-based type scope says; a plain Cadre view the scope does not reach is still
 * steered to House. A Tutor Group counts as the cadre pair (counsellorGroupTypePks()
 * includes Tutor types), so a tutor-only faculty is never steered off it.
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
        $houseOnly = ['cadre' => false, 'house' => true];

        $this->assertSame('cadre', $this->groupView(['view' => 'counsellees'], $houseOnly));
        $this->assertSame('house', $this->groupView(['view' => 'house'], ['cadre' => true, 'house' => false]));
        // Still steered: a plain view the role does not reach.
        $this->assertSame('house', $this->groupView(['view' => 'cadre'], $houseOnly));
        $this->assertSame('house', $this->groupView([], $houseOnly));
    }

    public function test_a_tutor_only_faculty_gets_the_cadre_pair_and_stays_on_it(): void
    {
        $oversight = ['Super Admin', 'Admin', 'PA', 'Training-Induction', 'Training Induction Admin', 'Training MCTP Admin', 'Training IST'];
        $tutorOnly = DB::table('group_type_master_course_master_map as g')
            ->join('course_group_type_master as t', 't.pk', '=', 'g.type_name')
            ->where('g.active_inactive', 1)->where('t.active_inactive', 1)->where('t.type_name', 'like', '%tutor%')
            ->whereNotExists(fn ($q) => $q->from('group_type_master_course_master_map as g2')
                ->join('course_group_type_master as t2', 't2.pk', '=', 'g2.type_name')
                ->whereColumn('g2.facility_id', 'g.facility_id')->where('g2.active_inactive', 1)
                ->where('t2.type_name', 'like', '%counsellor%'))
            ->distinct()->pluck('g.facility_id');

        $user = null;
        foreach ($tutorOnly as $facultyPk) {
            $emp = DB::table('faculty_master')->where('pk', $facultyPk)->value('employee_master_pk');
            foreach ($emp ? User::where('user_id', $emp)->get() : [] as $candidate) {
                if ($candidate->roles->isNotEmpty() && $candidate->roles->pluck('name')->intersect($oversight)->isEmpty()) {
                    $user = $candidate;
                    break 2;
                }
            }
        }
        if (! $user) {
            $this->markTestSkipped('no tutor-only faculty login without an oversight role');
        }
        $this->actingAs($user);

        $scope = new \ReflectionMethod(UserController::class, 'otParticipantsGroupTypeScope');
        $scope->setAccessible(true);
        $typeScope = $scope->invoke(app(UserController::class), []);

        $this->assertTrue($typeScope['cadre'], 'a Tutor Group alone sets the cadre pair');
        $this->assertSame('cadre', $this->groupView([], $typeScope));
        $this->assertSame('cadre', $this->groupView(['view' => 'counsellees'], $typeScope));
    }
}
