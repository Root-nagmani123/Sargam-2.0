<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ROUTE = 'admin/student-master-sync';

    /**
     * Sidebar entry "Sync Student Master" under Database Tools, next to
     * "Data Migration Students".
     *
     * It reuses the data_migration_students permission on purpose: the page completes what
     * that migration leaves empty, so exactly the people who can migrate trainees can sync
     * them, and no role needs a new grant.
     */
    public function up(): void
    {
        if (DB::table('menus')->where('route', self::ROUTE)->exists()) {
            return;
        }

        $sibling = DB::table('menus')
            ->where('route', 'admin/migrate-students')
            ->first(['parent_id', 'group_id', 'category_id', 'order']);

        if (! $sibling) {
            return;
        }

        $now = now();

        DB::table('menus')->insert([
            'category_id' => $sibling->category_id,
            'group_id' => $sibling->group_id,
            'parent_id' => $sibling->parent_id,
            'name' => 'Sync Student Master',
            'route' => self::ROUTE,
            'icon' => 'sync',
            'permission_name' => 'data_migration_students',
            'order' => (int) DB::table('menus')->where('parent_id', $sibling->parent_id)->max('order') + 1,
            'is_active' => 1,
            'target' => '0',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('menus')->where('route', self::ROUTE)->delete();
    }
};
