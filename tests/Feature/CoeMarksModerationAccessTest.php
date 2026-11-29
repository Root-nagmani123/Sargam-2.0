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
 * Result Records and Marks Moderation opens for whoever the sidebar shows it to: the route
 * takes coe_marks_moderation, or the permission its menu row carries (menu.permission '@menu').
 * Tester: COE saw the menu and got 403 (their UI-made row named another permission).
 * Development database, in a transaction.
 */
class CoeMarksModerationAccessTest extends TestCase
{
    use DatabaseTransactions;

    private const ROUTE = 'admin/coe/marks-moderation';

    private User $user;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        $menu = DB::table('menus')->whereIn('route', [self::ROUTE, '/'.self::ROUTE])->whereNull('deleted_at')->first();
        // A user who is not Super Admin, with a role of their own (only what this test grants).
        $user = User::where('user_category', '!=', 'S')->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Super Admin'))->first();
        if (! $menu || ! $user) {
            $this->markTestSkipped('Needs the Marks Moderation menu row and a non-Super-Admin user.');
        }
        $this->user = $user;
        $this->role = Role::create(['name' => 'ZZ Moderation Test '.uniqid(), 'guard_name' => 'web']);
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
    }

    public function test_the_route_permission_opens_it(): void
    {
        $this->grant('coe_marks_moderation');

        $this->actingAs($this->user)->get('/'.self::ROUTE)->assertOk();
    }

    public function test_the_permission_its_menu_row_carries_opens_it(): void
    {
        // As on the tester's server: the sidebar row names another permission, held by the role.
        DB::table('menus')->whereIn('route', [self::ROUTE, '/'.self::ROUTE])->update(['permission_name' => 'zz_result_records_test']);
        $this->grant('zz_result_records_test');

        $this->actingAs($this->user)->get('/'.self::ROUTE)->assertOk();
    }

    /** @dataProvider typedRoutes */
    public function test_a_menu_row_typed_another_way_still_counts(string $route): void
    {
        DB::table('menus')->whereIn('route', [self::ROUTE, '/'.self::ROUTE])
            ->update(['route' => $route, 'permission_name' => 'zz_result_records_test']);
        $this->grant('zz_result_records_test');

        $this->actingAs($this->user)->get('/'.self::ROUTE)->assertOk();
    }

    public static function typedRoutes(): array
    {
        return [
            'trailing slash' => ['/admin/coe/marks-moderation/'],
            'query string' => ['admin/coe/marks-moderation?scope=active'],
            'full URL' => ['https://sargam.example/admin/coe/marks-moderation'],
            'upper case' => ['Admin/COE/Marks-Moderation'],
        ];
    }

    public function test_another_screens_menu_row_does_not_open_it(): void
    {
        DB::table('menus')->whereIn('route', [self::ROUTE, '/'.self::ROUTE])
            ->update(['route' => 'admin/coe/marks-moderation-report', 'permission_name' => 'zz_result_records_test']);
        $this->grant('zz_result_records_test');

        $this->actingAs($this->user)->get('/'.self::ROUTE)->assertForbidden();
    }
}
