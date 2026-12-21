<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Attendance Records opens for whoever the sidebar shows it to: the route takes
 * coe_attendance_records, or the permission its menu row carries (menu.permission '@menu').
 * Tester (staging): the UI-made row named 'attendance_records', COE held it and got 403.
 * Development database, in a transaction.
 */
class CoeAttendanceRecordsAccessTest extends TestCase
{
    use DatabaseTransactions;

    private const ROUTE = 'admin/coe/attendance-records';

    private User $user;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        $menu = DB::table('menus')->whereIn('route', [self::ROUTE, '/'.self::ROUTE])->whereNull('deleted_at')->first();
        $user = User::where('user_category', '!=', 'S')->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Super Admin'))->first();
        if (! $menu || ! $user) {
            $this->markTestSkipped('Needs the Attendance Records menu row and a non-Super-Admin user.');
        }
        $this->user = $user;
        $this->role = Role::create(['name' => 'ZZ Attendance Test '.uniqid(), 'guard_name' => 'web']);
        $user->syncRoles([$this->role]);
        $user->syncPermissions([]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function grant(string $permission): void
    {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        $this->role->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->user->refresh();
    }

    public function test_without_either_permission_it_is_refused(): void
    {
        $this->actingAs($this->user)->get('/'.self::ROUTE)->assertForbidden();
        $this->actingAs($this->user)->postJson('/'.self::ROUTE, [])->assertForbidden();
    }

    public function test_the_route_permission_opens_it(): void
    {
        $this->grant('coe_attendance_records');

        $this->actingAs($this->user)->get('/'.self::ROUTE)->assertOk();
    }

    public function test_the_permission_its_menu_row_carries_opens_it_and_saves(): void
    {
        // As on staging: the sidebar row names 'attendance_records', held by the role.
        DB::table('menus')->whereIn('route', [self::ROUTE, '/'.self::ROUTE])->update(['permission_name' => 'zz_attendance_records_test']);
        $this->grant('zz_attendance_records_test');

        $this->actingAs($this->user)->get('/'.self::ROUTE)->assertOk();
        // Save is the same path: past the permission check (a validation answer, not 403).
        $this->assertNotSame(403, $this->actingAs($this->user)->postJson('/'.self::ROUTE, [])->status());
    }
}
