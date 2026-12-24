<?php

namespace App\Console\Commands;

use App\Services\ClubSociety\SocietyActivityAnnouncer;
use Illuminate\Console\Command;

/**
 * BRD v1.2 §15 optional digest: with club_society.activity_digest on, tells each OT once a
 * day of the Society Activities published since the last digest. Off, it does nothing
 * (each activity is announced when it is published).
 */
class ClubSocietyActivityDigest extends Command
{
    protected $signature = 'club-society:activity-digest';

    protected $description = 'Send the daily Society Activities digest bell to the OTs (when the digest is on)';

    public function handle(): int
    {
        if (! SocietyActivityAnnouncer::digestOn()) {
            $this->info('The Society Activities digest is off; activities are announced when published.');

            return self::SUCCESS;
        }

        $this->info('Sent ' . SocietyActivityAnnouncer::digest() . ' digest bell(s).');

        return self::SUCCESS;
    }
}
