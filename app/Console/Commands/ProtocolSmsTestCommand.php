<?php

namespace App\Console\Commands;

use App\Services\Messaging\GupshupSmsService;
use Illuminate\Console\Command;

class ProtocolSmsTestCommand extends Command
{
    protected $signature = 'protocol:sms-test
        {--to= : Mobile number to receive all three protocol SMS templates}';

    protected $description = 'Send the three protocol SMS templates to a test mobile number';

    public function handle(GupshupSmsService $sms): int
    {
        $to = trim((string) $this->option('to'));
        if ($to === '') {
            $this->error('Provide --to=10digit mobile');

            return self::FAILURE;
        }

        $to = $sms->normalizeSendTo($to);
        if (strlen($to) !== 12 || ! str_starts_with($to, '91')) {
            $this->error('Provide a valid Indian mobile number (10 digits or 91XXXXXXXXXX).');

            return self::FAILURE;
        }

        config(['gupshup.driver' => 'gupshup']);
        if (! $sms->isConfigured()) {
            $this->error('Gupshup is not configured. Set its credentials in .env before sending.');

            return self::FAILURE;
        }

        $testCases = [
            'protocol_vehicle_assigned' => [
                'Recipient_Name' => 'Protocol Test',
                'Request_Number' => 'TEST-001',
                'Vehicle' => 'Test Vehicle',
                'Driver' => 'Test Driver',
                'Driver_Mobile' => '9999999999',
            ],
            'protocol_request_rejected' => [
                'Recipient_Name' => 'Protocol Test',
                'Request_Number' => 'TEST-001',
            ],
            'protocol_tickets_uploaded' => [
                'Recipient_Name' => 'Protocol Test',
                'File_Count' => 1,
                'Request_Number' => 'TEST-001',
            ],
        ];

        $failed = false;
        foreach ($testCases as $template => $replacements) {
            if ($sms->sendTemplate($template, $to, $replacements)) {
                $this->info("Sent {$template} to {$to}.");
            } else {
                $this->error("Failed to send {$template}; check laravel.log.");
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
