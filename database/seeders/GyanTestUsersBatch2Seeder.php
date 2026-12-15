<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * 5 MORE test users for the "Activate your Gyan account" page:
 * erppoc.fc06 … erppoc.fc10 (user_category 'T', no mobile number).
 *
 * Run explicitly — it is deliberately NOT in DatabaseSeeder:
 *     php artisan db:seed --class=GyanTestUsersBatch2Seeder
 * On production add --force (db:seed asks for it, and it is passed on).
 *
 * Same as: php artisan gyan:test-users --from=6
 * Passwords are random and printed once; re-running resets them.
 * Remove all test users (fc01-fc10) with: php artisan gyan:test-users --remove
 */
class GyanTestUsersBatch2Seeder extends Seeder
{
    public function run(): void
    {
        // db:seed already demands --force in production, so pass it on.
        $this->command->call('gyan:test-users', ['--from' => 6, '--force' => true]);
    }
}
