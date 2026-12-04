<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * 5 TEST users in user_credentials for the "Activate your Gyan account" page:
 * erppoc.fc01 … erppoc.fc05 (user_category 'T', no mobile number).
 *
 * Run explicitly — it is deliberately NOT in DatabaseSeeder:
 *     php artisan db:seed --class=GyanTestUsersSeeder
 * On production add --force (db:seed asks for it, and it is passed on).
 *
 * Delegates to `php artisan gyan:test-users`, so both create the same rows.
 * Passwords are random and printed once; re-running resets the passwords of
 * the existing test rows. Remove with: php artisan gyan:test-users --remove
 */
class GyanTestUsersSeeder extends Seeder
{
    public function run(): void
    {
        // db:seed already demands --force in production, so pass it on.
        $this->command->call('gyan:test-users', ['--force' => true]);
    }
}
