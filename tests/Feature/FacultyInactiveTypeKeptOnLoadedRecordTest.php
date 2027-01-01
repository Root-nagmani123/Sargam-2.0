<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The Add Faculty page lists active faculty types only, but it can also load an
 * existing faculty (name suggestion -> faculty/details/{id}) and save it back
 * through faculty/store as an update. A faculty whose type was deactivated must
 * keep that type and its faculty_code when saved with only a non-type change;
 * store() regenerates the code whenever the posted type differs from the stored one.
 *
 * Runs against the database .env points at, inside a transaction that is rolled back.
 */
class FacultyInactiveTypeKeptOnLoadedRecordTest extends TestCase
{
    private bool $inTransaction = false;

    private int $inactiveTypePk;
    private int $facultyPk;
    private string $facultyCode = 'ZZI-00007';

    protected function setUp(): void
    {
        parent::setUp();

        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $this->markTestSkipped('No database connection: '.$e->getMessage());
        }

        DB::beginTransaction();
        $this->inTransaction = true;

        // A faculty holding type T, then T is deactivated.
        $this->inactiveTypePk = DB::table('faculty_type_master')->insertGetId([
            'faculty_type_name' => 'ZZ Inactive Test Type',
            'shot_faculty_type_name' => 'ZZI',
            'active_inactive' => 1,
        ]);
        $this->facultyPk = DB::table('faculty_master')->insertGetId([
            'faculty_type' => (string) $this->inactiveTypePk,
            'first_name' => 'Zzinactive', 'full_name' => 'Zzinactive',
            'faculty_code' => $this->facultyCode,
            'country_master_pk' => 0, 'state_master_pk' => 0, 'state_district_mapping_pk' => 0, 'city_master_pk' => 0,
        ]);
        DB::table('faculty_type_master')->where('pk', $this->inactiveTypePk)->update(['active_inactive' => 0]);

        $employeePk = DB::table('employee_master')->insertGetId(['first_name' => 'Zz', 'last_name' => 'Reviewer']);
        $userPk = DB::table('user_credentials')->insertGetId([
            'user_name' => 'fit.'.$employeePk, 'user_id' => $employeePk, 'user_category' => 'E',
        ]);
        $this->actingAs(User::find($userPk));
    }

    protected function tearDown(): void
    {
        if ($this->inTransaction) {
            DB::rollBack();
            $this->inTransaction = false;
        }

        parent::tearDown();
    }

    private function savePayload(array $overrides = []): array
    {
        return array_merge([
            'facultyType' => $this->inactiveTypePk,
            'firstName' => 'Zzinactive',
            'middlename' => 'Edited',
            'country' => DB::table('country_master')->value('pk'),
            // Required on the page's first step; the loaded record's own values.
            'state' => 0, 'district' => 0, 'city' => 0,
            'current_sector' => DB::table('faculty_sector_master')->where('active_inactive', 1)->value('pk'),
        ], $overrides);
    }

    public function test_details_endpoint_supplies_the_inactive_type_name_the_create_page_reinjects(): void
    {
        $json = $this->getJson('/faculty/details/'.$this->facultyPk)->assertOk()->json();

        $this->assertSame((string) $this->inactiveTypePk, (string) $json['faculty_type']);
        $this->assertSame('ZZ Inactive Test Type', $json['faculty_type_master']['faculty_type_name']);
    }

    public function test_saving_a_loaded_record_with_only_a_non_type_change_keeps_type_and_code(): void
    {
        $this->postJson('/faculty/store', $this->savePayload(['faculty_id' => $this->facultyPk]))
            ->assertOk()
            ->assertJson(['status' => true]);

        $row = DB::table('faculty_master')->where('pk', $this->facultyPk)->first(['faculty_type', 'faculty_code', 'middle_name']);
        $this->assertSame('Edited', $row->middle_name, 'the non-type change was saved');
        $this->assertSame((string) $this->inactiveTypePk, (string) $row->faculty_type);
        $this->assertSame($this->facultyCode, $row->faculty_code);
    }

    public function test_a_new_record_cannot_take_the_inactive_type(): void
    {
        $this->postJson('/faculty/store', $this->savePayload(['firstName' => 'Zznewrecord']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('facultyType');
    }
}
