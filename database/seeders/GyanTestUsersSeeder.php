<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * 5 TEST users in user_credentials for the "Activate your Gyan account" page:
 * erppoc.fc01 … erppoc.fc05 (user_category 'T', no mobile number).
 *
 * Run explicitly — it is deliberately NOT in DatabaseSeeder:
 *     php artisan db:seed --class=GyanTestUsersSeeder
 *
 * Delegates to `php artisan gyan:test-users`, so both create the same rows.
 * Passwords are random and printed once; re-running resets the passwords of
 * the existing test rows. Remove with: php artisan gyan:test-users --remove
 */
class GyanTestUsersSeeder extends Seeder
{
    public function run(): void
    {
        $this->command->call('gyan:test-users');
    }
}
