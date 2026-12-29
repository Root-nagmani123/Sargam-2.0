<?php

namespace Modules\Protocol\Http\Controllers\Admin;

use App\Models\EmployeeMaster;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Barryvdh\DomPDF\Facade\Pdf;
use Modules\Protocol\Entities\ProtocolRequest;
use RuntimeException;
use Modules\Protocol\Services\ApprovalService;
use Throwable;
use Illuminate\Validation\ValidationException;

class EmployeeBillReportController extends Controller
{
    private const MAX_RANGE_DAYS = 92;

    public function index(): View
    {
        $employees = $this->activeEmployees();

        return view('protocol::approval.employee-bill-report', compact('employees'));
    }

    public function pdf(Request $request)
    {
        $report = $this->buildReport($request);

        return $this->makePdf($report)->download('protocol-employee-bill-report.pdf');
    }

    public function zip(Request $request)
    {
        $report = $this->buildReport($request);

        if (! class_exists(\ZipArchive::class)) {
            throw new RuntimeException('The PHP ZIP extension is required to download bills as a ZIP file.');
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'protocol-bills-');
        if ($zipPath === false) {
            throw new RuntimeException('Unable to create a temporary ZIP file for the bill report.');
        }

        $zip = new \ZipArchive();
        $zipIsOpen = false;

        try {
            if ($zip->open($zipPath, \ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to open the temporary ZIP file for the bill report.');
            }
            $zipIsOpen = true;

            if ($report['reportRows']->isEmpty()) {
                if (! $zip->addFromString('no-bills-found.pdf', $this->makePdf($report)->output())) {
                    throw new RuntimeException('Unable to add the empty bill report to the ZIP file.');
                }
            } else {
                foreach ($report['reportRows']->values() as $index => $row) {
                    $billReport = $report;
                    $billReport['reportRows'] = collect([$row]);
                    $billReport['grandTotal'] = (float) $row['request']->bill->total_amount;

                    $fileName = sprintf(
                        '%03d-%s-%s-bill.pdf',
                        $index + 1,
                        \Illuminate\Support\Str::slug($row['request']->request_number ?: 'request'),
                        \Illuminate\Support\Str::slug($row['request']->typeLabel())
                    );

                    if (! $zip->addFromString($fileName, $this->makePdf($billReport)->output())) {
                        throw new RuntimeException("Unable to add {$fileName} to the ZIP file.");
                    }
                }
            }

            if (! $zip->close()) {
                $zipIsOpen = false;
                throw new RuntimeException('Unable to finalize the bill report ZIP file.');
            }
            $zipIsOpen = false;
        } catch (Throwable $exception) {
            if ($zipIsOpen) {
                $zip->close();
            }
            if (is_file($zipPath)) {
                unlink($zipPath);
            }

            throw $exception;
        }

        return response()->download($zipPath, 'protocol-employee-bills.zip')->deleteFileAfterSend(true);
    }

    private function buildReport(Request $request): array
    {
        $data = $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'employee_id' => [
                'nullable',
                'integer',
                Rule::exists('employee_master', 'pk')->where('status', 1),
            ],
            'request_type' => ['nullable', Rule::in(['guesthouse', 'vehicle'])],
        ]);

        $startDate = Carbon::parse($data['start_date'])->startOfDay();
        $endDate = Carbon::parse($data['end_date'])->endOfDay();

        if ($startDate->copy()->addDays(self::MAX_RANGE_DAYS)->lt($endDate->copy()->startOfDay())) {
            throw ValidationException::withMessages([
                'end_date' => 'Choose a date range of ' . self::MAX_RANGE_DAYS . ' days or fewer.',
            ]);
        }

        $requests = ProtocolRequest::withFullRequestable()
            ->with(['employee.department', 'employeeDepartment', 'batch.guests', 'bill', 'vehicleDriver'])
            ->where('status', ProtocolRequest::STATUS_APPROVED)
            // Same rows as this user's All Requests list
            ->whereIn('id', app(ApprovalService::class)->scopedQuery()->select('id'))
            ->whereHas('bill', fn ($query) => $query->whereBetween('created_at', [$startDate, $endDate]))
            ->when(
                ! empty($data['employee_id']),
                fn ($query) => $query->where('employee_id', $data['employee_id'])
            )
            ->when(
                ! empty($data['request_type']),
                fn ($query) => $query->where('request_type', $data['request_type'])
            )
            ->orderByDesc('id')
            ->get();

        $reportRows = $requests->map(fn (ProtocolRequest $protocolRequest) => [
            'request' => $protocolRequest,
            'employee_name' => $this->employeeDisplayName($protocolRequest->employee),
            'main_guest' => $protocolRequest->batch?->mainGuest(),
        ]);
        $employee = ! empty($data['employee_id'])
            ? EmployeeMaster::query()
                ->where('status', 1)
                ->with('department:pk,department_name')
                ->find((int) $data['employee_id'], ['pk', 'emp_id', 'first_name', 'middle_name', 'last_name', 'department_master_pk'])
            : null;
        $employeeFilter = $employee ? $this->employeeDisplayName($employee) : 'All active and historical requesters';
        $requestTypeFilter = ! empty($data['request_type'])
            ? config("protocol.request_types.{$data['request_type']}.label", $data['request_type'])
            : 'All bill types';
        $grandTotal = $requests->sum(fn (ProtocolRequest $item) => (float) $item->bill->total_amount);

        return [
            'reportRows' => $reportRows,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'employeeFilter' => $employeeFilter,
            'requestTypeFilter' => $requestTypeFilter,
            'grandTotal' => $grandTotal,
        ];
    }

    private function makePdf(array $report)
    {
        return Pdf::loadView('protocol::approval.employee-bill-report-pdf', $report)
            ->setPaper('a4', 'portrait')
            ->setOptions(['isRemoteEnabled' => false, 'isPhpEnabled' => false]);
    }

    private function activeEmployees(): Collection
    {
        return EmployeeMaster::query()
            ->where('status', 1)
            ->with('department:pk,department_name')
            ->orderBy('first_name')
            ->orderBy('middle_name')
            ->orderBy('last_name')
            ->get(['pk', 'emp_id', 'first_name', 'middle_name', 'last_name', 'department_master_pk']);
    }

    private function employeeDisplayName(?EmployeeMaster $employee): string
    {
        if ($employee === null) {
            return 'Unknown employee';
        }

        $name = collect([
            $employee->first_name,
            $employee->middle_name,
            $employee->last_name,
        ])->filter(fn ($part) => trim((string) $part) !== '')->implode(' ');
        $employeeId = trim((string) $employee->emp_id);

        $displayName = trim($name) . ' (' . ($employeeId !== '' ? $employeeId : '—') . ')';
        $department = trim((string) $employee->department?->department_name);

        return $department !== '' ? $displayName . ' (' . $department . ')' : $displayName;
    }
}
