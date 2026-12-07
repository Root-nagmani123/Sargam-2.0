<?php

namespace App\Console\Commands;

use App\Services\Gyan\GyanPasswordVault;
use Illuminate\Console\Command;

class GyanKeyCommand extends Command
{
    protected $signature = 'gyan:key';

    protected $description = 'Print a new GYAN_PASSWORD_KEY for encrypting stored Gyan activation passwords';

    public function handle(): int
    {
        $this->line('Add this line to .env (keep it secret; changing it makes stored passwords unreadable):');
        $this->newLine();
        $this->line('GYAN_PASSWORD_KEY='.GyanPasswordVault::generateKey());

        return self::SUCCESS;
    }
}
