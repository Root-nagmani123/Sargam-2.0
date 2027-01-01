<?php

namespace Modules\Protocol\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Protocol\Entities\ProtocolRequest;
use Modules\Protocol\Entities\VehiclePassRequest;
use Yajra\DataTables\Facades\DataTables;

class DailyVehicleBookingController extends Controller
{
    public function index(Request $request)
    {
        $query = ProtocolRequest::query()
            ->with(['employee.department', 'batch', 'requestable.legs'])
            ->where('request_type', 'vehicle')
            ->whereHasMorph('requestable', [VehiclePassRequest::class], fn ($vehicle) => $vehicle->where('is_daily_booking', 1));

        $status = $request->input('status');
        if (is_string($status) && array_key_exists($status, config('protocol.statuses', []))) {
            $query->where('status', $status);
        }

        $keyword = trim((string) $request->input('search.value', ''));
        if ($keyword !== '') {
            $like = '%' . $keyword . '%';
            $query->where(function ($search) use ($like) {
                $search->where('request_number', 'like', $like)
                    ->orWhereHas('employee', function ($employee) use ($like) {
                        $employee->where('first_name', 'like', $like)
                            ->orWhere('middle_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like);
                    })
                    ->orWhereHas('batch', fn ($batch) => $batch->where('purpose', 'like', $like))
                    ->orWhereHasMorph('requestable', [VehiclePassRequest::class], function ($vehicle) use ($like) {
                        $vehicle->whereHas('legs', fn ($legs) => $legs
                            ->where('pickup_value', 'like', $like)
                            ->orWhere('drop_value', 'like', $like));
                    });
            });
        }

        if ($request->ajax()) {
            return DataTables::eloquent($query)
                ->addColumn('employee_name', function (ProtocolRequest $booking) {
                    $employee = $booking->employee;
                    return trim(implode(' ', array_filter([
                        $employee?->first_name,
                        $employee?->middle_name,
                        $employee?->last_name,
                    ]))) ?: '—';
                })
                ->addColumn('purpose', fn (ProtocolRequest $booking) => $booking->batch?->purpose ?: '—')
                ->addColumn('booking_from', fn (ProtocolRequest $booking) => $booking->requestable?->legs?->first()?->date_time_from?->format('d-m-Y h:i A') ?? '—')
                ->addColumn('destination', function (ProtocolRequest $booking) {
                    return $booking->requestable?->legs?->map(function ($leg) {
                        return $leg->pickupLabel() === $leg->dropLabel()
                            ? $leg->pickupLabel()
                            : $leg->pickupLabel() . ' → ' . $leg->dropLabel();
                    })->filter()->implode(', ') ?: '—';
                })
                ->editColumn('status', fn (ProtocolRequest $booking) => view('protocol::components.status-badge', ['status' => $booking->status])->render())
                ->addColumn('action', fn (ProtocolRequest $booking) => $this->actionButtons($booking))
                ->rawColumns(['status', 'action'])
                ->addIndexColumn()
                ->make(true);
        }

        $pageData = [
            'columns' => [
                ['title' => 'Sr No.', 'data' => 'DT_RowIndex', 'orderable' => false, 'searchable' => false],
                ['title' => 'Request ID', 'data' => 'request_number', 'searchable' => false],
                ['title' => 'Employee', 'data' => 'employee_name', 'orderable' => false, 'searchable' => false],
                ['title' => 'Purpose', 'data' => 'purpose', 'orderable' => false, 'searchable' => false],
                ['title' => 'Booking From', 'data' => 'booking_from', 'orderable' => false, 'searchable' => false],
                ['title' => 'Pickup / Drop Point', 'data' => 'destination', 'orderable' => false, 'searchable' => false],
                ['title' => 'Status', 'data' => 'status', 'orderable' => false, 'searchable' => false],
                ['title' => 'Action', 'data' => 'action', 'orderable' => false, 'searchable' => false],
            ],
            'statuses' => config('protocol.statuses', []),
        ];

        return view('protocol::requests.daily-bookings', compact('pageData'));
    }

    private function actionButtons(ProtocolRequest $booking): string
    {
        $viewUrl = e(route('protocol.requests.show', $booking));
        $buttons = '<div class="pr-act-group" role="group" aria-label="Row actions">'
            . '<a href="' . $viewUrl . '" class="pr-act pr-act--view"><span class="pr-act__icon"><i class="bi bi-eye" aria-hidden="true"></i></span><span class="pr-act__label">View</span></a>';

        if ($booking->status === ProtocolRequest::STATUS_PENDING) {
            $buttons .= '<a href="' . e(route('protocol.requests.edit', $booking)) . '" class="pr-act pr-act--edit"><span class="pr-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span><span class="pr-act__label">Edit</span></a>';
        }

        return $buttons . '</div>';
    }
}
