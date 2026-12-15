<?php

namespace App\Console\Commands;

use App\Services\Gyan\GyanActivationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Adds (or removes) 5 TEST rows in user_credentials for exercising the
 * "Activate your Gyan account" page: erppoc.fc01 … erppoc.fc05.
 *
 * user_category 'T' — no other code reads it, so the rows stay out of student
 * lists, notices, notifications and mess bills. Passwords are random, printed
 * once, and only their bcrypt hash is written. Mobile numbers are left empty
 * so no OTP/SMS can ever reach a real phone.
 */
class GyanTestUsersCommand extends Command
{
    protected $signature = 'gyan:test-users
                            {--from=1 : First number to create, e.g. 6 creates erppoc.fc06-fc10}
                            {--remove : Delete ALL erppoc.fc test rows (and their AD accounts, with safeguards)}
                            {--force : Allow running when APP_ENV=production}';

    protected $description = 'Create or remove 5 test users (erppoc.fc01-05, or from --from) for Gyan activation testing';

    private const PREFIX = 'erppoc.fc';
    private const CATEGORY = 'T';
    private const COUNT = 5;

    public function handle(GyanActivationService $service): int
    {
        if (app()->environment('production') && ! $this->option('force')) {
            $this->error('APP_ENV is production. Re-run with --force if you really mean it.');

            return self::FAILURE;
        }

        if ($this->option('remove')) {
            return $this->remove($service);
        }

        $from = filter_var($this->option('from'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 95]]);
        if ($from === false) {
            $this->error('--from must be a whole number from 1 to 95.');

            return self::FAILURE;
        }

        return $this->create($from);
    }

    private function create(int $from): int
    {
        $now = now();
        $rows = [];

        for ($i = $from; $i < $from + self::COUNT; $i++) {
            $username = self::PREFIX.str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            // Meets the FC rule (8+, upper, lower, digit, special) and AD complexity.
            $password = 'Gy@'.Str::random(5).random_int(10, 99).'x';
            $hash = Hash::make($password);

            $existing = DB::table('user_credentials')->where('user_name', $username)->first();
            if ($existing && $existing->user_category !== self::CATEGORY) {
                $this->error("{$username} already exists and is NOT a test row (category {$existing->user_category}). Skipped.");

                continue;
            }

            if ($existing) {
                DB::table('user_credentials')->where('pk', $existing->pk)
                    ->update(['jbp_password' => $hash, 'updated_date' => $now]);
                $state = 'existed — password reset';
            } else {
                DB::table('user_credentials')->insert([
                    'user_name' => $username,
                    'first_name' => 'Gyan',
                    'last_name' => 'Test'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                    'jbp_password' => $hash,
                    'email_id' => $username.'@example.invalid',
                    'mobile_no' => null,
                    'alternate_mailid' => null,
                    'reg_date' => $now,
                    'jbp_enabled' => 1,
                    'login_status' => 1,
                    'schemaid' => 1,
                    'user_id' => 0,
                    'last_login' => $now,
                    'security_question' => 'Gyan activation test row',
                    'security_answer' => 'n/a',
                    'entity_id' => 5,
                    'image_path' => null,
                    'user_category' => self::CATEGORY,
                    'Active_inactive' => 1,
                    'remember_token' => null,
                    'updated_date' => $now,
                ]);
                $state = 'created';
            }

            $rows[] = [$username, $password, $username.'@example.invalid', $state];
        }

        $this->table(['Username', 'Password (shown once)', 'Email', 'State'], $rows);
        $this->warn('Note these passwords now; only their hash is stored. To test, set in .env:');
        $this->line('  GYAN_ACTIVATION_CATEGORIES=S,T');
        $this->line('  GYAN_ACTIVATION_ONLY_PREFIX='.self::PREFIX);

        return self::SUCCESS;
    }

    private function remove(GyanActivationService $service): int
    {
        $users = DB::table('user_credentials')
            ->where('user_name', 'like', self::PREFIX.'%')
            ->where('user_category', self::CATEGORY)
            ->get();

        if ($users->isEmpty()) {
            $this->info('No test rows found.');

            return self::SUCCESS;
        }

        foreach ($users as $user) {
            $sync = DB::table('ldap_user_sync')->where('user_credentials_pk', $user->pk)->first();

            if ($sync && ($reason = $service->removeTestDirectoryAccount($sync))) {
                $this->error("{$user->user_name}: AD account NOT deleted — {$reason}. ERP row kept.");

                continue;
            }

            DB::table('ldap_user_sync')->where('user_credentials_pk', $user->pk)->delete();
            DB::table('user_credentials')->where('pk', $user->pk)->delete();
            $this->info("{$user->user_name}: removed".($sync && $sync->ldap_dn ? " (AD: {$sync->ldap_dn})" : ''));
        }

        return self::SUCCESS;
    }
}
