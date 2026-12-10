<?php

namespace App\Console\Commands;

use App\Services\Gyan\GyanPasswordVault;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Decrypts and prints the stored Gyan activation password for ONE user.
 *
 * Server-side only (needs GYAN_PASSWORD_KEY), asks for confirmation, and every
 * use is logged (who ran it, for which user, when) — the password itself is
 * never logged.
 */
class GyanShowPasswordCommand extends Command
{
    protected $signature = 'gyan:show-password
                            {username : ERP username (user_credentials.user_name)}
                            {--yes : Skip the confirmation prompt}';

    protected $description = 'Show the stored (encrypted) Gyan activation password of one user — access is logged';

    public function handle(GyanPasswordVault $vault): int
    {
        $username = strtolower(trim((string) $this->argument('username')));
        $osUser = get_current_user() ?: 'unknown';

        if (! $vault->isConfigured()) {
            $this->error('GYAN_PASSWORD_KEY is missing or invalid; stored passwords cannot be read.');

            return self::FAILURE;
        }

        $row = DB::table('ldap_user_sync')->where('user_name', $username)->first();
        if (! $row || empty($row->password_enc)) {
            $this->error("No stored password for '{$username}'.");

            return self::FAILURE;
        }

        if (! $this->option('yes')
            && ! $this->confirm("Display the stored password for '{$username}'? This access is logged.", false)) {
            $this->line('Cancelled.');

            return self::SUCCESS;
        }

        try {
            $password = $vault->decrypt($row->password_enc);
        } catch (Throwable) {
            Log::warning('Gyan password view failed (cannot decrypt)', ['username' => $username, 'by' => $osUser]);
            $this->error('Cannot decrypt — the stored value was encrypted with a different GYAN_PASSWORD_KEY.');

            return self::FAILURE;
        }

        Log::notice('Gyan password viewed', ['username' => $username, 'by' => $osUser, 'at' => now()->toIso8601String()]);

        $this->table(['Username', 'Password', 'Status', 'Stored at'], [[
            $username, $password, $row->status, $row->password_stored_at,
        ]]);

        return self::SUCCESS;
    }
}
