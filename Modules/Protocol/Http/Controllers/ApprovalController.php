<?php

namespace Modules\Protocol\Http\Controllers;

use App\Models\BuildingFloorRoomMapping;
use App\Models\BuildingMaster;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Barryvdh\DomPDF\Facade\Pdf;
use Modules\Protocol\Authorization\ProtocolRequestAccess;
use Modules\Protocol\Entities\ProtocolRequest;
use Modules\Protocol\Entities\ProtocolTicketFile;
use Modules\Protocol\Entities\TicketRequest;
use Modules\Protocol\Entities\VehiclePassRequest;
use Modules\Protocol\Http\Requests\AssignProtocolRequest;
use Modules\Protocol\Http\Requests\ReviewProtocolRequest;
use Modules\Protocol\Http\Requests\StoreProtocolTicketFilesRequest;
use Modules\Protocol\Http\Requests\UpdateProtocolTicketRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Protocol\Entities\GuestHouseRequest;
use Modules\Protocol\Entities\ProtocolCaretakerMaster;
use Modules\Protocol\Services\{ApprovalService,ProtocolBillCalculator,ProtocolDirectory};
use Modules\Protocol\Services\ProtocolSmsNotificationService;

class ApprovalController extends Controller
{
    /**
     * Read-only list of every request, for Protocol Staff oversight.
    */

    private ApprovalService $service;
    private ProtocolBillCalculator $billCalculator;

    public function __construct(ApprovalService $service, ProtocolBillCalculator $billCalculator) {
        $this->service = $service;
        $this->billCalculator = $billCalculator;
    }

    public function allRequests(Request $request)
    {
        if($request->ajax()){
            return $this->service->getDatatable($request);
        }

        // Open on the requests the user acts on: recommended ones for a Protocol Approver,
        // pending ones for everyone else. "All statuses" in the filter still shows everything
        if (! $request->has('status')) {
            $request->merge([
                'status' => Auth::user()->hasRole(ProtocolDirectory::APPROVER_ROLE)
                    ? ProtocolRequest::STATUS_RECOMMENDED
                    : ProtocolRequest::STATUS_PENDING,
            ]);
        }

        $pageData = $this->service->pageData();
        return view('protocol::approval.all-requests', compact('pageData'));
    }

    /**
     * All Requests locked to status=recommended, for holders of protocol.recommended_booking.
     */
    public function recommendedRequests(Request $request)
    {
        $request->merge(['status' => ProtocolRequest::STATUS_RECOMMENDED]);

        return $this->allRequests($request);
    }

    /**
     * Queue of requests awaiting Protocol Staff review.
     */
    public function queue()
    {
        $requests = ProtocolRequest::with('requestable', 'batch')
            ->awaitingProtocolStaff(Auth::id())
            ->latest()
            ->paginate(config('protocol.per_page'));
     

        return view('protocol::approval.queue', compact('requests'));
    }

    /**
     * Review screen for a single pending request.
     */
    public function review(Request $request, ProtocolRequest $protocolRequest)
    {
        abort_unless(ProtocolRequestAccess::canReview(Auth::user(), $protocolRequest), 403);

        if ($protocolRequest->request_type === 'guesthouse') {
            $protocolRequest->load([
                'requestable.assignedGuestHouse',
                'requestable.assignedRooms',
                'requestable.caretaker',
            ]);
        } elseif ($protocolRequest->request_type === 'vehicle') {
            $protocolRequest->load([
                'requestable.vehicle',
            ]);
        } elseif ($protocolRequest->request_type === 'ticket') {
            $protocolRequest->loadFullRequestable();
        }

            $protocolRequest->load([
                'batch.guests',
                'logs.actionBy',
                'vehicleDriver',
                'bill',
            ]);

            if ($request->boolean('pdf')) {
                return Pdf::loadView('protocol::approval.request-pdf', compact('protocolRequest'))
                    ->setPaper('a4', $protocolRequest->request_type === 'ticket' ? 'portrait' : 'landscape')
                    ->setOptions([
                        'isRemoteEnabled' => false,
                        'isPhpEnabled' => false,
                    ])
                    ->stream($protocolRequest->request_number . '.pdf');
            }

        $GuestHouse = BuildingMaster::orderBy('building_name', 'asc')->where('active_inactive', 1)->pluck('building_name', 'pk');
        // Keep the assigned caretaker available if they have since been deleted, so changing rooms does not clear them
        $assignedCaretakerId = $protocolRequest->request_type === 'guesthouse' ? $protocolRequest->requestable?->caretaker_id : null;
        $caretakers = ProtocolCaretakerMaster::withTrashed()
            ->where(fn ($q) => $q->whereNull('deleted_at')
                ->when($assignedCaretakerId, fn ($q) => $q->orWhere('id', $assignedCaretakerId)))
            ->orderBy('name')
            ->get(['id', 'name', 'mobile']);
       

        // The list of Protocol Approvers that can be recommended to
        $managers = app(ProtocolDirectory::class)->approvers();

        return view('protocol::approval.review', compact('protocolRequest', 'managers', 'GuestHouse', 'caretakers'));
    }

    public function assign(AssignProtocolRequest $request, ProtocolRequest $protocolRequest)
    {
        $data = $request->validated();
        $staffEmployeeId = app(ProtocolDirectory::class)->employeePkFor(Auth::user());
        abort_if($staffEmployeeId === null, 403, 'Your login is not linked to a single employee record. Please contact the administrator.');

        $assignmentChanged = DB::transaction(function () use ($data, $protocolRequest, $staffEmployeeId) {
            $lockedRequest = ProtocolRequest::whereKey($protocolRequest->getKey())->lockForUpdate()->firstOrFail();
            abort_if(
                $lockedRequest->status !== ProtocolRequest::STATUS_APPROVED
                    || ! in_array($lockedRequest->request_type, ['vehicle', 'guesthouse'], true),
                403,
                'Only approved vehicle and guest house requests can be assigned.'
            );

            return $this->saveResourceAssignment($lockedRequest, $data, $staffEmployeeId);
        });

        // Saving the same vehicle and driver again must not text the guest again
        if ($protocolRequest->request_type === 'vehicle' && $assignmentChanged) {
            app(ProtocolSmsNotificationService::class)->vehicleAssigned($protocolRequest);
        }

        return redirect()
            ->route('protocol.approval.review', $protocolRequest)
            ->with('success', "Assignment saved for request {$protocolRequest->request_number}.");
    }

    public function updateTicketDetails(UpdateProtocolTicketRequest $request, ProtocolRequest $protocolRequest)
    {
        $journeys = $request->validated()['journeys'];
        $staffEmployeeId = app(ProtocolDirectory::class)->employeePkFor(Auth::user());
        abort_if($staffEmployeeId === null, 403, 'Your login is not linked to a single employee record. Please contact the administrator.');

        DB::transaction(function () use ($journeys, $protocolRequest, $staffEmployeeId) {
            $lockedRequest = ProtocolRequest::whereKey($protocolRequest->getKey())->lockForUpdate()->firstOrFail();
            abort_if($lockedRequest->request_type !== 'ticket', 404);

            $ticket = $lockedRequest->requestable;
            abort_unless($ticket instanceof TicketRequest, 404, 'The ticket request details could not be found.');

            foreach ($journeys as $journeyData) {
                $journey = $ticket->journeys()->whereKey($journeyData['id'])->firstOrFail();
                $journey->update([
                    'origin' => $journeyData['origin'],
                    'destination' => $journeyData['destination'],
                    'ticket_type' => $journeyData['ticket_type'],
                    'class' => $journeyData['class'] ?? null,
                    'date_of_journey' => $journeyData['date_of_journey'],
                    'train_flight_bus_name' => $journeyData['train_flight_bus_name'],
                    'train_flight_bus_no' => $journeyData['train_flight_bus_no'],
                    'quota' => $journeyData['quota'] ?? null,
                    'book_if_waiting' => (bool) ($journeyData['book_if_waiting'] ?? false),
                    'meal_type' => $journeyData['meal_type'] ?? null,
                    'payment_will_be_done_by' => ($journeyData['payment_will_be_done_by'] ?? null) === 'Other'
                        ? 'Other: ' . trim($journeyData['payment_will_be_done_by_other'] ?? '')
                        : ($journeyData['payment_will_be_done_by'] ?? null),
                    'remarks' => $journeyData['remarks'] ?? null,
                ]);
            }

            $lockedRequest->logs()->create([
                'action' => 'ticket_details_updated',
                'action_by_id' => $staffEmployeeId,
                'action_by_role' => 'Protocol Staff',
                'remarks' => 'Ticket journey details updated.',
                'action_at' => now(),
            ]);
        });

        return redirect()
            ->route('protocol.approval.review', $protocolRequest)
            ->with('success', "Ticket details updated for request {$protocolRequest->request_number}.");
    }

    public function ticketFiles(ProtocolRequest $protocolRequest)
    {
        abort_unless(ProtocolRequestAccess::canView(Auth::user(), $protocolRequest), 403);

        abort_unless($protocolRequest->request_type === 'ticket', 404);

        $files = $protocolRequest->ticketFiles()->get()->map(fn (ProtocolTicketFile $file) => [
            'name' => $file->original_name,
            'uploaded_at' => $file->created_at?->format('d M Y, h:i A'),
            'url' => route('protocol.requests.ticket-files.download', [
                'protocolRequest' => $protocolRequest,
                'ticketFile' => $file,
            ]),
        ]);

        return response()->json(['files' => $files]);
    }

    public function downloadTicketFile(ProtocolRequest $protocolRequest, ProtocolTicketFile $ticketFile)
    {
        abort_unless(ProtocolRequestAccess::canView(Auth::user(), $protocolRequest), 403);
        abort_unless(
            $protocolRequest->request_type === 'ticket'
                && (int) $ticketFile->protocol_request_id === (int) $protocolRequest->getKey(),
            404
        );
        abort_unless(Storage::disk('private')->exists($ticketFile->file_path), 404, 'The ticket file could not be found.');

        return Storage::disk('private')->download(
            $ticketFile->file_path,
            $ticketFile->original_name,
            ['Content-Type' => $ticketFile->mime_type]
        );
    }

    public function bill(ProtocolRequest $protocolRequest)
    {
        abort_unless(ProtocolRequestAccess::canView(Auth::user(), $protocolRequest), 403);
        abort_unless(
            $protocolRequest->status === ProtocolRequest::STATUS_APPROVED
                && in_array($protocolRequest->request_type, ['vehicle', 'guesthouse'], true),
            404
        );

        // legs exists on vehicle passes only; a dotted requestable.legs load throws for guest houses
        $protocolRequest->loadMissing(['bill', 'requestable', 'batch.guests']);
        $requestDetails = ['type' => $protocolRequest->request_type];
        $bill = $protocolRequest->bill;

        if ($protocolRequest->request_type === 'guesthouse') {
            $guestHouse = $protocolRequest->requestable;
            abort_unless($guestHouse instanceof GuestHouseRequest, 404);
            $guestHouse->loadMissing(['assignedGuestHouse', 'assignedRooms', 'caretaker']);
            $mainGuest = $protocolRequest->batch?->guests->firstWhere('is_main_guest', true);
            $requestDetails += [
                'date_from' => ($bill?->stay_date_from ?? $protocolRequest->requestable->date_from)?->toDateString(),
                'date_to' => ($bill?->stay_date_to ?? $protocolRequest->requestable->date_to)?->toDateString(),
                'room_count' => $guestHouse->no_of_rooms,
                'guest_house_name' => $guestHouse->assignedGuestHouse?->building_name,
                'assigned_room_numbers' => $guestHouse->assignedRoomLabels(),
                'caretaker_name' => $guestHouse->caretaker?->name,
                'caretaker_mobile' => $guestHouse->caretaker?->mobile,
                'main_guest_name' => $mainGuest?->guest_name,
                'main_guest_mobile' => $mainGuest?->mobile_no,
            ];
        }

        $billDetails = $bill
            ? $bill->only([
                'request_type',
                'total_km',
                'rate_per_km',
                'stay_date_from',
                'stay_date_to',
                'billable_days',
                'rate_per_day',
                'total_amount',
                'currency',
            ])
            : null;

        if ($protocolRequest->request_type === 'vehicle' && $protocolRequest->requestable instanceof VehiclePassRequest) {
            $vehiclePass = $protocolRequest->requestable;
            $isDailyBooking = (bool) $vehiclePass->is_daily_booking;
            $fare = $isDailyBooking ? $this->dailyBookingFare($vehiclePass) : null;
            $requestDetails += [
                'is_daily_booking' => $isDailyBooking,
                'fare_distance' => $fare['distance'] ?? null,
                'fare_amount' => $fare['amount'] ?? null,
            ];
        }

        return response()->json([
            'request_number' => $protocolRequest->request_number,
            'request' => $requestDetails,
            'bill' => $billDetails,
        ]);
    }

    /**
     * Fare master distance and price added up over every row of a daily booking; a place booked
     * twice counts twice. Null when any place has no fare, so a partial total is never offered.
     *
     * @return array{distance: string, amount: string}|null
     */
    private function dailyBookingFare(VehiclePassRequest $vehiclePass): ?array
    {
        $fares = $vehiclePass->legs->map(fn ($leg) => DB::table('protocol_academy_fare_masters')
            ->where('place', $leg->pickupLabel())
            ->first(['distance', 'one_way_price']));

        if ($fares->isEmpty() || $fares->contains(null)) {
            return null;
        }

        return [
            'distance' => number_format((float) $fares->sum('distance'), 2, '.', ''),
            'amount' => number_format((float) $fares->sum('one_way_price'), 2, '.', ''),
        ];
    }

    public function billPdf(ProtocolRequest $protocolRequest)
    {
        abort_unless(
            ProtocolRequestAccess::canView(Auth::user(), $protocolRequest)
                || Auth::user()->hasRole(config('protocol.roles.protocol_staff')),
            403
        );
        abort_unless(
            $protocolRequest->status === ProtocolRequest::STATUS_APPROVED
                && in_array($protocolRequest->request_type, ['vehicle', 'guesthouse'], true),
            404
        );

        $protocolRequest->loadMissing(['bill', 'requestable', 'vehicleDriver', 'batch.guests']);
        abort_unless($protocolRequest->bill, 404, 'The bill has not been generated yet.');
        if ($protocolRequest->request_type === 'guesthouse') {
            abort_unless($protocolRequest->requestable instanceof GuestHouseRequest, 404);
            $protocolRequest->requestable->loadMissing(['assignedGuestHouse', 'assignedRooms', 'caretaker']);
        }

        return Pdf::loadView('protocol::approval.bill-pdf', compact('protocolRequest'))
            ->setPaper('a4', 'portrait')
            ->setOptions(['isRemoteEnabled' => false, 'isPhpEnabled' => false])
            ->download(Str::slug($protocolRequest->request_number) . '-bill.pdf');
    }

    public function saveBill(Request $request, ProtocolRequest $protocolRequest)
    {
        abort_unless(Auth::user()->hasRole(config('protocol.roles.protocol_staff')), 403);
        abort_unless(
            $protocolRequest->status === ProtocolRequest::STATUS_APPROVED
                && in_array($protocolRequest->request_type, ['vehicle', 'guesthouse'], true),
            404
        );

        $protocolRequest->loadMissing('requestable');
        $isDailyVehicleBooking = $protocolRequest->request_type === 'vehicle'
            && $protocolRequest->requestable instanceof VehiclePassRequest
            && (bool) $protocolRequest->requestable->is_daily_booking;

        $rules = $protocolRequest->request_type === 'vehicle'
            ? ($isDailyVehicleBooking
                ? [
                    'total_km' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999'],
                    'total_amount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999999999'],
                ]
                : [
                    'total_km' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999'],
                    'rate_per_km' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999'],
                ])
            : [
                'stay_date_from' => ['required', 'date'],
                'stay_date_to' => ['required', 'date', 'after_or_equal:stay_date_from'],
                'rate_per_day' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999'],
            ];
        $data = $request->validate($rules);

        DB::transaction(function () use ($data, $protocolRequest, $isDailyVehicleBooking) {
            $lockedRequest = ProtocolRequest::whereKey($protocolRequest->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(
                $lockedRequest->request_type === $protocolRequest->request_type
                    && $lockedRequest->status === ProtocolRequest::STATUS_APPROVED
                    && in_array($lockedRequest->request_type, ['vehicle', 'guesthouse'], true),
                404
            );

            if ($lockedRequest->request_type === 'vehicle') {
                $totalKm = (float) $data['total_km'];
                $rate = $isDailyVehicleBooking ? null : (float) $data['rate_per_km'];
                $calculation = $isDailyVehicleBooking
                    ? ['total_km' => number_format($totalKm, 2, '.', ''), 'total_amount' => number_format((float) $data['total_amount'], 2, '.', '')]
                    : $this->billCalculator->vehicle($totalKm, $rate);
                $attributes = [
                    'request_type' => 'vehicle',
                    'rate_per_km' => $rate,
                    'stay_date_from' => null,
                    'stay_date_to' => null,
                    'billable_days' => null,
                    'rate_per_day' => null,
                    'currency' => 'INR',
                ] + $calculation;
            } else {
                $guestHouse = $lockedRequest->requestable;
                abort_unless($guestHouse instanceof GuestHouseRequest, 404);

                $dateFrom = \Illuminate\Support\Carbon::parse($data['stay_date_from']);
                $dateTo = \Illuminate\Support\Carbon::parse($data['stay_date_to']);

                $rate = (float) $data['rate_per_day'];
                $calculation = $this->billCalculator->guestHouse($dateFrom, $dateTo, $rate);
                $attributes = [
                    'request_type' => 'guesthouse',
                    'total_km' => null,
                    'rate_per_km' => null,
                    'stay_date_from' => $dateFrom->toDateString(),
                    'stay_date_to' => $dateTo->toDateString(),
                    'rate_per_day' => $rate,
                    'currency' => 'INR',
                ] + $calculation;
            }

            $bill = $lockedRequest->bill()->first();
            if ($bill) {
                $bill->update($attributes + ['updated_by_user_id' => Auth::id()]);
                return;
            }

            $lockedRequest->bill()->create($attributes + [
                'created_by_user_id' => Auth::id(),
                'updated_by_user_id' => Auth::id(),
            ]);
        });

        $message = "Bill saved for request {$protocolRequest->request_number}.";
        session()->flash('success', $message);

        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return redirect()->route('protocol.requests.all');
    }

    /**
     * Handle Protocol Staff decisions and onward recommendations from the assigned approver.
     */
    public function decide(ReviewProtocolRequest $request, ProtocolRequest $protocolRequest)
    {
        abort_if($protocolRequest->status === ProtocolRequest::STATUS_APPROVED, 403,
            'This request is already approved.');

        $data = $request->validated();
        $isAssignedApprover = $protocolRequest->status === ProtocolRequest::STATUS_RECOMMENDED
            && (int) $protocolRequest->recommended_to_id === (int) Auth::id();

        if (in_array($data['decision'], ['approve', 'reject'], true)) {
            abort_if($protocolRequest->status !== ProtocolRequest::STATUS_PENDING, 403,
                'Only pending requests can be decided directly.');
        } elseif ($protocolRequest->status !== ProtocolRequest::STATUS_PENDING) {
            abort_unless(Auth::user()->can('protocol.protocol_requests') || $isAssignedApprover, 403,
                'Only Protocol Staff or the assigned approver may recommend this request further.');
        }

        // Recorded as the employee the login resolves to (pk, else a unique pk_old)
        $staffEmployeeId = app(ProtocolDirectory::class)->employeePkFor(Auth::user());
        abort_if($staffEmployeeId === null, 403, 'Your login is not linked to a single employee record. Please contact the administrator.');

        $isProtocolStaff = Auth::user()->hasRole(config('protocol.roles.protocol_staff'));
        $requiresResourceAssignment = $isProtocolStaff
            && $data['decision'] === 'approve'
            && in_array($protocolRequest->request_type, ['vehicle', 'guesthouse'], true);

        $message = DB::transaction(function () use ($data, $protocolRequest, $staffEmployeeId, $requiresResourceAssignment) {
            if ($data['decision'] === 'approve') {
                $protocolRequest->approveDirectly($staffEmployeeId, $data['remarks'] ?? null);

                if ($requiresResourceAssignment) {
                    $this->saveResourceAssignment($protocolRequest, $data, $staffEmployeeId);
                }

                return "Request {$protocolRequest->request_number} approved.";
            }

            if ($data['decision'] === 'reject') {
                $protocolRequest->rejectDirectly($staffEmployeeId, $data['remarks']);
                return "Request {$protocolRequest->request_number} rejected.";
            }

            $recommendationRole = $protocolRequest->status === ProtocolRequest::STATUS_RECOMMENDED
                && (int) $protocolRequest->recommended_to_id === (int) Auth::id()
                    ? 'Manager'
                    : 'Protocol Staff';
            $protocolRequest->recommendTo(
                $staffEmployeeId,
                (int) $data['recommended_to_id'],
                $data['remarks'] ?? null,
                $recommendationRole
            );
            return "Request {$protocolRequest->request_number} recommended for further approval.";
        });

        if ($data['decision'] === 'reject') {
            app(ProtocolSmsNotificationService::class)->requestRejected($protocolRequest);
        } elseif ($requiresResourceAssignment && $protocolRequest->request_type === 'vehicle') {
            app(ProtocolSmsNotificationService::class)->vehicleAssigned($protocolRequest);
        }

        if ($requiresResourceAssignment) {
            return redirect()
                ->route('protocol.approval.review', $protocolRequest)
                ->with('success', $message . ' Assignment saved.');
        }

        return redirect()
            ->route('protocol.requests.all')
            ->with('success', $message);
    }

    /** @return bool whether a vehicle or driver detail was added or changed; always true for a guest house */
    private function saveResourceAssignment(ProtocolRequest $protocolRequest, array $data, int $staffEmployeeId): bool
    {
        $changed = true;
        if ($protocolRequest->request_type === 'vehicle') {
            $assignment = $protocolRequest->vehicleDriver()->updateOrCreate([], [
                'vehicle_no' => $data['vehicle_no'],
                'vehicle_name' => trim((string) ($data['vehicle_name'] ?? '')) ?: 'NA',
                'driver_name' => $data['driver_name'],
                'driver_number' => trim((string) ($data['driver_number'] ?? '')) ?: 'NA',
            ]);
            $changed = $assignment->wasRecentlyCreated
                || $assignment->wasChanged(['vehicle_no', 'vehicle_name', 'driver_name', 'driver_number']);
        } else {
            $requestable = $protocolRequest->requestable;
            abort_if($requestable === null, 404, 'The guest house request details could not be found.');

            // Serialise room assignments per guest house: the row lock is held
            // until the surrounding transaction commits, so a concurrent save of
            // the same guest house waits here and then sees this booking.
            BuildingMaster::query()
                ->whereKey($data['assigned_guest_house'])
                ->lockForUpdate()
                ->first();

            $clashingRoomIds = array_intersect(
                array_map('intval', $data['assigned_room_ids']),
                $requestable->bookedRoomIds()
            );
            if ($clashingRoomIds !== []) {
                throw ValidationException::withMessages([
                    'assigned_room_ids' => 'A selected room was just booked by another request for overlapping dates. Please reload the rooms and choose again.',
                ]);
            }

            $requestable->update([
                'assigned_guest_house' => $data['assigned_guest_house'],
                'caretaker_id' => $data['caretaker_id'] ?? null,
            ]);
            $requestable->assignedRooms()->sync($data['assigned_room_ids']);
        }

        $protocolRequest->logs()->create([
            'action' => 'assigned',
            'action_by_id' => $staffEmployeeId,
            'action_by_role' => 'Protocol Staff',
            'remarks' => null,
            'action_at' => now(),
        ]);

        return $changed;
    }

    /**
     * Rooms of one guest house (building_master) from building_floor_room_mapping.
     * With ?protocol_request={id}, rooms already booked by another request for
     * overlapping dates are left out.
     */
    public function guestHouseRooms(Request $request, BuildingMaster $guestHouse)
    {
        abort_unless(Auth::user()->hasRole(config('protocol.roles.protocol_staff')), 403);

        $bookedRoomIds = [];
        if ($request->filled('protocol_request')) {
            $protocolRequest = ProtocolRequest::query()
                ->where('request_type', 'guesthouse')
                ->findOrFail((int) $request->query('protocol_request'));
            $guestHouseRequest = $protocolRequest->requestable;
            if ($guestHouseRequest instanceof GuestHouseRequest) {
                $bookedRoomIds = $guestHouseRequest->bookedRoomIds();
            }
        }

        $rooms = BuildingFloorRoomMapping::query()
            ->with('floor')
            ->where('building_master_pk', $guestHouse->getKey())
            ->where('room_type', 'Room')
            ->where('active_inactive', 1)
            ->when($bookedRoomIds !== [], fn ($query) => $query->whereNotIn('pk', $bookedRoomIds))
            ->orderBy('floor_master_pk')
            ->orderBy('room_name')
            ->get(['pk', 'building_master_pk', 'floor_master_pk', 'room_name', 'capacity'])
            ->map(fn (BuildingFloorRoomMapping $room) => [
                'id' => $room->getKey(),
                'room_no' => $room->room_name,
                'floor' => $room->floor?->floor_name,
                'capacity' => $room->capacity,
                'label' => GuestHouseRequest::roomLabel($room)
                    . ($room->capacity ? " – capacity {$room->capacity}" : ''),
            ])
            ->values();

        return response()->json(['rooms' => $rooms]);
    }

    public function storeTicketFiles(StoreProtocolTicketFilesRequest $request, ProtocolRequest $protocolRequest)
    {
        $storedFiles = [];
        $files = $request->validated()['ticket_files'];

        try {
            foreach ($files as $file) {
                $path = $file->store('protocol/tickets/' . $protocolRequest->getKey(), 'private');
                if (! $path) {
                    throw new \RuntimeException('Unable to store an uploaded ticket file.');
                }

                $storedFiles[] = [
                    'file' => $file,
                    'path' => $path,
                ];
            }

            DB::transaction(function () use ($storedFiles, $protocolRequest) {
                foreach ($storedFiles as $storedFile) {
                    $file = $storedFile['file'];

                    $protocolRequest->ticketFiles()->create([
                        'uploaded_by_user_id' => Auth::id(),
                        'file_path' => $storedFile['path'],
                        'original_name' => Str::substr($file->getClientOriginalName(), 0, 255),
                        'mime_type' => $file->getMimeType(),
                        'file_size' => $file->getSize(),
                    ]);
                }
            });
        } catch (\Throwable $exception) {
            if ($storedFiles !== []) {
                Storage::disk('private')->delete(array_column($storedFiles, 'path'));
            }

            throw $exception;
        }

        app(ProtocolSmsNotificationService::class)->ticketsUploaded($protocolRequest, count($storedFiles));

        return redirect()
            ->route('protocol.requests.all')
            ->with('success', count($storedFiles) . ' ticket file(s) uploaded successfully.');
    }

}
    
