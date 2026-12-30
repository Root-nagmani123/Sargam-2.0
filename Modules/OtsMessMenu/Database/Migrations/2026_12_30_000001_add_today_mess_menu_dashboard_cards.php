<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rows for the two dashboard cards that open today's mess menu. The links are in
 * UserController::dashboardCardDefinitions(), by the same keys. No role is given a card here:
 * assign each one together with the permission its page needs.
 */
return new class extends Migration
{
    private const CARDS = [
        // mess-menu.view_daily_menus, students only
        'today_mess_menu' => 'Today Mess Menu',
        // mess-menu.view_all_daily_menus
        'today_mess_menus' => 'Today Mess Menu - All Courses',
    ];

    public function up(): void
    {
        foreach (self::CARDS as $key => $label) {
            // A card already added by an admin keeps its label, icon and order
            if (DB::table('dashboard_cards')->where('key', $key)->exists()) {
                continue;
            }
            DB::table('dashboard_cards')->insert([
                'key' => $key,
                'label' => $label,
                'icon' => 'restaurant_menu',
                'color_class' => 'stat-icon-green',
                'sort_order' => (int) DB::table('dashboard_cards')->max('sort_order') + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** A no-op: a row may have been added by an admin before this ran, and deleting it would lose their setup. */
    public function down(): void
    {
        //
    }
};
