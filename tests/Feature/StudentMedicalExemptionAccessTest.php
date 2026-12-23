<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Student Medical Exemption routes need the screen's permission (student_medical_exemption)
 * or Super Admin. They used to need only a login, so a trainee could list every
 * trainee's exemptions, diagnoses and gender, and post to store/update/delete.
 */
class StudentMedicalExemptionAccessTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    private const PERMISSION = 'student_medical_exemption';

    private int $seq = 0;

    /** A fresh login with the given category, Spatie role (or none) and session roles. */
    private function account(string $category, ?string $role, array $sessionRoles): array
    {
        if ($role !== null && ! DB::table('roles')->where('name', $role)->exists()) {
            $this->markTestSkipped("no '$role' role in this database");
        }

        $userId = (int) DB::table('user_credentials')->max('user_id') + 900100 + $this->seq++;
        $user = User::find(DB::table('user_credentials')->insertGetId([
            'user_name' => 'smeacc.'.$userId, 'user_id' => $userId, 'user_category' => $category,
        ]));
        if ($role !== null) {
            $user->assignRole($role);
        }

        return [$user->fresh(), $sessionRoles];
    }

    private function as(array $actor)
    {
        [$user, $sessionRoles] = $actor;

        return $this->actingAs($user)->withSession(['user_roles' => $sessionRoles]);
    }

    /** An existing exemption row and a course that has mapped students, or skip. */
    private function fixture(): array
    {
        $pk = DB::table('student_medical_exemption')->orderByDesc('pk')->value('pk');
        $course = DB::table('student_course_group_map as scg')
            ->join('group_type_master_course_master_map as gm', 'scg.group_type_master_course_master_map_pk', '=', 'gm.pk')
            ->join('student_master as sm', 'scg.student_master_pk', '=', 'sm.pk')
            ->where('sm.status', '1')
            ->value('gm.course_name');

        if (! $pk || ! $course) {
            $this->markTestSkipped('needs a student_medical_exemption row and a course with mapped students');
        }

        return [(int) $pk, $course];
    }

    public function test_accounts_without_the_screen_permission_get_403_on_every_route_and_write_nothing(): void
    {
        [$pk, $course] = $this->fixture();
        $id = encrypt($pk);
        $before = DB::table('student_medical_exemption')->count();
        $row = (array) DB::table('student_medical_exemption')->where('pk', $pk)->first();

        $actors = [
            'Officer Trainee' => $this->account('S', 'Officer Trainee', ['Student-OT']),
            'Employee-only' => $this->account('E', 'Employee', ['Employee']),
            'no role' => $this->account('E', null, []),
        ];

        foreach ($actors as $label => $actor) {
            $requests = [
                'index (ajax)' => fn () => $this->as($actor)->getJson('/student-medical-exemption?draw=1&start=0&length=5&status=archive', ['X-Requested-With' => 'XMLHttpRequest']),
                'get-students-by-course' => fn () => $this->as($actor)->getJson('/student-medical-exemption/get-students-by-course?course_id='.$course),
                'create' => fn () => $this->as($actor)->get('/student-medical-exemption/create'),
                'show' => fn () => $this->as($actor)->getJson('/student-medical-exemption/show/'.$id),
                'document' => fn () => $this->as($actor)->get('/student-medical-exemption/document/'.$id),
                'edit' => fn () => $this->as($actor)->get('/student-medical-exemption/edit/'.$id),
                'export' => fn () => $this->as($actor)->get('/student-medical-exemption/export?format=xlsx'),
                'store' => fn () => $this->as($actor)->post('/student-medical-exemption/store', []),
                'update' => fn () => $this->as($actor)->post('/student-medical-exemption/update/'.$id, ['Description' => 'smeacc probe']),
                'delete' => fn () => $this->as($actor)->delete('/student-medical-exemption/delete/'.$id),
            ];

            foreach ($requests as $name => $send) {
                $this->assertSame(403, $send()->status(), "$label: $name");
            }
        }

        $this->assertSame($before, DB::table('student_medical_exemption')->count(), 'no row created or deleted');
        $this->assertEquals($row, (array) DB::table('student_medical_exemption')->where('pk', $pk)->first(), 'the target row is unchanged');
    }

    public function test_permission_holders_and_super_admin_reach_the_module(): void
    {
        if (! DB::table('permissions')->where('name', self::PERMISSION)->exists()) {
            $this->markTestSkipped("no '".self::PERMISSION."' permission in this database");
        }
        [$pk, $course] = $this->fixture();

        $holder = $this->account('E', null, []);
        $holder[0]->givePermissionTo(self::PERMISSION);

        $actors = [
            'permission holder' => [$holder[0]->fresh(), []],
            // Real staff get the permission through a role, not a direct grant.
            'Doctor role' => $this->account('E', 'Doctor', ['Doctor']),
            'Super Admin' => $this->account('E', 'Super Admin', ['Super Admin']),
        ];

        foreach ($actors as $label => $actor) {
            $list = $this->as($actor)->getJson('/student-medical-exemption/get-students-by-course?course_id='.$course);
            $this->assertSame(200, $list->status(), "$label: get-students-by-course");
            $this->assertNotEmpty($list->json('students'), "$label: students listed");
            $this->assertArrayHasKey('gender', $list->json('students.0'), "$label: gender in the list");

            $show = $this->as($actor)->getJson('/student-medical-exemption/show/'.encrypt($pk));
            $this->assertSame(200, $show->status(), "$label: show");
            $this->assertArrayHasKey('gender', $show->json(), "$label: gender in show");

            $row = null;
            foreach (['active', 'archive'] as $tab) {
                $feed = $this->as($actor)->getJson('/student-medical-exemption?draw=1&start=0&length=5&status='.$tab, ['X-Requested-With' => 'XMLHttpRequest']);
                $this->assertSame(200, $feed->status(), "$label: list feed ($tab)");
                $row = $row ?? ($feed->json('data.0') ?: null);
            }
            if ($row === null) {
                $this->markTestSkipped('no exemption row on either tab, so gender in the list feed cannot be checked');
            }
            $this->assertArrayHasKey('gender', $row, "$label: gender in the list feed");
        }
    }
}
