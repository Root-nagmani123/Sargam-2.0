<?php

namespace Modules\Protocol\Services;

use App\Services\Messaging\GupshupSmsService;
use Illuminate\Support\Facades\Log;
use Modules\Protocol\Entities\ProtocolRequest;
use Throwable;

class ProtocolSmsNotificationService
{
    public function __construct(private GupshupSmsService $sms) {}

    public function vehicleAssigned(ProtocolRequest $protocolRequest): void
    {
        $this->withoutBlockingRequest($protocolRequest, 'protocol_vehicle_assigned', function () use ($protocolRequest): void {
            $assignment = $protocolRequest->vehicleDriver;
            if ($assignment === null) {
                return;
            }

            $driverNumber = trim((string) $assignment->driver_number);
            if ($driverNumber === '' || strtoupper($driverNumber) === 'NA') {
                return;
            }

            $this->notifyRecipients($protocolRequest, 'protocol_vehicle_assigned', [
                'Request_Number' => $protocolRequest->request_number,
                // Number first: the template cuts this field at 40 characters
                'Vehicle' => trim($assignment->vehicle_no.($assignment->vehicle_name === 'NA' ? '' : ' '.$assignment->vehicle_name)),
                'Driver' => $assignment->driver_name,
                'Driver_Mobile' => $driverNumber,
            ]);
        });
    }

    public function requestRejected(ProtocolRequest $protocolRequest): void
    {
        $this->withoutBlockingRequest($protocolRequest, 'protocol_request_rejected', function () use ($protocolRequest): void {
            $this->notifyRecipients($protocolRequest, 'protocol_request_rejected', [
                'Request_Number' => $protocolRequest->request_number,
            ]);
        });
    }

    public function ticketsUploaded(ProtocolRequest $protocolRequest, int $fileCount): void
    {
        $this->withoutBlockingRequest($protocolRequest, 'protocol_tickets_uploaded', function () use ($protocolRequest, $fileCount): void {
            $this->notifyRecipients($protocolRequest, 'protocol_tickets_uploaded', [
                'File_Count' => $fileCount,
                'Request_Number' => $protocolRequest->request_number,
            ]);
        });
    }

    /**
     * @param  array<string, string|int>  $replacements
     */
    private function notifyRecipients(ProtocolRequest $protocolRequest, string $template, array $replacements): void
    {
        $protocolRequest->loadMissing(['batch.guests', 'employee']);

        $recipients = [];
        $mainGuest = $protocolRequest->batch?->guests->firstWhere('is_main_guest', true);
        if ($mainGuest !== null) {
            $recipients[] = [
                'name' => trim((string) $mainGuest->guest_name) ?: 'Guest',
                'mobile' => $mainGuest->mobile_no,
            ];
        }

        if ($protocolRequest->employee !== null) {
            $recipients[] = [
                'name' => trim((string) $protocolRequest->employee->name) ?: 'Requester',
                'mobile' => $protocolRequest->employee->mobile,
            ];
        }

        $sentTo = [];
        foreach ($recipients as $recipient) {
            $mobile = trim((string) $recipient['mobile']);
            if (! preg_match('/^\d{10}$/', $mobile) || isset($sentTo[$mobile])) {
                continue;
            }

            $sentTo[$mobile] = true;
            try {
                $this->sms->sendTemplate($template, $mobile, ['Recipient_Name' => $recipient['name']] + $replacements);
            } catch (Throwable $exception) {
                $this->logFailure($protocolRequest, $template, $exception);
            }
        }
    }

    private function withoutBlockingRequest(ProtocolRequest $protocolRequest, string $template, callable $send): void
    {
        try {
            $send();
        } catch (Throwable $exception) {
            $this->logFailure($protocolRequest, $template, $exception);
        }
    }

    private function logFailure(ProtocolRequest $protocolRequest, string $template, Throwable $exception): void
    {
        Log::warning('Protocol SMS notification failed; continuing without blocking the request.', [
            'protocol_request_id' => $protocolRequest->getKey(),
            'template' => $template,
            'exception' => get_class($exception),
        ]);
    }
}
