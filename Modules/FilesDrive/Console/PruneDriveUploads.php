<?php

namespace Modules\FilesDrive\Console;

use Illuminate\Console\Command;
use Modules\FilesDrive\Services\DriveFileUploadService;

class PruneDriveUploads extends Command
{
    protected $signature = 'filesdrive:prune-uploads';

    protected $description = 'Delete FilesDrive uploads abandoned for 24 hours, with their temporary files';

    public function handle(DriveFileUploadService $uploads): int
    {
        $sessions = 0;
        // Removed in batches until none are left
        while (($removed = $uploads->pruneExpiredUploads()) > 0) {
            $sessions += $removed;
        }

        $this->info($sessions.' expired upload(s) and '.$uploads->pruneStaleAssemblyFiles().' stale temporary file(s) deleted.');

        return self::SUCCESS;
    }
}
