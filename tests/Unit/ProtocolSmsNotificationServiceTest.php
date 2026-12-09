<?php

namespace Tests\Unit;

use App\Models\EmployeeMaster;
use App\Models\BuildingMaster;
use App\Services\Messaging\GupshupSmsService;
use Modules\Protocol\Entities\GuestHouseRequest;
use Modules\Protocol\Entities\ProtocolRequest;
use Modules\Protocol\Entities\ProtocolRequestBatch;
use Modules\Protocol\Entities\ProtocolRequestDriver;
use Modules\Protocol\Entities\ProtocolRequestGuest;
use Modules\Protocol\Services\ProtocolSmsNotificationService;
use Tests\TestCase;

class ProtocolSmsNotificationServiceTest extends TestCase
{
    public function test_notifications_use_the_event_templates_for_requester_and_only_the_main_guest(): void
    {
        $sent = [];
        $sms = \Mockery::mock(GupshupSmsService::class)->makePartial();
        $sms->shouldReceive('sendTemplate')
            ->times(8)
            ->withArgs(function ($template, $mobile, $replacements) use (&$sent) {
                $sent[] = [$template, $mobile, $replacements];

                return true;
            })
            ->andReturn(true);

        $request = new ProtocolRequest([
            'request_number' => 'PR-1001',
            'request_type' => 'ticket',
        ]);
        $request->setRelation('employee', new EmployeeMaster([
            'first_name' => 'Requesting',
            'last_name' => 'Employee',
            'mobile' => '9000000001',
        ]));
        $batch = new ProtocolRequestBatch();
        $batch->setRelation('guests', collect([
            new ProtocolRequestGuest([
                'guest_name' => 'Main Guest',
                'mobile_no' => '9000000002',
                'is_main_guest' => true,
            ]),
            new ProtocolRequestGuest([
                'guest_name' => 'Other Guest',
                'mobile_no' => '9000000003',
                'is_main_guest' => false,
            ]),
        ]));
        $request->setRelation('batch', $batch);

        $notifications = new ProtocolSmsNotificationService($sms);
        $notifications->rejected($request);
        $notifications->ticketsUploaded($request, 2);

        $request->request_type = 'vehicle';
        $request->setRelation('vehicleDriver', new ProtocolRequestDriver([
            'vehicle_no' => 'UK-07-AB-1234',
            'driver_name' => 'Test Driver',
            'driver_number' => '9000000004',
        ]));
        $notifications->assigned($request);

        $guestHouseRequest = new GuestHouseRequest();
        $guestHouseRequest->setRelation('assignedGuestHouse', new BuildingMaster(['building_name' => 'Test Guest House']));
        $guestHouseRequest->setRelation('assignedRooms', collect());
        $request->request_type = 'guesthouse';
        $request->setRelation('requestable', $guestHouseRequest);
        $notifications->assigned($request);

        $this->assertSame([
            'protocol_request_rejected',
            'protocol_request_rejected',
            'protocol_tickets_uploaded',
            'protocol_tickets_uploaded',
            'protocol_vehicle_assigned',
            'protocol_vehicle_assigned',
            'protocol_guesthouse_assigned',
            'protocol_guesthouse_assigned',
        ], array_column($sent, 0));
        $this->assertSame(
            ['919000000001', '919000000002', '919000000001', '919000000002', '919000000001', '919000000002', '919000000001', '919000000002'],
            array_column($sent, 1)
        );
        $this->assertSame('UK-07-AB-1234', $sent[4][2]['Vehicle_Number']);
        $this->assertSame(2, $sent[2][2]['Ticket_Count']);
        $this->assertSame('Test Guest House', $sent[6][2]['Guest_House']);
        $this->assertNotContains('919000000003', array_column($sent, 1));
    }

    public function test_invalid_employee_mobile_is_not_sent_to_but_valid_main_guest_is(): void
    {
        $sent = [];
        $sms = \Mockery::mock(GupshupSmsService::class)->makePartial();
        $sms->shouldReceive('sendTemplate')
            ->once()
            ->withArgs(function ($template, $mobile, $replacements) use (&$sent) {
                $sent[] = [$template, $mobile, $replacements];

                return true;
            })
            ->andReturn(true);

        $request = new ProtocolRequest([
            'request_number' => 'PR-1002',
            'request_type' => 'ticket',
        ]);
        $request->setRelation('employee', new EmployeeMaster([
            'first_name' => 'Requesting',
            'last_name' => 'Employee',
            'mobile' => '12345',
        ]));
        $batch = new ProtocolRequestBatch();
        $batch->setRelation('guests', collect([
            new ProtocolRequestGuest([
                'guest_name' => 'Main Guest',
                'mobile_no' => '9000000002',
                'is_main_guest' => true,
            ]),
        ]));
        $request->setRelation('batch', $batch);

        (new ProtocolSmsNotificationService($sms))->rejected($request);

        $this->assertSame([['protocol_request_rejected', '919000000002']], array_map(
            fn ($entry) => [$entry[0], $sms->normalizeSendTo($entry[1])],
            $sent
        ));
    }
}
