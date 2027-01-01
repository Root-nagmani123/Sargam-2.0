<?php

use App\Models\SidebarMenu\Menu;
use App\Services\SidebarMenu\MenuService;
use App\Services\SidebarMenu\SidebarNavResolver;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Setup -> FC Forms -> Peer Evaluation -> Not Submitted OTs, with its permission
 * given to Super Admin (can: has no super-admin bypass). Other roles get it on
 * /roles. Idempotent.
 */
return new class extends Migration
{
    private const ROUTE = 'admin/peer/not-submitted';
    private const PERMISSION = 'peer_not_submitted_ots';

    public function up(): void
    {
        $permission = Permission::findOrCreate(self::PERMISSION, 'web');
        Role::where('name', 'Super Admin')->where('guard_name', 'web')->first()?->givePermissionTo($permission);

        $parent = Menu::where('name', 'Peer Evaluation')->where('route', 'peer_evaluation')->first();

        if ($parent) {
            Menu::firstOrCreate(['route' => self::ROUTE], [
                'category_id' => $parent->category_id,
                'group_id' => $parent->group_id,
                'parent_id' => $parent->id,
                'name' => 'Not Submitted OTs',
                'icon' => 'assignment_late',
                'permission_name' => self::PERMISSION,
                'order' => (int) Menu::where('parent_id', $parent->id)->max('order') + 1,
                'is_active' => 1,
                'target' => '0',
            ]);
        }

        $this->flush();
    }

    public function down(): void
    {
        Menu::where('route', self::ROUTE)->delete();
        Permission::where('name', self::PERMISSION)->where('guard_name', 'web')->delete();
        $this->flush();
    }

    private function flush(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        SidebarNavResolver::clearCache();
        MenuService::clearStructureCache();
    }
};
