<?php
namespace Modules\Protocol\Services;

use Yajra\DataTables\Facades\DataTables;
use Illuminate\Http\Request;
use Modules\Protocol\Entities\ProtocolRequest;
use Modules\Protocol\Entities\VehiclePassRequest;
use Auth;

class RequestService
{
    public function pageData(): array
    {
        return [
            'columns' => $this->columns(),
            'filters' => [],
            'categories' => [],
            'groups' => [],
            'parent_menus' => [],
            'tabs' => $this->activateRequestedTab($this->tabs()),
        ];
    }

    # @ Open the tab named in ?type= (dashboard cards link here with it)
    private function activateRequestedTab(array $tabs): array
    {
        $requested = request('type');
        if (! collect($tabs)->contains('type', $requested)) {
            return $tabs;
        }

        return array_map(fn ($tab) => array_merge($tab, ['active' => $tab['type'] === $requested]), $tabs);
    }

    private function tabs(): array
    {
        return [
            [
                'type' => 'all',
                'label' => 'All',
                'count' => $this->getCounts('all'),
                'active' => true,
            ],
            [
                'type' => 'guesthouse',
                'label' => 'Guest House',
                'count' => $this->getCounts('guesthouse'),
                'active' => false,
            ],
            [
                'type' => 'vehicle',
                'label' => 'Vehicle',
                'count' => $this->getCounts('vehicle'),
                'active' => false,
            ],
            [
                'type' => 'ticket',
                'label' => 'Ticket',
                'count' => $this->getCounts('ticket'),
                'active' => false,
            ],
            [
                'type' => 'bills',
                'label' => 'Bills',
                'count' => $this->getCounts('bills'),
                'active' => false,
            ],
        ];

    }

    private function getCounts(string $type): int
    {
        $query = ProtocolRequest::query();

        switch ($type) {
            case 'guesthouse':
                $query->where('request_type', 'guesthouse');
                break;
            case 'vehicle':
                $query->where('request_type', 'vehicle');
                break;
            case 'ticket':
                $query->where('request_type', 'ticket');
                break;
            case 'bills':
                $query->whereHas('bill');
                break;
            case 'all':
            default:
                // no filter
                break;
        }

        return $this->visibleToCurrentEmployee($query)->count();
    }

    public function columns(): array
    {
        return [
            ['title' => 'Sr No.', 'data' => 'DT_RowIndex', 'orderable' => false, 'searchable' => false],
            ['title' => 'Request ID', 'data' => 'request_id'],
            ['title' => 'Type', 'data' => 'request_type'],
            ['title' => 'Details', 'data' => 'details'],
            ['title' => 'Raised On', 'data' => 'created_at'],
            ['title' => 'Status', 'data' => 'status'],
            ['title' => 'Action', 'data' => 'action', 'orderable' => false, 'searchable' => false],
        ];
    }

    # @ Base Query
    protected function baseQuery(Request $request)
    {
        $query = $this->visibleToCurrentEmployee(ProtocolRequest::with(['requestable', 'batch', 'logs', 'ticketFiles', 'bill']));
        return $query
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [ProtocolRequest::STATUS_PENDING])
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    private function visibleToCurrentEmployee($query)
    {
        $employeeId = app(ProtocolDirectory::class)->employeePkFor(Auth::user());

        $visibleToUser = $query->where(function ($visible) use ($employeeId) {
            $visible->where('user_id', Auth::id());
            if ($employeeId !== null) {
                $visible->orWhere('employee_id', $employeeId);
            }
        });

        if (Auth::user()?->can('protocol.daily_vehicle_booking')) {
            // Not whereDoesntHaveMorph(): that also limits the result to the listed types,
            // which would drop guest house and ticket requests
            $visibleToUser->whereNot(fn ($request) => $request->whereHasMorph(
                'requestable',
                [VehiclePassRequest::class],
                fn ($vehicle) => $vehicle->where('is_daily_booking', 1)
            ));
        }

        return $visibleToUser;
    }


    protected function applyTabFilters(Request $request)
    {
        $query = $this->baseQuery($request);

        switch ($request->type) {
            case 'guesthouse':
                $query->where('request_type', 'guesthouse');
                break;
            case 'vehicle':
                $query->where('request_type', 'vehicle');
                break;
            case 'ticket':
                $query->where('request_type', 'ticket');
                break;
            case 'bills':
                $query->whereHas('bill');
                break;
            case 'all':
            default:
                // no filter
                break;
        }

        $status = $request->input('status');
        if (is_string($status) && array_key_exists($status, config('protocol.statuses', []))) {
            $query->where('status', $status);
        }

        return $query;
    }

    public function getDatatable(Request $request)
    {
        return DataTables::eloquent($this->applyTabFilters($request))
            ->filterColumn('request_id', function ($query, $keyword) {
                $query->where('request_number', 'like', '%' . $keyword . '%');
            })
            ->addColumn('request_id', fn($e) => $e->request_number ?: '-')
            ->addColumn('request_type', fn($e) => view('protocol::components.type-pill', ['type' => $e->request_type])->render())
            ->addColumn('details', fn($e) => $e->current_stage)
            ->addColumn('created_at', fn($e) => $e->created_at->format('d-m-Y') ?: '-')
            ->addColumn('status', fn($e) => view('protocol::components.status-badge', ['status' => $e->status])->render())
            ->addColumn('action', function ($row) {
                return $this->actionButtons($row);
            })
            ->rawColumns(['request_type', 'status', 'action'])
            ->addIndexColumn()
            ->make(true);
    }

    private function actionButtons($data)
    {
        $editUrl = route('protocol.requests.show', $data->id);
        $btn = '<div class="pr-act-group" role="group" aria-label="Row actions">'
            . '<a href="' . $editUrl . '" class="pr-act pr-act--view">'
            . '<span class="pr-act__icon"><i class="bi bi-eye" aria-hidden="true"></i></span>'
            . '<span class="pr-act__label">View</span></a>';

        if($data->status == 'pending') {
            $btn .= '<a href="' . route('protocol.requests.edit', $data->id) . '" class="pr-act pr-act--edit">'
                . '<span class="pr-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>'
                . '<span class="pr-act__label">Edit</span></a>';
        }

        if ($data->request_type === 'ticket' && $data->ticketFiles->isNotEmpty()) {
            $btn .= '<button type="button" class="pr-act pr-act--view js-ticket-files"'
                . ' data-ticket-files-url="' . e(route('protocol.requests.ticket-files.index', $data->id)) . '"'
                . ' data-request-number="' . e($data->request_number) . '"'
                . ' aria-label="View uploaded tickets for request ' . e($data->request_number) . '">'
                . '<span class="pr-act__icon"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i></span>'
                . '<span class="pr-act__label">View Tickets (' . $data->ticketFiles->count() . ')</span></button>';
        }

        if ($data->bill) {
            $btn .= '<button type="button" class="pr-act pr-act--bill js-view-protocol-bill"'
                . ' data-bill-url="' . e(route('protocol.requests.bill.show', $data->id)) . '"'
                . ' data-bill-pdf-url="' . e(route('protocol.requests.bill.pdf', $data->id)) . '"'
                . ' data-request-number="' . e($data->request_number) . '"'
                . ' aria-label="View bill for request ' . e($data->request_number) . '">'
                . '<span class="pr-act__icon"><i class="bi bi-receipt" aria-hidden="true"></i></span>'
                . '<span class="pr-act__label">View Bill</span></button>';
        }

        return $btn . '</div>';
    }

    public function getAll()
    {
        return [];
    }

    public function store(array $data)
    {
        // handled in controller store()
    }

    public function update($id, array $data)
    {
        // handled in controller update()
    }

    public function delete($id)
    {
        // handled in controller destroy()
    }
}
