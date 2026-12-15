<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Migration 000026: the OT panel menus are hidden from administrators and granted to
 * both OT roles (Officer Trainee, Student-OT); a rollback restores the flag and keeps the grants.
 */
class ClubSocietyOtMenuVisibilityTest extends TestCase
{
    private const MIGRATION = 'migrations/society/2026_12_04_000026_ot_club_society_menus_for_ots_only.php';

    private string $previousConnection;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.ot_menu_probe' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        $this->previousConnection = DB::getDefaultConnection();
        DB::setDefaultConnection('ot_menu_probe');

        Schema::create('menus', function ($t) {
            $t->increments('id'); $t->string('route'); $t->integer('exclude_from_admin')->default(0);
        });
        Schema::create('roles', function ($t) {
            $t->increments('id'); $t->string('name'); $t->string('guard_name');
        });
        Schema::create('permissions', function ($t) {
            $t->increments('id'); $t->string('name'); $t->string('guard_name');
        });
        Schema::create('role_has_permissions', function ($t) {
            $t->integer('permission_id'); $t->integer('role_id');
        });

        DB::table('menus')->insert([
            ['id' => 1, 'route' => 'club-society/nominations'],
            ['id' => 2, 'route' => 'club-society/office-bearers'],
            ['id' => 3, 'route' => 'master/officer-bearers'],
        ]);
        DB::table('roles')->insert([
            ['id' => 1, 'name' => 'Super Admin', 'guard_name' => 'web'],
            ['id' => 6, 'name' => 'Officer Trainee', 'guard_name' => 'web'],
            ['id' => 31, 'name' => 'Student-OT', 'guard_name' => 'web'],
        ]);
        DB::table('permissions')->insert([
            ['id' => 10, 'name' => 'ot_club_society_nominations', 'guard_name' => 'web'],
            ['id' => 11, 'name' => 'ot_club_society_office_bearers', 'guard_name' => 'web'],
            ['id' => 12, 'name' => 'officer_bearers', 'guard_name' => 'web'],
        ]);
    }

    protected function tearDown(): void
    {
        DB::purge('ot_menu_probe');
        DB::setDefaultConnection($this->previousConnection);
        parent::tearDown();
    }

    public function test_the_ot_menus_are_hidden_from_admins_and_granted_to_both_ot_roles_once(): void
    {
        (include database_path(self::MIGRATION))->up();
        (include database_path(self::MIGRATION))->up(); // idempotent

        $this->assertSame([1 => 1, 2 => 1, 3 => 0], DB::table('menus')->pluck('exclude_from_admin', 'id')->map(fn ($v) => (int) $v)->all());
        foreach ([6 => 'Officer Trainee', 31 => 'Student-OT'] as $roleId => $name) {
            $this->assertSame(
                [10, 11],
                DB::table('role_has_permissions')->where('role_id', $roleId)->orderBy('permission_id')->pluck('permission_id')->map(fn ($v) => (int) $v)->all(),
                "each OT permission granted to {$name} exactly once, and nothing else"
            );
        }
        $this->assertSame(0, DB::table('role_has_permissions')->whereNotIn('role_id', [6, 31])->count());
    }

    public function test_rollback_restores_the_menus_and_keeps_the_grants(): void
    {
        (include database_path(self::MIGRATION))->up();
        (include database_path(self::MIGRATION))->down();

        $this->assertSame(0, (int) DB::table('menus')->where('exclude_from_admin', 1)->count());
        $this->assertSame(4, DB::table('role_has_permissions')->whereIn('role_id', [6, 31])->count());
    }

    public function test_without_either_ot_role_it_only_hides_the_menus(): void
    {
        DB::table('roles')->whereIn('name', ['Student-OT', 'Officer Trainee'])->delete();

        (include database_path(self::MIGRATION))->up();

        $this->assertSame(2, (int) DB::table('menus')->where('exclude_from_admin', 1)->count());
        $this->assertSame(0, DB::table('role_has_permissions')->count());
    }
}
