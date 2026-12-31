<?php

namespace App\Http\Controllers\Admin\COE;

use App\Exports\MasterGridExport;
use App\Http\Controllers\Controller;
use App\Services\COE\DirectorAssessmentReport as Format;
use App\Services\COE\ReexamTabulationReport;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/** COE → Reports → Re-examination Tabulation (rules: ReexamTabulationReport). */
class ReexamTabulationReportController extends Controller
{
    use Concerns\DownloadsCoeReport;

    public function __construct(private ReexamTabulationReport $reports)
    {
    }

    public function index(Request $request)
    {
        [$title, $subtitle] = CoeReportController::REPORTS['reexam-tabulation'];

        return view('admin.coe.reports.reexam_tabulation', compact('title', 'subtitle') + $this->page($request));
    }

    public function export(Request $request, string $format): Response
    {
        $page = $this->page($request);
        $report = $page['report'];
        abort_if($report === null, 404);
        $this->logReportDownload('reexam-tabulation', $format, $page);
        $file = 'Re-examination_Tabulation_'.now()->format('YmdHis');

        return $format === 'excel'
            ? $this->excel($report, $file.'.xlsx')
            : $this->reportPdf('admin.coe.reports.reexam_tabulation_pdf', $report, 'Re-examination Tabulation', $file.'.pdf');
    }

    private function page(Request $request): array
    {
        return $this->reports->page((int) $request->query('course') ?: null, (int) $request->query('drive') ?: null);
    }

    private function excel(array $report, string $file): Response
    {
        $column = fn (string $heading, callable $value) => ['heading' => $heading, 'width' => '', 'align' => 'left', 'value' => $value];
        $columns = [
            $column('#', fn ($r, $i) => $i + 1),
            $column('Roll No.', fn ($r) => $r['roll']),
            $column('OT Code', fn ($r) => $r['ot_code']),
            $column('Officer Trainee', fn ($r) => $r['name']),
            $column('Service', fn ($r) => $r['service']),
        ];
        foreach ($report['columns'] as $pk => $c) {
            $columns[] = $column($c['name'].' '.Format::max($c['max']), fn ($r) => $r['cells'][$pk] ?? '');
        }
        $columns[] = $column('Marks in main exam', fn ($r) => $r['main']);
        $columns[] = $column('Re-exam date', fn ($r) => $r['date']);
        $columns[] = $column($report['total_label'].' '.Format::max($report['max']), fn ($r) => $r['total'] ?? '—');
        $columns[] = $column('Result', fn ($r) => $r['result']);

        return Excel::download(new MasterGridExport(collect($report['rows']), $columns, 'Re-examination Tabulation', now()->format('d-m-Y h:i A'), $report['sub']), $file);
    }
}
