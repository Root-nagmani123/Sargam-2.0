<?php

namespace App\Http\Controllers\Admin\COE;

use App\Http\Controllers\Concerns\ExportsMasterGrid;
use App\Http\Controllers\Controller;
use App\Services\COE\QuestionPaperLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * COE → Question Paper Management → Question Paper Management Logs: who
 * viewed, wrote, translated, froze, printed or unfroze which question paper,
 * when and from where. Rows come from QuestionPaperLogger::query().
 *
 * Two scopes, each its own URL (docs/new-design-index-page.md §1 "Scope tabs"):
 *   ?scope=all        every entry (default)
 *   ?scope=translated only the translation's entries
 *
 * The log only grows, so the grid is server-side: the page holds no rows, its
 * DataTable asks this controller for one page at a time (filters, search and sort
 * in SQL), and Download / Print are built here from the same query.
 */
class QuestionPaperLogController extends Controller
{
    use ExportsMasterGrid;

    public const SCOPES = ['all', 'translated'];

    /** The grid's columns, in <thead> order (the DataTable's `data` names). */
    public const COLUMNS = ['sno', 'at', 'user', 'role', 'module', 'code', 'action', 'ip', 'location'];

    /** The most rows one page may ask for (the page-length menu's largest). */
    private const PAGE_MAX = 200;

    public function __construct(private QuestionPaperLogger $log)
    {
    }

    public function index(Request $request)
    {
        $scope = $this->scope($request);

        if ($request->ajax() || $request->wantsJson()) {
            return $this->page($request, $this->module($scope));
        }

        return view('admin.coe.question_paper_logs.index', $this->log->filterOptions($this->module($scope)) + [
            'scope' => $scope,
            'actions' => QuestionPaperLogger::ACTIONS,
            'roles' => QuestionPaperLogger::ROLES,
        ]);
    }

    /**
     * Download (CSV / Excel / PDF) and Print: every row the grid's filters, search
     * and sort leave (not just the page on screen), visible columns only, in the
     * Sargam master format (LBSNAA header, filter line, total, audit log).
     */
    public function export(Request $request, string $format)
    {
        $scope = $this->scope($request);
        $this->validateQuery($request);
        $request->validate(['filters' => ['nullable', 'string', 'max:1000']]);

        $rows = $this->log->shape($this->filtered($request, $this->module($scope))->get());
        $columns = [
            'sno' => ['heading' => 'S. No.', 'width' => '5%', 'align' => 'center', 'value' => fn ($r, int $i) => $i + 1],
            'at' => ['heading' => 'Date & Time', 'width' => '12%', 'value' => fn ($r) => $r['at']->format('d/m/Y, h:i A')],
            'user' => ['heading' => 'User Name', 'width' => '13%', 'value' => fn ($r) => $r['user_name']],
            'role' => ['heading' => 'Role', 'width' => '8%', 'value' => fn ($r) => $r['role']],
            'module' => ['heading' => 'Module', 'width' => '9%', 'value' => fn ($r) => $r['module']],
            'code' => ['heading' => 'Question Paper Code', 'width' => '17%', 'value' => fn ($r) => $r['paper_code'].($r['detail'] ? ' ('.$r['detail'].')' : '')],
            'action' => ['heading' => 'Action', 'width' => '12%', 'value' => fn ($r) => $r['action']],
            'ip' => ['heading' => 'IP Address', 'width' => '12%', 'value' => fn ($r) => $r['ip_address']],
            'location' => ['heading' => 'Location', 'width' => '12%', 'value' => fn ($r) => $r['location']],
        ];

        return $this->renderMasterExport(
            $format, $rows, $this->resolveExportColumns($request, $columns),
            $scope === 'translated' ? 'Question Paper Management Logs - Translated' : 'Question Paper Management Logs',
            'QuestionPaperLogs',
            trim(preg_replace('/\s+/', ' ', (string) $request->input('filters', ''))) ?: null,
            'No log entries to export', 'landscape'
        );
    }

    /** One page for the DataTable (its server-side protocol: draw, start, length, search, order). */
    private function page(Request $request, ?string $module): JsonResponse
    {
        $this->validateQuery($request);
        $request->validate([
            'draw' => ['nullable', 'integer'],
            'start' => ['nullable', 'integer', 'min:0'],
            'length' => ['nullable', 'integer'],
        ]);

        $length = (int) $request->input('length', 10);
        $length = $length < 1 ? 10 : min($length, self::PAGE_MAX);
        $filtered = $this->filtered($request, $module);

        $logs = $this->log->shape((clone $filtered)->skip((int) $request->input('start', 0))->take($length)->get());

        return response()->json([
            'draw' => (int) $request->input('draw', 0),
            'recordsTotal' => $this->log->query($module)->count(),
            'recordsFiltered' => $filtered->count(),
            'data' => $logs->map(fn (array $r) => $this->cells($r))->values(),
        ]);
    }

    /** The grid's query from the request: filters, search and sort (the DataTable's names, also posted by an export). */
    private function filtered(Request $request, ?string $module)
    {
        $column = (int) $request->input('order.0.column', 1);

        return $this->log->query(
            $module,
            [
                'drive' => $request->input('drive'),
                'batch' => $request->input('batch'),
                'faculty' => $request->input('faculty'),
                'action' => $request->input('status'),
            ],
            $request->input('search.value'),
            self::COLUMNS[$column] ?? null,
            (string) $request->input('order.0.dir', 'desc')
        );
    }

    private function validateQuery(Request $request): void
    {
        $request->validate([
            'drive' => ['nullable', 'string', 'max:255'],
            'batch' => ['nullable', 'string', 'max:20'],
            'faculty' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:100'],
            'search.value' => ['nullable', 'string', 'max:200'],
            'order.0.column' => ['nullable', 'integer', 'min:0', 'max:'.(count(self::COLUMNS) - 1)],
            'order.0.dir' => ['nullable', 'in:asc,desc'],
        ]);
    }

    /** A row's cells, as the page used to render them (escaped here: the grid shows them as HTML). */
    private function cells(array $r): array
    {
        $badge = fn (string $text, array $colours) => '<span class="coe-log-badge coe-log-badge--'.e($colours[$text] ?? 'grey').'">'.e($text).'</span>';

        return [
            'sno' => '',
            'at' => e($r['at']->format('d/m/Y, h:i A')),
            'user' => e($r['user_name']),
            'role' => $badge($r['role'], QuestionPaperLogger::ROLES),
            'module' => e($r['module']),
            'code' => '<span title="'.e($r['paper_name']).'">'.e($r['paper_code'])
                .($r['detail'] ? ' <span class="coe-muted">('.e($r['detail']).')</span>' : '').'</span>',
            'action' => $badge($r['action'], QuestionPaperLogger::ACTIONS),
            'ip' => e($r['ip_address']),
            'location' => e($r['location']),
        ];
    }

    private function scope(Request $request): string
    {
        $scope = $request->input('scope');

        return in_array($scope, self::SCOPES, true) ? $scope : 'all';
    }

    private function module(string $scope): ?string
    {
        return $scope === 'translated' ? QuestionPaperLogger::MODULE_TRANSLATION : null;
    }
}
