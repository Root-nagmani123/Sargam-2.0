<?php

namespace Tests\Feature;

use App\Services\Messaging\GupshupSmsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Protocol\Services\ProtocolSmsNotificationService;
use Tests\Feature\Concerns\SeedsProtocolRequests;
use Tests\TestCase;

class ProtocolSmsNotificationTest extends TestCase
{
    use DatabaseTransactions {
        beginDatabaseTransaction as startDatabaseTransaction;
    }
    use SeedsProtocolRequests;

    public function beginDatabaseTransaction()
    {
        $this->skipUnlessProtocolDatabase();
        $this->startDatabaseTransaction();
    }

    public function test_sms_failure_for_one_recipient_does_not_block_the_other_recipient(): void
    {
        if (! Schema::hasColumn('employee_master', 'mobile')) {
            $this->markTestSkipped('employee_master has no mobile column');
        }

        $owner = $this->employeeLogin();
        $protocolRequest = $this->seedRequest($owner);
        $protocolRequest->batch->guests()->update(['is_main_guest' => false]);
        $protocolRequest->batch->guests()->create([
            'guest_name' => 'Main Guest',
            'sex' => 'Male',
            'mobile_no' => '9876543210',
            'is_main_guest' => true,
            'sort_order' => 1,
        ]);
        $requester = DB::table('employee_master')
            ->where('pk', $protocolRequest->employee_id)
            ->first(['first_name', 'last_name']);
        $requesterName = trim($requester->first_name.' '.$requester->last_name);
        DB::table('employee_master')
            ->where('pk', $protocolRequest->employee_id)
            ->update(['mobile' => '9876543211']);

        $sms = \Mockery::mock(GupshupSmsService::class);
        $sms->shouldReceive('sendTemplate')
            ->once()
            ->with('protocol_request_rejected', '9876543210', \Mockery::on(function (array $replacements) use ($protocolRequest) {
                return $replacements['Recipient_Name'] === 'Main Guest'
                    && $replacements['Request_Number'] === $protocolRequest->request_number
                    && ! array_key_exists('Purpose', $replacements);
            }))
            ->andThrow(new \RuntimeException('Gupshup temporarily unavailable'));
        $sms->shouldReceive('sendTemplate')
            ->once()
            ->with('protocol_request_rejected', '9876543211', \Mockery::on(function (array $replacements) use ($requesterName) {
                return $replacements['Recipient_Name'] === $requesterName;
            }))
            ->andReturnTrue();

        (new ProtocolSmsNotificationService($sms))->requestRejected($protocolRequest);
    }

    public function test_same_main_guest_and_requester_mobile_receives_only_one_sms(): void
    {
        if (! Schema::hasColumn('employee_master', 'mobile')) {
            $this->markTestSkipped('employee_master has no mobile column');
        }

        $owner = $this->employeeLogin();
        $protocolRequest = $this->seedRequest($owner);
        DB::table('employee_master')
            ->where('pk', $protocolRequest->employee_id)
            ->update(['mobile' => '9876543210']);

        $sms = \Mockery::mock(GupshupSmsService::class);
        $sms->shouldReceive('sendTemplate')
            ->once()
            ->with('protocol_request_rejected', '9876543210', \Mockery::on(function (array $replacements) use ($protocolRequest) {
                return $replacements['Recipient_Name'] === 'Seeded Guest'
                    && $replacements['Request_Number'] === $protocolRequest->request_number;
            }))
            ->andReturnTrue();

        (new ProtocolSmsNotificationService($sms))->requestRejected($protocolRequest);
    }

    public function test_sms_is_skipped_when_both_recipient_numbers_are_not_exactly_ten_digits(): void
    {
        if (! Schema::hasColumn('employee_master', 'mobile')) {
            $this->markTestSkipped('employee_master has no mobile column');
        }

        $owner = $this->employeeLogin();
        $protocolRequest = $this->seedRequest($owner);
        $protocolRequest->batch->guests()->update(['mobile_no' => '987654321']);
        DB::table('employee_master')
            ->where('pk', $protocolRequest->employee_id)
            ->update(['mobile' => '919876543210']);

        $sms = \Mockery::mock(GupshupSmsService::class);
        $sms->shouldNotReceive('sendTemplate');

        (new ProtocolSmsNotificationService($sms))->ticketsUploaded($protocolRequest, 2);
    }
}
