
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = [
            'protocol.my_requests',
            'protocol.protocol_requests',
            'protocol.driver_master',
            'protocol.recommended_booking',
            'protocol.vehicle_master',
            'protocol.permissions',
        ];

        $guardName = 'web';

        foreach ($permissions as $permission) {

            $exists = DB::table('permissions')
                ->where('name', $permission)
                ->where('guard_name', $guardName)
                ->exists();

            if (!$exists) {
                DB::table('permissions')->insert([
                    'name' => $permission,
                    'guard_name' => $guardName,
                    'created_at' => Carbon::now(),
                    'updated_at' => Carbon::now(),
                ]);
            }
        }

        
    }

    public function down(): void
    {
        // Intentionally left empty.
        // Avoid deleting permissions that existed before this migration.
    }
};
