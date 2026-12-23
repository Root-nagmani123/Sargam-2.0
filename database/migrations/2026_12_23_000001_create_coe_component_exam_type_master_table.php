<?php

use App\Services\SidebarMenu\MenuService;
use App\Services\SidebarMenu\SidebarNavResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Component Exam Type Master (2026-12-23). The Exam Type of a drive's component no longer depends
 * on its Exam Mode and comes from this master: MCQs, Descriptive, Presentation, Group
 * work/exercise, MCQs and Descriptive.
 *
 * 1. Table `coe_component_exam_type_master` with the five types (active).
 * 2. Components holding an old type are converted (decided): Online / Offline Objective → MCQs,
 *    Online / Offline Descriptive → Descriptive. Their Exam Mode is already stored on its own.
 * 3. Menu "Component Exam Type Master" under COE › Master Data (admin/coe/component-exam-type),
 *    permission `coe_component_exam_type_master`, given to no role (as the other masters).
 *
 * Idempotent. down() drops the menu, the permission and the table; the converted types are
 * put back only as far as the Exam Mode tells them apart (Online / Offline + MCQs / Descriptive).
 */
return new class extends Migration
{
    private const TABLE = 'coe_component_exam_type_master';

    private const ROUTE = 'admin/coe/component-exam-type';

    private const PERMISSION = 'coe_component_exam_type_master';

    private const TYPES = ['MCQs', 'Descriptive', 'Presentation', 'Group work/exercise', 'MCQs and Descriptive'];

    private const OLD_TYPES = [
        'Online Objective'    => 'MCQs',
        'Offline Objective'   => 'MCQs',
        'Online Descriptive'  => 'Descriptive',
        'Offline Descriptive' => 'Descriptive',
    ];

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            Schema::create(self::TABLE, function (Blueprint $table) {
                $table->increments('pk');
                $table->string('exam_type_name', 100)->unique();
                $table->tinyInteger('active_inactive')->default(1);
                $table->dateTime('created_date')->nullable();
                $table->dateTime('modified_date')->nullable();
            });
        }

        $now = now();
        foreach (self::TYPES as $name) {
            if (! DB::table(self::TABLE)->where('exam_type_name', $name)->exists()) {
                DB::table(self::TABLE)->insert([
                    'exam_type_name' => $name, 'active_inactive' => 1, 'created_date' => $now, 'modified_date' => $now,
                ]);
            }
        }

        foreach (self::OLD_TYPES as $old => $new) {
            DB::table('examination_drive_component_maps')->where('exam_type', $old)->update(['exam_type' => $new]);
        }

        $this->addMenu($now);
        $this->clearCaches();
    }

    public function down(): void
    {
        DB::table('menus')->where('route', self::ROUTE)->delete();
        $ids = DB::table('permissions')->where('name', self::PERMISSION)->where('guard_name', 'web')->pluck('id');
        if ($ids->isNotEmpty()) {
            DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }

        foreach (['Online', 'Offline'] as $mode) {
            foreach (['MCQs' => 'Objective', 'Descriptive' => 'Descriptive'] as $new => $old) {
                DB::table('examination_drive_component_maps')->where('exam_mode', $mode)->where('exam_type', $new)
                    ->update(['exam_type' => "{$mode} {$old}"]);
            }
        }

        Schema::dropIfExists(self::TABLE);
        $this->clearCaches();
    }

    /** Under COE › Master Data, right after Examination Type Master. */
    private function addMenu($now): void
    {
        Permission::firstOrCreate(['name' => self::PERMISSION, 'guard_name' => 'web']);

        if (DB::table('menus')->where('route', self::ROUTE)->whereNull('deleted_at')->exists()) {
            return;
        }
        $sibling = DB::table('menus')->where('route', 'admin/coe/examination-type')->whereNull('deleted_at')->first();
        if (! $sibling) {
            // No COE Master Data menu on this database: the screen works by its URL.
            return;
        }

        DB::transaction(function () use ($sibling, $now) {
            // Make room right after Examination Type Master.
            DB::table('menus')->where('parent_id', $sibling->parent_id)->where('order', '>', $sibling->order)
                ->increment('order');
            DB::table('menus')->insert([
                'category_id' => $sibling->category_id,
                'group_id' => $sibling->group_id,
                'parent_id' => $sibling->parent_id,
                'name' => 'Component Exam Type Master',
                'route' => self::ROUTE,
                'icon' => 'quiz',
                'permission_name' => self::PERMISSION,
                'order' => (int) $sibling->order + 1,
                'is_active' => 1,
                'is_container' => 0,
                'target' => '0',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }

    private function clearCaches(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        SidebarNavResolver::clearCache();
        MenuService::clearStructureCache();
    }
};
