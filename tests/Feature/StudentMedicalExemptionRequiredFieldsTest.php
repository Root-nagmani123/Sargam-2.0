<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\RollsBackAgainstAppDatabase;
use Tests\TestCase;

/**
 * Exemption Category and Treating Doctor are NOT NULL columns with no default, so a save
 * without them used to reach the database and fail with a 500. They are now required
 * by validation on both Add (store) and Edit (update).
 */
class StudentMedicalExemptionRequiredFieldsTest extends TestCase
{
    use RollsBackAgainstAppDatabase;

    private function holder(): User
    {
        if (! DB::table('permissions')->where('name', 'student_medical_exemption')->exists()) {
            $this->markTestSkipped("no 'student_medical_exemption' permission in this database");
        }

        $userId = (int) DB::table('user_credentials')->max('user_id') + 900300;
        $user = User::find(DB::table('user_credentials')->insertGetId([
            'user_name' => 'smereq.'.$userId, 'user_id' => $userId, 'user_category' => 'E',
        ]));
        $user->givePermissionTo('student_medical_exemption');

        return $user->fresh();
    }

    /** A complete existing row, used both as the edit target and as valid field values. */
    private function template(): object
    {
        $row = DB::table('student_medical_exemption')
            ->whereNotNull('course_master_pk')->whereNotNull('student_master_pk')
            ->whereNotNull('employee_master_pk')->whereNotNull('exemption_medical_speciality_pk')
            ->whereNotNull('exemption_category_master_pk')->whereNotNull('from_date')
            ->orderByDesc('pk')->first();

        if (! $row) {
            $this->markTestSkipped('needs a complete student_medical_exemption row');
        }

        return $row;
    }

    private function payload(object $row, array $override): array
    {
        return array_merge([
            'course_master_pk' => $row->course_master_pk,
            'student_master_pk' => $row->student_master_pk,
            'employee_master_pk' => $row->employee_master_pk,
            'exemption_category_master_pk' => $row->exemption_category_master_pk,
            'exemption_medical_speciality_pk' => $row->exemption_medical_speciality_pk,
            'opd_category' => $row->opd_category ?: 'OPD',
            'arrival_date' => substr((string) $row->from_date, 0, 10),
            'active_inactive' => 1,
        ], $override);
    }

    public function test_add_without_a_category_is_refused_by_validation_not_the_database(): void
    {
        $row = $this->template();
        $before = DB::table('student_medical_exemption')->count();

        $response = $this->actingAs($this->holder())
            ->postJson('/student-medical-exemption/store', $this->payload($row, ['exemption_category_master_pk' => '']));

        $response->assertStatus(422)->assertJsonValidationErrors('exemption_category_master_pk');
        $this->assertSame($before, DB::table('student_medical_exemption')->count(), 'no row created');
    }

    public function test_edit_with_category_or_doctor_cleared_is_refused_and_the_row_is_unchanged(): void
    {
        $row = $this->template();
        $user = $this->holder();

        foreach (['exemption_category_master_pk', 'employee_master_pk'] as $field) {
            $response = $this->actingAs($user)
                ->postJson('/student-medical-exemption/update/'.encrypt($row->pk), $this->payload($row, [$field => '']));

            $response->assertStatus(422)->assertJsonValidationErrors($field);
        }

        $this->assertEquals((array) $row, (array) DB::table('student_medical_exemption')->where('pk', $row->pk)->first(), 'row unchanged');
    }
}
