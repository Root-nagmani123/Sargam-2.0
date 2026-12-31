<?php

namespace App\Http\Controllers\Admin\COE;

use App\Exports\COE\DirectorAssessmentReportExport;
use App\Http\Controllers\Controller;
use App\Services\COE\DirectorAssessmentReport;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/**
 * COE → Reports → Director's Assessment Marks (rules: DirectorAssessmentReport). The screen's
 * Print prints the sheet itself; PDF is the same sheet, Excel its table.
 */
class DirectorAssessmentReportController extends Controller
{
    use Concerns\DownloadsCoeReport;

    public function __construct(private DirectorAssessmentReport $reports)
    {
    }

    public function index(Request $request)
    {
        [$title, $subtitle] = CoeReportController::REPORTS['director-assessment'];

        return view('admin.coe.reports.director_assessment', compact('title', 'subtitle') + $this->page($request));
    }

    public function export(Request $request, string $format): Response
    {
        $page = $this->page($request);
        $report = $page['report'];
        abort_if($report === null, 404);

        $this->logReportDownload('director-assessment', $format, $page);
        $file = 'Directors_Assessment_Marks_'.now()->format('YmdHis');

        return $format === 'excel' ? $this->excel($page, $file.'.xlsx') : $this->reportPdf('admin.coe.reports.director_assessment_pdf', $report, "Director's Assessment Marks", $file.'.pdf');
    }

    private function page(Request $request): array
    {
        return $this->reports->page(
            (int) $request->query('course') ?: null,
            (int) $request->query('drive') ?: null,
            is_string($service = $request->query('service')) ? $service : null,
        );
    }

    private function excel(array $page, string $file): Response
    {
        $report = $page['report'];
        $column = fn (string $heading, callable $value) => ['heading' => $heading, 'width' => '', 'align' => 'left', 'value' => $value];
        $columns = [
            $column('#', fn ($r, $i) => $i + 1),
            $column('Roll No.', fn ($r) => $r['roll']),
            $column('OT Code', fn ($r) => $r['ot_code']),
            $column('Officer Trainee', fn ($r) => $r['name']),
            $column('Service', fn ($r) => $r['service']),
        ];
        foreach ($report['columns'] as $key => $c) {
            $columns[] = $column($c['name'].($c['topic'] !== '' ? ' ('.$c['topic'].')' : '').' '.DirectorAssessmentReport::max($c['max']),
                fn ($r) => $r['marks'][$key] ?? '—');
        }
        $columns[] = $column('Total '.DirectorAssessmentReport::max($report['max']), fn ($r) => $r['total']);
        $round = fn (?float $v) => $v === null ? '—' : round($v, 2);
        $average = ['', '', '', $report['average_label'], '', ...array_map($round, array_values($report['average']['marks'])), $round($report['average']['total'])];

        return Excel::download(new DirectorAssessmentReportExport(
            collect($report['rows']), $columns, $average, "Director's Assessment Marks",
            $report['sub'].($page['service'] ? ' | Service: '.$page['service'] : '')
        ), $file);
    }
}
