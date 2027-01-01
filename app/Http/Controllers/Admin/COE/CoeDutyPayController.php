<?php

namespace App\Http\Controllers\Admin\COE;

use App\Http\Controllers\Concerns\ExportsMasterGrid;
use App\Http\Controllers\Controller;
use App\Services\COE\DutyPayService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * COE → Duty Pay (Figma "COE Duty Pay", 2026-12-30): Duty Pay Settings, Invigilation Duty Report and
 * Honorarium Report, a sidebar section of their own (the design copies under COE → Reports are kept
 * until they are removed). Live since 2026-12-30: rates and rules are saved, duties come from Venue
 * Allocation and evaluation from Result Entry (rules in DutyPayService).
 */
class CoeDutyPayController extends Controller
{
    use ExportsMasterGrid;

    /** slug => [page title, subtitle, breadcrumb parent, breadcrumb last item]. Sidebar order. */
    public const PAGES = [
        'settings' => ['Duty Pay Settings', 'Role-wise pay per exam-duty session for the invigilator roles of Venue Allocation. Used by the Invigilation Duty Report and Honorarium.', 'Settings', 'Duty Pay Settings'],
        'invigilation-duty' => ['Invigilation Duty Report', 'Staff who received an exam-duty notification – role, course, examination, duties completed in the month and pay as per Duty Pay Settings', 'Duty Pay', 'Invigilation Duty Report'],
        'honorarium' => ['Honorarium (Invigilation)', 'Invigilation duties performed by faculty and staff during the course', 'Duty Pay', 'Honorarium'],
    ];

    public function __construct(private DutyPayService $pay)
    {
    }

    /* ───────────── Duty Pay Settings ───────────── */

    public function settings(Request $request)
    {
        $status = (int) $request->query('status', DutyPayService::STATUS_ACTIVE);
        if (! in_array($status, [DutyPayService::STATUS_ACTIVE, DutyPayService::STATUS_ARCHIVED, DutyPayService::STATUS_DEACTIVATED], true)) {
            $status = DutyPayService::STATUS_ACTIVE;
        }
        $role = array_key_exists((string) $request->query('role'), DutyPayService::roles()) ? (string) $request->query('role') : null;

        // Each list read once. The Archived tab holds the archived and the deactivated rates (the Status
        // filter's Deactivated narrows it); the same rows are the revision history, newest change first.
        $active = $this->pay->rates(DutyPayService::STATUS_ACTIVE);
        $deactivated = $this->pay->rates(DutyPayService::STATUS_DEACTIVATED);
        $past = $this->pay->rates(DutyPayService::STATUS_ARCHIVED)->concat($deactivated)->sortByDesc('modified_date')->values();
        $shown = match ($status) {
            DutyPayService::STATUS_ACTIVE => $active,
            DutyPayService::STATUS_DEACTIVATED => $deactivated,
            default => $past,
        };

        return $this->page('settings', [
            'status' => $status, 'role' => $role,
            'rates' => $role !== null ? $shown->where('duty_role', $role)->values() : $shown,
            'counts' => [DutyPayService::STATUS_ACTIVE => $active->count(), DutyPayService::STATUS_ARCHIVED => $past->count()],
            'activeRoles' => $active->pluck('rate', 'duty_role')->all(),
            'history' => $past,
            'rules' => $this->pay->rules(),
            'applicable' => $this->pay->applicableTo(),
        ]);
    }

    public function storeRate(Request $request)
    {
        $data = $request->validate([
            'duty_role' => ['required', Rule::in(array_keys(DutyPayService::roles()))],
            'rate' => ['required', 'numeric', 'min:0', 'max:999999'],
            'pay_basis' => ['required', Rule::in(array_keys(DutyPayService::PAY_BASES))],
            'effective_from' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:'.now()->addYears(5)->toDateString()],
            'remarks' => ['nullable', 'string', 'max:255'],
        ]);

        $row = $this->pay->saveRate($data, Auth::id());
        Log::info('COE duty rate saved', ['by' => Auth::id(), 'pk' => $row->pk, 'role' => $row->duty_role, 'rate' => $row->rate, 'from' => $row->effective_from]);

        return response()->json(['ok' => true, 'message' => DutyPayService::roleLabel($row->duty_role).' rate saved.']);
    }

    public function deactivateRate(int $rate)
    {
        abort_unless($this->pay->deactivate($rate, Auth::id()), 422, 'Only an active rate can be deactivated.');
        Log::info('COE duty rate deactivated', ['by' => Auth::id(), 'pk' => $rate]);

        return response()->json(['ok' => true, 'message' => 'Rate deactivated.']);
    }

    public function activateRate(int $rate)
    {
        $row = $this->pay->activate($rate, Auth::id());
        Log::info('COE duty rate activated', ['by' => Auth::id(), 'from_pk' => $rate, 'pk' => $row->pk, 'role' => $row->duty_role, 'rate' => $row->rate]);

        return response()->json(['ok' => true, 'message' => DutyPayService::roleLabel($row->duty_role).' rate activated.']);
    }

    public function saveRules(Request $request)
    {
        $this->pay->saveRules($request->all(), Auth::id());

        return response()->json(['ok' => true, 'message' => 'Payment rules saved.']);
    }

    /* ───────────── Invigilation Duty Report ───────────── */

    public function invigilationDuty(Request $request)
    {
        $f = $this->dutyFilters($request);
        $report = $this->pay->dutyReport($f);
        $none = ['persons' => 0, 'amount' => 0.0];
        $payments = $f['month'] ? $this->pay->payments($f['month'], $f)
            : ['rows' => [], 'total' => $none, 'paid' => $none, 'pending' => $none, 'unpaid' => $none, 'not_updated' => $none];

        return $this->page('invigilation-duty', $f + [
            'report' => $report, 'payments' => $payments,
            'months' => $f['months'], 'courses' => $f['courses'], 'drives' => $f['drives'],
            'signers' => $this->pay->signers(),
            'payCompletedOnly' => $this->pay->rules()['pay_completed_only'] === '1',
            'tab' => $request->query('tab') === 'payment' ? 'payment' : 'duty',
        ]);
    }

    /** Mark the ticked persons Paid / Pending / Unpaid for the month (Payment status tab), each change logged. */
    public function paymentStatus(Request $request)
    {
        $status = (int) $request->input('status');
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'status' => ['required', Rule::in(array_keys(DutyPayService::PAYMENT_STATUSES))],
            'persons' => ['required', 'array', 'min:1', 'max:1000'],
            'persons.*' => ['integer', 'min:1', 'distinct'],
            'confirm' => ['accepted'],
            'paid_on' => [Rule::requiredIf($status === DutyPayService::PAY_PAID), 'nullable', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
            'payment_mode' => [Rule::requiredIf($status === DutyPayService::PAY_PAID), 'nullable', Rule::in(DutyPayService::PAYMENT_MODES)],
            'reference' => [Rule::requiredIf($status === DutyPayService::PAY_PAID), 'nullable', 'string', 'max:100'],
            'bill_no' => [Rule::requiredIf($status === DutyPayService::PAY_PENDING), 'nullable', 'string', 'max:100'],
            'reason' => [Rule::requiredIf($status === DutyPayService::PAY_UNPAID), 'nullable', 'string', 'max:150'],
        ], [
            'persons.required' => 'Tick the persons to update.',
            'confirm.accepted' => 'Tick the confirmation.',
            'reference.required' => 'Enter the batch reference no.',
            'bill_no.required' => 'Enter the bill / file no.',
            'reason.required' => 'Pick the reason for Unpaid.',
        ]);

        $label = DutyPayService::PAYMENT_STATUSES[$status];
        $n = $this->pay->setPaymentStatus($data['month'], $data['persons'], $status, $data, Auth::id());
        Log::info('COE duty pay status', ['by' => Auth::id(), 'month' => $data['month'], 'status' => $label, 'persons' => $data['persons'], 'changed' => $n]);

        return $n > 0
            ? response()->json(['ok' => true, 'message' => $n.' '.($n === 1 ? 'person' : 'persons').' marked as '.$label.'.'])
            : response()->json(['message' => 'Nothing to update: the ticked persons have nothing payable this month.'], 422);
    }

    /* ───────────── Honorarium ───────────── */

    public function honorarium(Request $request)
    {
        $f = $this->honorariumFilters($request);

        return $this->page('honorarium', $f + [
            'data' => $f['course'] ? $this->pay->honorarium($f['course'], $f['drive'], $f['type']) : ['people' => [], 'groups' => [], 'total' => 0.0],
            'signers' => $this->pay->signers(),
        ]);
    }

    /* ───────────── Exports (Sargam master format) ───────────── */

    public function export(Request $request, string $page, string $format)
    {
        $rs = fn ($n) => number_format((float) $n, 2);

        if ($page === 'invigilation-duty') {
            $f = $this->dutyFilters($request);
            $rows = collect($this->pay->dutyReport($f)['rows']);
            $total = $rows->sum('amount');
            // The Total row closes the table, as on the screen (each cell reads it by '_total').
            if ($rows->isNotEmpty()) {
                $rows->push(['_total' => true, 'notified' => $rows->sum('notified'), 'completed' => $rows->sum('completed'), 'amount' => $total]);
            }
            $t = fn ($r) => ! empty($r['_total']);
            $columns = [
                'sno' => ['heading' => '#', 'width' => '4%', 'align' => 'center', 'value' => fn ($r, int $i) => $t($r) ? '' : $i + 1],
                'name' => ['heading' => 'Name & Designation', 'width' => '16%', 'value' => fn ($r) => $t($r) ? 'Total' : $r['name'].($r['designation'] ? ', '.$r['designation'] : '')],
                'role' => ['heading' => 'Duty role', 'width' => '10%', 'value' => fn ($r) => $r['role_label'] ?? ''],
                'course' => ['heading' => 'Course', 'width' => '14%', 'value' => fn ($r) => $r['course'] ?? ''],
                'exam' => ['heading' => 'Examination', 'width' => '12%', 'value' => fn ($r) => $r['exam'] ?? ''],
                'dates' => ['heading' => 'Duty dates', 'width' => '12%', 'value' => fn ($r) => $r['dates'] ?? ''],
                'notified' => ['heading' => 'Notified', 'width' => '6%', 'align' => 'center', 'value' => fn ($r) => $r['notified']],
                'completed' => ['heading' => 'Completed', 'width' => '6%', 'align' => 'center', 'value' => fn ($r) => $r['completed']],
                'rate' => ['heading' => 'Rate (Rs.)', 'width' => '6%', 'align' => 'right', 'value' => fn ($r) => $t($r) ? '' : ($r['rate'] === null ? 'No rate' : $rs($r['rate']))],
                'amount' => ['heading' => 'Amount (Rs.)', 'width' => '7%', 'align' => 'right', 'value' => fn ($r) => $rs($r['amount'])],
                'status' => ['heading' => 'Status', 'width' => '7%', 'align' => 'center', 'value' => fn ($r) => $r['status'] ?? ''],
            ];
            $line = $this->filterLine([
                'Month' => $f['month'] ? Carbon::parse($f['month'].'-01')->format('F Y') : null,
                'Course' => $f['courses'][$f['course']] ?? null, 'Examination' => $f['drives'][$f['drive']] ?? null,
                'Duty role' => $f['role'] ? DutyPayService::roleLabel($f['role']) : null,
            ]).' | Total payable: Rs. '.$rs($total);

            return $this->renderMasterExport($format, $rows, $columns, 'Invigilation Duty Report', 'InvigilationDutyReport', $line, 'No duties in this month', 'landscape', [
                'amountInWords' => DutyPayService::amountInWords($total), 'signers' => $this->pay->signers(),
            ]);
        }

        $f = $this->honorariumFilters($request);
        $data = $f['course'] ? $this->pay->honorarium($f['course'], $f['drive'], $f['type']) : ['people' => [], 'total' => 0];
        $rows = collect($data['people']);
        // The Grand Total row closes the table, as on the screen.
        if ($rows->isNotEmpty()) {
            $rows->push(['_total' => true, 'duties' => [], 'total' => $data['total'], 'category' => '']);
        }
        $t = fn ($r) => ! empty($r['_total']);
        $lines = fn ($r, $key) => implode("; ", array_map(fn ($d) => $key === 'rate' ? '@ '.$rs($d['rate']) : ($key === 'amount' ? $rs($d['amount']) : $d[$key]), $r['duties']));
        $columns = [
            'sno' => ['heading' => '#', 'width' => '4%', 'align' => 'center', 'value' => fn ($r, int $i) => $t($r) ? '' : $i + 1],
            'name' => ['heading' => 'Name & Designation', 'width' => '22%', 'value' => fn ($r) => $t($r) ? 'Grand Total' : $r['name'].($r['designation'] ? ', '.$r['designation'] : '')],
            'duty' => ['heading' => 'Details of duty', 'width' => '24%', 'value' => fn ($r) => $lines($r, 'duty')],
            'n' => ['heading' => 'No.', 'width' => '7%', 'align' => 'right', 'value' => fn ($r) => $lines($r, 'n')],
            'rate' => ['heading' => 'Rate (Rs.)', 'width' => '10%', 'align' => 'right', 'value' => fn ($r) => $lines($r, 'rate')],
            'amount' => ['heading' => 'Amount (Rs.)', 'width' => '11%', 'align' => 'right', 'value' => fn ($r) => $lines($r, 'amount')],
            'total' => ['heading' => 'Total (Rs.)', 'width' => '11%', 'align' => 'right', 'value' => fn ($r) => $rs($r['total'])],
            'category' => ['heading' => 'Category', 'width' => '9%', 'value' => fn ($r) => $r['category']],
        ];
        $line = $this->filterLine([
            'Course' => $f['courses'][$f['course']] ?? null, 'Examination' => $f['drives'][$f['drive']] ?? null,
            'Duty type' => self::dutyTypes()[$f['type']] ?? null,
        ]).' | Total payable: Rs. '.$rs($data['total']);

        return $this->renderMasterExport($format, $rows, $columns, 'Honorarium – Examination Duties', 'Honorarium', $line, 'No duties for this course', 'landscape', [
                'amountInWords' => DutyPayService::amountInWords($data['total']), 'signers' => $this->pay->signers(),
            ]);
    }

    /** Honorarium's Duty type filter. */
    public const DUTY_TYPES = ['' => 'All', 'invigilation' => 'Invigilation', 'evaluation' => 'Evaluation'];

    /** The Duty type options offered: none (no filter) while evaluation pay is off (DutyPayService::WITH_EVALUATION). */
    public static function dutyTypes(): array
    {
        return DutyPayService::WITH_EVALUATION ? self::DUTY_TYPES : [];
    }

    /* ───────────── Helpers ───────────── */

    /** Month (default: this month if it has duties, else the latest), course, drive, role. */
    private function dutyFilters(Request $request): array
    {
        $months = $this->pay->months();
        $month = (string) $request->query('month', '');
        if (! in_array($month, $months, true)) {
            $month = in_array(now()->format('Y-m'), $months, true) ? now()->format('Y-m') : ($months[0] ?? null);
        }
        $inMonth = $month ? $this->pay->sessions(['month' => $month]) : collect();
        $courses = $inMonth->pluck('course', 'course_pk')->sort()->all();
        $course = (int) $request->query('course') ?: null;
        $course = isset($courses[$course]) ? $course : null;
        $drives = $inMonth->when($course, fn ($c) => $c->where('course_pk', $course))->whereNotNull('drive_id')
            ->pluck('exam', 'drive_id')->sort()->all();
        $drive = (int) $request->query('drive') ?: null;
        $drive = isset($drives[$drive]) ? $drive : null;
        $role = in_array((string) $request->query('role'), DutyPayService::invigilationRoles(), true) ? (string) $request->query('role') : null;
        $statuses = [...array_values(DutyPayService::PAYMENT_STATUSES), DutyPayService::NOT_UPDATED];
        $pay_status = in_array((string) $request->query('pay_status'), $statuses, true) ? (string) $request->query('pay_status') : null;

        return compact('month', 'months', 'course', 'courses', 'drive', 'drives', 'role', 'pay_status');
    }

    /** Course (default: the first), drive, duty type. */
    private function honorariumFilters(Request $request): array
    {
        $courses = $this->pay->honorariumCourses();
        $course = (int) $request->query('course') ?: null;
        $course = isset($courses[$course]) ? $course : (array_key_first($courses) ?: null);
        $drives = $this->pay->drivesOf($course);
        $drive = (int) $request->query('drive') ?: null;
        $drive = isset($drives[$drive]) ? $drive : null;
        $type = array_key_exists((string) $request->query('type'), self::dutyTypes()) ? (string) $request->query('type') : '';

        return compact('course', 'courses', 'drive', 'drives', 'type');
    }

    private function filterLine(array $parts): string
    {
        return collect($parts)->filter()->map(fn ($v, $k) => $k.': '.$v)->implode(' | ') ?: 'All';
    }

    private function page(string $slug, array $data = [])
    {
        [$title, $subtitle, $parent, $crumb] = self::PAGES[$slug];

        return view('admin.coe.duty_pay.'.str_replace('-', '_', $slug), compact('title', 'subtitle', 'parent', 'crumb') + $data);
    }
}
