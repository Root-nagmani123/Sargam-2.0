<?php

use App\Services\SidebarMenu\MenuService;
use App\Services\SidebarMenu\SidebarNavResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Athletics Meet, second Figma pass: Medal Master (a medal's marks fill a result
 * line's points), Cross Country → Records Entry, and the report screens
 * (Nomination for Individual Event, Fastest Participant, Course wise Medal,
 * House wise Champion). Menus are added into the existing "Athletics Meet"
 * group, each leaf with its own permission. Idempotent.
 */
return new class extends Migration
{
    private const GROUP = 'Athletics Meet';

    /** parent name (null = top level) => [[name, route, icon, permission], ...] */
    private function leaves(): array
    {
        return [
            'Athletics Master' => [
                ['Medal Master', 'admin/athletics/medals', 'military_tech', 'athletics_medal_master', 4],
            ],
            'Cross Country' => [
                ['Records Entry', 'admin/athletics/cross-country', 'directions_run', 'athletics_cross_country', 1],
            ],
            'Reports' => [
                ['Nomination for Individual Event', 'admin/athletics/reports/individual-nominations', 'assignment_ind', 'athletics_nomination_report', 2],
                ['Fastest Participant', 'admin/athletics/reports/fastest-participant', 'timer', 'athletics_fastest_participant', 3],
                ['Course wise Medal', 'admin/athletics/reports/course-medals', 'workspace_premium', 'athletics_course_medal', 4],
                ['House wise Champion', 'admin/athletics/reports/house-champion', 'emoji_events', 'athletics_house_champion', 5],
            ],
        ];
    }

    public function up(): void
    {
        if (! Schema::hasTable('athletics_medals')) {
            Schema::create('athletics_medals', function (Blueprint $table) {
                $table->id();
                $table->string('name', 50);
                $table->unsignedSmallInteger('marks');
                $table->tinyInteger('status')->default(1);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('athletics_results', 'medal_id')) {
            Schema::table('athletics_results', function (Blueprint $table) {
                $table->foreignId('medal_id')->nullable()->after('house_id')
                    ->constrained('athletics_medals')->nullOnDelete();
            });
        }

        $this->menus();
    }

    private function menus(): void
    {
        $category = DB::table('sidebar_categories')->where('slug', 'setup')->whereNull('deleted_at')->first();
        $groupId = $category ? DB::table('menu_groups')
            ->where('category_id', $category->id)->where('name', self::GROUP)->whereNull('deleted_at')
            ->value('id') : null;
        if (! $groupId) {
            return; // the first Athletics menu migration never ran here
        }

        foreach ($this->leaves() as $parentName => $leaves) {
            $parentId = DB::table('menus')->where('group_id', $groupId)->whereNull('route')->where('name', $parentName)->value('id');

            if (! $parentId) {
                // Cross Country sits after Result Entry, before Reports.
                $reportsOrder = (int) DB::table('menus')->where('group_id', $groupId)->whereNull('parent_id')->where('name', 'Reports')->value('order');
                DB::table('menus')->where('group_id', $groupId)->whereNull('parent_id')->where('order', '>=', max($reportsOrder, 1))->increment('order');
                $parentId = $this->insertMenu($category->id, $groupId, null, $parentName, null, 'directions_run', null, max($reportsOrder, 1));
            }

            foreach ($leaves as [$name, $route, $icon, $permission, $order]) {
                if (! DB::table('permissions')->where('name', $permission)->where('guard_name', 'web')->exists()) {
                    DB::table('permissions')->insert([
                        'name' => $permission, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                if (! DB::table('menus')->where('group_id', $groupId)->where('route', $route)->exists()) {
                    $this->insertMenu($category->id, $groupId, (int) $parentId, $name, $route, $icon, $permission, $order);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        SidebarNavResolver::clearCache();
        MenuService::clearStructureCache();
    }

    private function insertMenu(int $categoryId, int $groupId, ?int $parentId, string $name, ?string $route, string $icon, ?string $permission, int $order): int
    {
        return (int) DB::table('menus')->insertGetId([
            'category_id' => $categoryId,
            'group_id' => $groupId,
            'parent_id' => $parentId,
            'name' => $name,
            'route' => $route,
            'icon' => $icon,
            'permission_name' => $permission,
            'order' => $order,
            'is_active' => 1,
            'target' => '0',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Menus stay (forward-fix only, as the first Athletics menu migration); the schema goes. */
    public function down(): void
    {
        if (Schema::hasColumn('athletics_results', 'medal_id')) {
            Schema::table('athletics_results', function (Blueprint $table) {
                $table->dropConstrainedForeignId('medal_id');
            });
        }
        Schema::dropIfExists('athletics_medals');
    }
};
