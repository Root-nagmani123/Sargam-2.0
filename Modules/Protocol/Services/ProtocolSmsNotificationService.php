<?php

namespace Modules\Protocol\Services;

use App\Services\Messaging\GupshupSmsService;
use Illuminate\Support\Facades\Log;
use Modules\Protocol\Entities\GuestHouseRequest;
use Modules\Protocol\Entities\ProtocolRequest;

class ProtocolSmsNotificationService
{
    public function __construct(private GupshupSmsService $sms)
    {
    }

    public function assigned(ProtocolRequest $protocolRequest): void
    {
        $protocolRequest->loadMissing(['employee', 'batch.guests']);
        $recipients = $this->recipients($protocolRequest);

        if ($protocolRequest->request_type === 'vehicle') {
            $driver = $protocolRequest->vehicleDriver;
            $template = 'protocol_vehicle_assigned';
            $details = [
                'Vehicle_Number' => $driver?->vehicle_no ?? '',
                'Driver_Name' => $driver?->driver_name ?? '',
                'Driver_Mobile' => $driver?->driver_number ?? '',
            ];
        } elseif ($protocolRequest->request_type === 'guesthouse') {
            $guestHouseRequest = $protocolRequest->requestable;
            abort_unless($guestHouseRequest instanceof GuestHouseRequest, 404, 'The guest house request details could not be found.');
            $guestHouseRequest->loadMissing(['assignedGuestHouse', 'assignedRooms']);
            $template = 'protocol_guesthouse_assigned';
            $details = [
                'Guest_House' => $guestHouseRequest->assignedGuestHouse?->building_name ?? '',
                'Room_Numbers' => $guestHouseRequest->assignedRoomLabels()->implode(', '),
            ];
        } else {
            Log::warning('Protocol SMS assignment skipped for unsupported request type.', [
                'request_number' => $protocolRequest->request_number,
                'request_type' => $protocolRequest->request_type,
            ]);

            return;
        }

        foreach ($recipients as $recipient) {
            $this->send($template, $recipient['mobile'], [
                'Recipient_Name' => $recipient['name'],
                'Request_Number' => $protocolRequest->request_number,
            ] + $details, $protocolRequest);
        }
    }

    public function rejected(ProtocolRequest $protocolRequest): void
    {
        $protocolRequest->loadMissing(['employee', 'batch.guests']);

        foreach ($this->recipients($protocolRequest) as $recipient) {
            $this->send('protocol_request_rejected', $recipient['mobile'], [
                'Recipient_Name' => $recipient['name'],
                'Request_Number' => $protocolRequest->request_number,
                'Request_Type' => $protocolRequest->typeLabel(),
            ], $protocolRequest);
        }
    }

    public function ticketsUploaded(ProtocolRequest $protocolRequest, int $ticketCount): void
    {
        $protocolRequest->loadMissing(['employee', 'batch.guests']);

        foreach ($this->recipients($protocolRequest) as $recipient) {
            $this->send('protocol_tickets_uploaded', $recipient['mobile'], [
                'Recipient_Name' => $recipient['name'],
                'Request_Number' => $protocolRequest->request_number,
                'Ticket_Count' => $ticketCount,
            ], $protocolRequest);
        }
    }

    /**
     * @return array<int, array{name: string, mobile: string}>
     */
    private function recipients(ProtocolRequest $protocolRequest): array
    {
        $recipients = [];
        $employee = $protocolRequest->employee;
        $employeeMobile = $this->validatedMobile($employee?->mobile, 'requester', $protocolRequest);
        if ($employeeMobile !== null) {
            $recipients[$employeeMobile] = [
                'name' => (string) ($employee->name ?: 'Employee'),
                'mobile' => $employeeMobile,
            ];
        }

        $mainGuest = $protocolRequest->batch?->guests->firstWhere('is_main_guest', true);
        $guestMobile = $this->validatedMobile($mainGuest?->mobile_no, 'main guest', $protocolRequest);
        if ($guestMobile !== null) {
            $recipients[$guestMobile] ??= [
                'name' => (string) ($mainGuest->guest_name ?: 'Guest'),
                'mobile' => $guestMobile,
            ];
        }

        return array_values($recipients);
    }

    private function validatedMobile(?string $mobile, string $recipientType, ProtocolRequest $protocolRequest): ?string
    {
        if (! filled($mobile)) {
            Log::warning("Protocol SMS {$recipientType} has no mobile number.", [
                'request_number' => $protocolRequest->request_number,
            ]);

            return null;
        }

        $normalizedMobile = $this->sms->normalizeSendTo($mobile);
        if (! preg_match('/^91[6-9]\d{9}$/', $normalizedMobile)) {
            Log::warning("Protocol SMS {$recipientType} has an invalid mobile number.", [
                'request_number' => $protocolRequest->request_number,
            ]);

            return null;
        }

        return $normalizedMobile;
    }

    /**
     * @param array<string, string|int> $replacements
     */
    private function send(string $template, string $mobile, array $replacements, ProtocolRequest $protocolRequest): void
    {
        if (! $this->sms->sendTemplate($template, $mobile, $replacements)) {
            Log::warning('Protocol SMS notification was not sent.', [
                'template' => $template,
                'request_number' => $protocolRequest->request_number,
            ]);
        }
    }
}
