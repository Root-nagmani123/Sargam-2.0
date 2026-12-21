<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FC\StudentMasterSyncService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Sync Student Master: fills empty student_master columns of migrated FC trainees from their
 * FC registration forms (StudentMasterSyncService).
 *
 * Runs against the database .env points at, inside a rolled-back transaction (per phpunit.xml).
 * Needs the 2026_12_08_000001 sync tables.
 *
 * Run with:  php artisan test --filter=StudentMasterSync
 */
class StudentMasterSyncTest extends TestCase
{
    use DatabaseTransactions;

    private const LOGIN = 'zz_smsync_trainee';
    private const EMAIL = 'zz.smsync@example.test';
    private const MOBILE = '9990011122';
    private const CREATED = '2020-01-02 03:04:05';

    private int $formId;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['student_master', 'user_credentials', 'fc_registration_master', 'student_master_firsts',
            'student_master_seconds', 'student_masters', 'student_master_sync_runs', 'student_master_sync_changes'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("$t is absent in this environment.");
            }
        }

        // A form that declares the lookups the sync resolves per form.
        $formId = DB::table('fc_form_fields as f')
            ->join('fc_form_steps as st', 'st.id', '=', 'f.step_id')
            ->where('f.is_active', 1)
            ->whereIn('f.target_column', ['category_id', 'father_profession_id', 'birth_state_id'])
            ->whereNotNull('f.lookup_table')
            ->groupBy('st.form_id')
            ->havingRaw('COUNT(DISTINCT f.target_column) = 3')
            ->orderByDesc('st.form_id')
            ->value('st.form_id');
        if (! $formId) {
            $this->markTestSkipped('No FC form declares category / father profession / birth state lookups.');
        }
        $this->formId = (int) $formId;
    }

    // ------------------------------------------------------------------ fixtures

    /** @return array{sm: int, uc: int} */
    private function trainee(array $sm = [], array $first = [], array $second = []): array
    {
        $smPk = DB::table('student_master')->insertGetId(array_merge([
            'user_id' => self::LOGIN,
            'first_name' => 'Zed',
            'last_name' => 'Tester',
            'display_name' => 'Zed Tester',
            'email' => self::EMAIL,
            'contact_no' => self::MOBILE,
            'service_master_pk' => 0,
            'created_date' => self::CREATED,
        ], $sm));

        $ucPk = DB::table('user_credentials')->insertGetId([
            'user_name' => self::LOGIN,
            'user_id' => $smPk,
            'user_category' => 'S',
            'email_id' => self::EMAIL,
            'mobile_no' => self::MOBILE,
        ]);

        DB::table('fc_registration_master')->insert(['user_id' => self::LOGIN, 'email' => self::EMAIL, 'contact_no' => self::MOBILE]);
        DB::table('student_masters')->insert(['user_id' => $ucPk, 'form_id' => $this->formId]);

        DB::table('student_master_firsts')->insert(array_merge([
            'user_id' => $ucPk,
            'email' => self::EMAIL,
            'mobile_no' => self::MOBILE,
            'first_name' => 'Zed',
            'date_of_birth' => '1998-05-17',
            'gender' => 'Male',
        ], $first));

        DB::table('student_master_seconds')->insert(array_merge(['user_id' => $ucPk], $second));

        return ['sm' => $smPk, 'uc' => $ucPk];
    }

    private function service(): StudentMasterSyncService
    {
        return app(StudentMasterSyncService::class);
    }

    private function sm(int $pk): object
    {
        return DB::table('student_master')->where('pk', $pk)->first();
    }

    private function formLookup(string $column): array
    {
        $f = DB::table('fc_form_fields as f')->join('fc_form_steps as st', 'st.id', '=', 'f.step_id')
            ->where('st.form_id', $this->formId)->where('f.target_column', $column)->where('f.is_active', 1)
            ->whereNotNull('f.lookup_table')->first(['f.lookup_table', 'f.lookup_value_column', 'f.lookup_label_column']);

        $row = DB::table($f->lookup_table)->orderBy($f->lookup_value_column)->first();

        return [(string) $row->{$f->lookup_value_column}, trim((string) $row->{$f->lookup_label_column})];
    }

    private function all(): array
    {
        return array_keys(StudentMasterSyncService::GROUPS);
    }

    // ------------------------------------------------------------------ tests

    public function test_fills_only_empty_columns_with_converted_values(): void
    {
        [$professionId, $professionName] = $this->formLookup('father_profession_id');
        [$birthStateId, $birthStateName] = $this->formLookup('birth_state_id');
        $stateId = (int) DB::table('state_master')->value('pk');

        $t = $this->trainee(
            sm: ['blood_group' => 'O-'],
            second: [
                'blood_group' => 'B+',
                'dietary_preference' => 'Non-Vegetarian',
                'guardian_or_spouse' => 'Spouse',
                'high_altitude_condition' => 'Yes',
                'nationality' => 'Indian',
                'height_cm' => '172.6',
                'perm_address_line1' => 'House 1',
                'perm_address_line2' => 'Street 2',
                'domicile_state_id' => $stateId,
                'birth_state_id' => $birthStateId,
                'father_profession_id' => $professionId,
            ]
        );

        $summary = $this->service()->apply([$t['sm']], $this->all(), null, 'command');
        $row = $this->sm($t['sm']);

        $this->assertSame(1, $summary['students_updated']);
        $this->assertSame('1998-05-17', (string) $row->dob);
        $this->assertSame('Male', trim((string) $row->gender));
        $this->assertSame('O-', $row->blood_group, 'A value already in student_master must never be overwritten.');
        $this->assertSame('Non-Veg', $row->dietary);
        $this->assertSame(1, (int) $row->isspouse);
        $this->assertSame(1, (int) $row->highattitude_trek);
        $this->assertSame(173, (int) $row->height);
        $this->assertSame('House 1, Street 2', $row->address);
        $this->assertSame($stateId, (int) $row->state_master_pk);
        $this->assertSame($stateId, (int) $row->domicile_state_pk);
        $this->assertSame($birthStateName, $row->birth_state);
        $this->assertSame($professionName, $row->father_profession);
        $india = DB::table('country_master')->whereRaw('UPPER(TRIM(country_name)) = ?', ['INDIA'])->value('pk');
        if ($india) {
            $this->assertSame((int) $india, (int) $row->nationality);
        }
    }

    public function test_category_is_matched_by_name_not_by_id(): void
    {
        $f = DB::table('fc_form_fields as f')->join('fc_form_steps as st', 'st.id', '=', 'f.step_id')
            ->where('st.form_id', $this->formId)->where('f.target_column', 'category_id')->first(['f.lookup_table', 'f.lookup_value_column', 'f.lookup_label_column']);
        if (! Schema::hasTable('admission_category_master') || $f->lookup_table === 'admission_category_master') {
            $this->markTestSkipped('Category lookup is not a separate master here.');
        }

        // Same name, deliberately different ids in the two masters.
        $formCat = DB::table($f->lookup_table)->insertGetId([$f->lookup_label_column => 'ZZ SYNC CAT']);
        DB::table('admission_category_master')->insert(['Seat_name' => 'PADDING ROW']);
        $admission = DB::table('admission_category_master')->insertGetId(['Seat_name' => 'zz sync cat']);
        $this->assertNotSame($formCat, $admission);

        $t = $this->trainee(second: ['category_id' => $formCat]);
        $this->service()->apply([$t['sm']], ['personal'], null, 'command');

        $this->assertSame($admission, (int) $this->sm($t['sm'])->admission_category_pk);
    }

    public function test_a_form_row_belonging_to_someone_else_is_never_used(): void
    {
        $t = $this->trainee(
            first: ['email' => 'someone.else@example.test', 'mobile_no' => '9000000000', 'date_of_birth' => '1990-01-01'],
            second: ['blood_group' => 'AB+']
        );

        $plan = $this->service()->plan($this->service()->loadRows(['pks' => [$t['sm']]]), $this->all())[0];
        $this->assertSame('blocked', $plan['status']);

        $summary = $this->service()->apply([$t['sm']], $this->all(), null, 'command');
        $row = $this->sm($t['sm']);

        $this->assertSame(0, $summary['fields_filled']);
        $this->assertNull($row->dob);
        $this->assertNull($row->blood_group);
    }

    public function test_created_date_is_not_touched(): void
    {
        $t = $this->trainee(second: ['blood_group' => 'A+']);

        $this->service()->apply([$t['sm']], $this->all(), null, 'command');
        $this->assertSame(self::CREATED, (string) $this->sm($t['sm'])->created_date,
            'student_master.created_date is ON UPDATE CURRENT_TIMESTAMP; the sync must keep it.');

        $run = (int) DB::table('student_master_sync_runs')->max('id');
        $this->service()->undo($run, null);
        $this->assertSame(self::CREATED, (string) $this->sm($t['sm'])->created_date);
    }

    public function test_a_value_too_long_for_the_column_is_skipped_not_truncated(): void
    {
        $max = (int) DB::table('information_schema.COLUMNS')->whereRaw('TABLE_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'student_master')->where('COLUMN_NAME', 'city')->value('CHARACTER_MAXIMUM_LENGTH');
        $t = $this->trainee(second: ['perm_city_name' => str_repeat('X', $max + 1), 'blood_group' => 'A+']);

        $plan = $this->service()->plan($this->service()->loadRows(['pks' => [$t['sm']]]), $this->all())[0];
        $city = collect($plan['changes'])->firstWhere('column', 'city');
        $this->assertSame('too_long', $city['action']);

        $this->service()->apply([$t['sm']], $this->all(), null, 'command');
        $this->assertNull($this->sm($t['sm'])->city);
        $this->assertSame('A+', $this->sm($t['sm'])->blood_group);
    }

    public function test_only_selected_groups_are_written(): void
    {
        $t = $this->trainee(second: ['blood_group' => 'A+', 'perm_address_line1' => 'House 9']);

        $this->service()->apply([$t['sm']], ['address'], null, 'command');
        $row = $this->sm($t['sm']);

        $this->assertSame('House 9', $row->address);
        $this->assertNull($row->blood_group);
        $this->assertNull($row->dob);
    }

    public function test_undo_restores_exactly_and_leaves_later_edits_alone(): void
    {
        $t = $this->trainee(sm: ['middle_name' => ''], second: ['blood_group' => 'A+', 'perm_address_line1' => 'House 5']);

        $summary = $this->service()->apply([$t['sm']], $this->all(), null, 'command');
        DB::table('student_master')->where('pk', $t['sm'])->update(['address' => 'Edited by admin', 'created_date' => self::CREATED]);

        $result = $this->service()->undo($summary['run_id'], null);
        $row = $this->sm($t['sm']);

        $this->assertNull($row->blood_group);
        $this->assertNull($row->dob);
        $this->assertSame('Edited by admin', $row->address, 'A field edited after the run must survive undo.');
        $this->assertSame(1, $result['skipped']);
        $this->assertNotNull(DB::table('student_master_sync_runs')->where('id', $summary['run_id'])->value('undone_at'));

        $this->expectException(\RuntimeException::class);
        $this->service()->undo($summary['run_id'], null);
    }

    public function test_photo_is_copied_to_the_student_photo_folder_and_removed_on_undo(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('uploads/77/photo_123.jpg', 'jpeg-bytes');

        $t = $this->trainee(first: ['photo_path' => 'uploads/77/photo_123.jpg']);
        $summary = $this->service()->apply([$t['sm']], ['photo'], null, 'command');

        $name = 'fcsm_'.$t['sm'].'.jpg';
        $this->assertSame(1, $summary['photos_copied']);
        $this->assertSame($name, $this->sm($t['sm'])->photo_path);
        Storage::disk('public')->assertExists('form-uploads/photo/'.$name);
        $this->assertStringEndsWith('storage/form-uploads/photo/'.$name, build_student_photo_url($name));

        $this->service()->undo($summary['run_id'], null);
        $this->assertNull($this->sm($t['sm'])->photo_path);
        Storage::disk('public')->assertMissing('form-uploads/photo/'.$name);
    }

    public function test_a_missing_photo_file_is_skipped(): void
    {
        Storage::fake('public');
        $t = $this->trainee(first: ['photo_path' => 'uploads/77/not_there.jpg']);

        $plan = $this->service()->plan($this->service()->loadRows(['pks' => [$t['sm']]]), ['photo'])[0];
        $this->assertSame('file_missing', collect($plan['changes'])->firstWhere('column', 'photo_path')['action']);
    }

    // ------------------------------------------------------------------ access

    private function actor(int $offset, ?string $permission = null): User
    {
        $user = User::query()->orderBy('pk')->skip($offset)->first();
        if (! $user) {
            $this->markTestSkipped('Not enough user_credentials rows.');
        }
        $user->syncRoles([]);
        $user->syncPermissions([]);
        $role = Role::create(['name' => 'zz_smsync_role_'.$offset, 'guard_name' => 'web']);
        $role->givePermissionTo(Permission::where('name', 'dashboard')->where('guard_name', 'web')->firstOrFail());
        if ($permission) {
            $role->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        }
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    public function test_the_page_is_gated_by_the_migration_permission(): void
    {
        $this->get('/admin/student-master-sync/data')->assertRedirect(route('login'));
        $this->post('/admin/student-master-sync', ['pks' => [1], 'groups' => ['identity']])->assertRedirect(route('login'));

        $outsider = $this->actor(5);
        $this->actingAs($outsider)->get('/admin/student-master-sync/data')->assertStatus(403);
        $this->actingAs($outsider)->post('/admin/student-master-sync', ['pks' => [1], 'groups' => ['identity']])->assertStatus(403);
        $this->actingAs($outsider)->post('/admin/student-master-sync/runs/1/undo')->assertStatus(403);

        $holder = $this->actor(6, 'data_migration_students');
        $this->actingAs($holder)->get('/admin/student-master-sync/data')->assertOk()->assertJsonStructure(['data', 'counts']);
        $this->actingAs($holder)->get('/admin/student-master-sync/runs')->assertOk();
    }

    public function test_the_page_syncs_and_reports_through_http(): void
    {
        $t = $this->trainee(second: ['blood_group' => 'A+']);
        $holder = $this->actor(6, 'data_migration_students');

        $this->actingAs($holder)->get('/admin/student-master-sync')->assertOk()->assertSee('Sync Student Master from FC Forms');

        $data = $this->actingAs($holder)->get('/admin/student-master-sync/data?filter_search='.self::LOGIN)->assertOk()->json('data');
        $this->assertSame('needs', collect($data)->firstWhere('pk', $t['sm'])['status']);

        $this->actingAs($holder)->get('/admin/student-master-sync/detail/'.$t['sm'])->assertOk()
            ->assertJsonPath('status', 'needs');

        $preview = $this->actingAs($holder)->post('/admin/student-master-sync/preview', ['pks' => [$t['sm']], 'groups' => $this->all()])
            ->assertOk()->json();
        $this->assertGreaterThan(0, $preview['fields']);

        $result = $this->actingAs($holder)->post('/admin/student-master-sync', ['pks' => [$t['sm']], 'groups' => $this->all()])
            ->assertOk()->json();
        $this->assertSame($preview['fields'], $result['fields_filled'], 'The preview must match what is written.');
        $this->assertSame('A+', $this->sm($t['sm'])->blood_group);

        $this->actingAs($holder)->post('/admin/student-master-sync/runs/'.$result['run_id'].'/undo')->assertOk();
        $this->assertNull($this->sm($t['sm'])->blood_group);
    }
}
