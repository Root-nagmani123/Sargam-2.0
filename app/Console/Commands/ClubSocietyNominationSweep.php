<?php

namespace App\Console\Commands;

use App\Services\ClubSociety\NominationNotifier;
use App\Services\ClubSociety\NominationService;
use Illuminate\Console\Command;

/**
 * Club/ Society Election, Phase 1 (BR-D7): expire peer nomination requests left
 * pending when a course's nomination window closed, and remind nominees whose
 * request is still pending REMINDER_HOURS before the close. Each request is
 * reminded once.
 *
 * Scheduled every 15 minutes in App\Console\Kernel. The screens also expire
 * overdue requests before reading them, so a late scheduler never shows a stale
 * "pending"; it only delays the "expired" bells.
 */
class ClubSocietyNominationSweep extends Command
{
    protected $signature = 'club-society:nomination-sweep';

    protected $description = 'Expire pending Club/ Society nomination requests after the window closes and send the reminder before it';

    public function handle(): int
    {
        $expired = NominationService::expireDue();
        NominationNotifier::requestsExpired($expired);

        $reminded = NominationService::remindDue();
        NominationNotifier::requestsReminded($reminded);

        // Society Activities (BR-F4): join requests still pending when requests closed.
        $joins = \App\Services\ClubSociety\SocietyActivityJoinService::expireDue();

        $this->info("Expired {$expired->count()} request(s); reminded {$reminded->count()}.");
        $this->info("Declined {$joins} Society Activity join request(s) left pending at the close.");

        return self::SUCCESS;
    }
}
