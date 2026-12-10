<?php

namespace Tests\Unit;

use Modules\GuestTaClaim\Enums\ClaimStatus;
use PHPUnit\Framework\TestCase;

class GuestTaClaimRecallStatusTest extends TestCase
{
    public function test_only_unprocessed_claims_can_be_reverted(): void
    {
        $this->assertTrue(ClaimStatus::PendingCc->canBeReverted());
        $this->assertTrue(ClaimStatus::PendingAccounts->canBeReverted());
        $this->assertFalse(ClaimStatus::Draft->canBeReverted());
        $this->assertFalse(ClaimStatus::Returned->canBeReverted());
        $this->assertFalse(ClaimStatus::Paid->canBeReverted());
    }
}
