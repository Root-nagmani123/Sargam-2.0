<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Protocol\Entities\ProtocolRequest;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Feature\Concerns\SeedsProtocolRequests;
use Tests\TestCase;

class ProtocolTicketStaffToolsTest extends TestCase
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

    public function test_only_protocol_staff_can_edit_ticket_details_from_the_review_page(): void
    {
        $owner = $this->employeeLogin();
        $staff = $this->protocolStaff([$owner->pk]);
        $request = $this->seedRequest($owner);
        $journey = $request->requestable->journeys->first();

        $this->actingAs($staff)
            ->get(route('protocol.approval.review', $request))
            ->assertOk()
            ->assertSee('Edit Ticket Details');

        $this->actingAs($owner)
            ->get(route('protocol.approval.review', $request))
            ->assertOk()
            ->assertDontSee('Edit Ticket Details');

        $this->actingAs($owner)
            ->put(route('protocol.approval.ticket-details.update', $request), ['journeys' => []])
            ->assertForbidden();

        $journeyUpdate = [
            'id' => $journey->id,
            'origin' => 'Updated Origin',
            'destination' => 'Updated Destination',
            'ticket_type' => 'Air',
            'class' => 'Economy',
            'date_of_journey' => now()->addDay()->toDateString(),
            'train_flight_bus_name' => 'Updated Service',
            'train_flight_bus_no' => 'AB123',
            'quota' => 'Tatkal',
            'book_if_waiting' => '1',
            'meal_type' => 'Veg',
            'payment_will_be_done_by' => 'Other',
            'remarks' => 'Updated by Protocol Staff',
        ];

        $this->actingAs($staff)
            ->from(route('protocol.approval.review', $request))
            ->put(route('protocol.approval.ticket-details.update', $request), ['journeys' => [$journeyUpdate]])
            ->assertSessionHasErrors('journeys.0.payment_will_be_done_by_other');

        $journeyUpdate['payment_will_be_done_by_other'] = 'Protocol Unit';
        $this->actingAs($staff)
            ->put(route('protocol.approval.ticket-details.update', $request), ['journeys' => [$journeyUpdate]])
            ->assertRedirect(route('protocol.approval.review', $request))
            ->assertSessionHasNoErrors();

        $journey->refresh();
        $this->assertSame('Updated Origin', $journey->origin);
        $this->assertSame('Updated Destination', $journey->destination);
        $this->assertTrue($journey->book_if_waiting);
        $this->assertSame('Tatkal', $journey->quota);
        $this->assertSame('Veg', $journey->meal_type);
        $this->assertSame('Other: Protocol Unit', $journey->payment_will_be_done_by);
        $this->assertSame('ticket_details_updated', $request->logs()->reorder()->orderByDesc('id')->value('action'));
    }

    public function test_uploaded_tickets_are_available_to_the_owner_from_my_requests(): void
    {
        Storage::fake('private');

        $owner = $this->employeeLogin();
        $request = $this->seedRequest($owner, ProtocolRequest::STATUS_APPROVED);
        $staff = $this->protocolStaff([$owner->pk]);
        $staff->givePermissionTo(Permission::firstOrCreate([
            'name' => 'protocol.all_booking',
            'guard_name' => 'web',
        ]));

        $this->actingAs($owner)
            ->post(route('protocol.requests.ticket-files.store', $request), [
                'ticket_files' => [UploadedFile::fake()->create('owner-ticket.pdf', 100, 'application/pdf')],
            ])
            ->assertForbidden();

        $this->actingAs($staff)
            ->post(route('protocol.requests.ticket-files.store', $request), [
                'ticket_files' => [UploadedFile::fake()->create('ticket.pdf', 100, 'application/pdf')],
            ])
            ->assertRedirect(route('protocol.requests.all'))
            ->assertSessionHas('success');

        $file = $request->ticketFiles()->firstOrFail();
        $this->actingAs($owner)
            ->getJson(route('protocol.requests.ticket-files.index', $request))
            ->assertOk()
            ->assertJsonPath('files.0.name', 'ticket.pdf');

        $this->actingAs($owner)
            ->get(route('protocol.requests.ticket-files.download', [
                'protocolRequest' => $request,
                'ticketFile' => $file,
            ]))
            ->assertOk();

        $this->actingAs($owner)
            ->get(route('protocol.requests.my'))
            ->assertOk()
            ->assertSee('ticketFilesModal');

        $datatable = $this->actingAs($owner)->get(route('protocol.requests.my'), [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
        $datatable->assertOk();
        $this->assertStringContainsString('View Tickets (1)', $datatable->json('data.0.action'));

        $allRequests = $this->actingAs($staff)->get(route('protocol.requests.all'))
            ->assertOk()
            ->assertSee('ticketFilesModal');
        $allRequestsData = $this->actingAs($staff)->get(route('protocol.requests.all', ['length' => -1]), [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
        $allRequestsData->assertOk();
        $allRequestRow = collect($allRequestsData->json('data'))
            ->firstWhere('request_id', $request->request_number);
        $this->assertNotNull($allRequestRow);
        $allRequestAction = $allRequestRow['action'];
        $this->assertStringContainsString('View Tickets (1)', $allRequestAction);
        $this->assertStringContainsString('Upload Tickets', $allRequestAction);

        $owner->givePermissionTo(Permission::firstOrCreate([
            'name' => 'protocol.ticket_booking',
            'guard_name' => 'web',
        ]));
        $ownerAllRequests = $this->actingAs($owner)->get(route('protocol.requests.all', ['length' => -1]), [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);
        $ownerAllRequests->assertOk();
        $ownerRow = collect($ownerAllRequests->json('data'))->firstWhere('request_id', $request->request_number);
        $this->assertNotNull($ownerRow);
        $this->assertStringContainsString('View Tickets (1)', $ownerRow['action']);
        $this->assertStringNotContainsString('Upload Tickets', $ownerRow['action']);

        $other = $this->employeeLogin([$owner->pk, $staff->pk]);
        $this->actingAs($other)
            ->getJson(route('protocol.requests.ticket-files.index', $request))
            ->assertForbidden();
    }

    public function test_my_requests_are_ordered_pending_first_then_newest_first(): void
    {
        $owner = $this->employeeLogin();
        $oldPending = $this->seedRequest($owner, ProtocolRequest::STATUS_PENDING);
        $approved = $this->seedRequest($owner, ProtocolRequest::STATUS_APPROVED);
        $newPending = $this->seedRequest($owner, ProtocolRequest::STATUS_PENDING);

        $oldPending->forceFill(['created_at' => now()->subDays(3)])->save();
        $approved->forceFill(['created_at' => now()])->save();
        $newPending->forceFill(['created_at' => now()->subDay()])->save();

        $response = $this->actingAs($owner)->get(route('protocol.requests.my'), [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertOk();
        $this->assertSame(
            [$newPending->request_number, $oldPending->request_number, $approved->request_number],
            array_column($response->json('data'), 'request_id')
        );
    }

    public function test_my_requests_and_all_requests_can_be_searched_by_request_id(): void
    {
        $owner = $this->employeeLogin();
        $request = $this->seedRequest($owner);
        $this->seedRequest($owner);

        $headers = [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ];
        $columns = [
            [
                'data' => 'request_id',
                'name' => 'request_id',
                'searchable' => 'true',
                'orderable' => 'true',
                'search' => ['value' => ''],
            ],
        ];

        $myRequests = $this->actingAs($owner)->get(route('protocol.requests.my', [
            'search' => ['value' => $request->request_number],
            'columns' => $columns,
        ]), $headers);
        $myRequests->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.request_id', $request->request_number);

        $staff = $this->protocolStaff([$owner->pk]);
        $staff->givePermissionTo(Permission::firstOrCreate([
            'name' => 'protocol.all_booking',
            'guard_name' => 'web',
        ]));

        $allRequests = $this->actingAs($staff)->get(route('protocol.requests.all', [
            'search' => ['value' => $request->request_number],
            'columns' => $columns,
            'length' => -1,
        ]), $headers);
        $allRequests->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.request_id', $request->request_number);
    }

    public function test_all_requests_are_ordered_pending_first_then_newest_first(): void
    {
        $owner = $this->employeeLogin();
        $oldPending = $this->seedRequest($owner, ProtocolRequest::STATUS_PENDING);
        $approved = $this->seedRequest($owner, ProtocolRequest::STATUS_APPROVED);
        $newPending = $this->seedRequest($owner, ProtocolRequest::STATUS_PENDING);

        $oldPending->forceFill(['created_at' => now()->subDays(3)])->save();
        $approved->forceFill(['created_at' => now()])->save();
        $newPending->forceFill(['created_at' => now()->subDay()])->save();

        $staff = $this->employeeLogin([$owner->pk]);
        $staff->givePermissionTo(Permission::firstOrCreate([
            'name' => 'protocol.all_booking',
            'guard_name' => 'web',
        ]));

        $response = $this->actingAs($staff)->get(route('protocol.requests.all', ['length' => -1]), [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertOk();
        $requestNumbers = [$newPending->request_number, $oldPending->request_number, $approved->request_number];
        $matchingRows = collect($response->json('data'))
            ->filter(fn ($row) => in_array($row['request_id'], $requestNumbers, true))
            ->pluck('request_id')
            ->values()
            ->all();

        $this->assertSame($requestNumbers, $matchingRows);
    }

    private function protocolStaff(array $exceptPks = [])
    {
        $staff = $this->allow($this->employeeLogin($exceptPks), 'protocol.protocol_requests');
        $staff->assignRole(Role::firstOrCreate([
            'name' => config('protocol.roles.protocol_staff'),
            'guard_name' => 'web',
        ]));

        return $staff;
    }
}
