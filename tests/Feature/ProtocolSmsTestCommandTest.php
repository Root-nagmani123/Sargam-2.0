<?php

namespace Tests\Feature;

use App\Services\Messaging\GupshupSmsService;
use Tests\TestCase;

class ProtocolSmsTestCommandTest extends TestCase
{
    public function test_it_sends_all_protocol_templates_to_the_requested_number(): void
    {
        $sms = \Mockery::mock(GupshupSmsService::class)->makePartial();
        $sms->shouldReceive('isConfigured')->once()->andReturnTrue();
        $sms->shouldReceive('sendTemplate')
            ->once()
            ->with('protocol_vehicle_assigned', '918057601819', \Mockery::on(function (array $replacements): bool {
                return $replacements['Recipient_Name'] === 'Protocol Test'
                    && $replacements['Request_Number'] === 'TEST-001'
                    && $replacements['Vehicle'] === 'Test Vehicle'
                    && $replacements['Driver'] === 'Test Driver'
                    && $replacements['Driver_Mobile'] === '9999999999';
            }))
            ->andReturnTrue();
        $sms->shouldReceive('sendTemplate')
            ->once()
            ->with('protocol_request_rejected', '918057601819', \Mockery::on(function (array $replacements): bool {
                return $replacements['Recipient_Name'] === 'Protocol Test'
                    && $replacements['Request_Number'] === 'TEST-001'
                    && ! array_key_exists('Purpose', $replacements);
            }))
            ->andReturnTrue();
        $sms->shouldReceive('sendTemplate')
            ->once()
            ->with('protocol_tickets_uploaded', '918057601819', \Mockery::on(function (array $replacements): bool {
                return $replacements['Recipient_Name'] === 'Protocol Test'
                    && $replacements['File_Count'] === 1
                    && $replacements['Request_Number'] === 'TEST-001';
            }))
            ->andReturnTrue();
        $this->app->instance(GupshupSmsService::class, $sms);

        $this->artisan('protocol:sms-test', ['--to' => '8057601819'])
            ->assertExitCode(0);
    }

    public function test_it_rejects_an_invalid_number_without_sending(): void
    {
        $sms = \Mockery::mock(GupshupSmsService::class)->makePartial();
        $sms->shouldNotReceive('isConfigured');
        $sms->shouldNotReceive('sendTemplate');
        $this->app->instance(GupshupSmsService::class, $sms);

        $this->artisan('protocol:sms-test', ['--to' => '123'])
            ->assertExitCode(1);
    }
}
