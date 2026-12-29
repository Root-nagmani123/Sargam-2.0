<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Faculty dashboard: "My Counsellees" card reads "My Counsellees / Tutor".
 */
return new class extends Migration
{
    private const KEY = 'my_counsellees';

    private const FROM = 'My Counsellees';

    private const TO = 'My Counsellees / Tutor';

    public function up(): void
    {
        // Only the stock label: a label an admin already changed is left alone.
        DB::table('dashboard_cards')
            ->where('key', self::KEY)
            ->where('label', self::FROM)
            ->update(['label' => self::TO, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('dashboard_cards')
            ->where('key', self::KEY)
            ->where('label', self::TO)
            ->update(['label' => self::FROM, 'updated_at' => now()]);
    }
};
