<?php

namespace App\Http\Controllers\Admin\COE;

use App\Exports\COE\CoeReportExport;
use App\Http\Controllers\Controller;
use App\Services\COE\CoeReportData;
use App\Support\LogSafe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Symfony\Component\HttpFoundation\Response;

/**
 * COE → Reports (Figma "COE Reports", 2026-12-21): the Reports Home and one page per report.
 *
 * LIVE (2026-12-30) reads the database (CoeReportData) and downloads as PDF and Excel. The others are
 * design only: Figma sample data (FC-101, Final Examination 2026) written in the view, and PDF / Excel /
 * Generate all do nothing.
 * shortcut: sample data in the views, replace each with its service when the report is wired.
 */
class CoeReportController extends Controller
{
    /** slug => [menu / page title, subtitle, signed by, card text, data source]. Order = the cards'. */
    public const REPORTS = [
        'subject-breakup' => ['Subject-wise Breakup of Marks', 'Correlates with Subject Max Marks master and the Examination Drive schedule', 'COE',
            "All OTs in order of merit: marks per subject, Total (A), Director's Assessment (B), Grand Total, ICT, Hindi and Pass / Fail.", 'Merit & Ranking · Director Assessment'],
        'final-tabulation' => ['Final Marks Tabulation', 'Consolidated marks of all Officer Trainees in order of merit, signed by UDC, AAO and COE', 'UDC · AAO · COE',
            'All OTs: marks in every component of every subject, in order of merit.', 'Result Compilation · Merit & Ranking'],
        'final-marksheet' => ['Final Marksheet', 'Individual signed marksheet – correlates with Marksheet Generation and Verified Marksheet', 'COE',
            "Individual marksheet per OT with marksheet number and COE's digital signature.", 'Marksheet Generation · Verified Marksheet'],
        'director-assessment' => ["Director's Assessment Marks", "Component-wise Director's Assessment – correlates with Result Compilation › Evaluated Participants List", 'AAO (Trg.) · Course Coordinator · COE',
            "Component-wise DA: ICT, Journaling, Sports, ECA, Peer, Discipline, Director's overall (/172.50).", 'Result Compilation – Director Assessment'],
        'reexam-tabulation' => ['Re-examination Tabulation', 'Only OTs who appeared in re-examination; only re-exam subject marks are shown', 'UDC · AAO · COE',
            'OTs who appeared in re-exam; only re-exam subjects are shown with Pass / Fail.', 'Result Records & Marks Moderation'],
        'awards-medals' => ['Awards & Medals', "List of prize winners computed from locked results (Merit & Ranking, Director's Assessment)", 'COE',
            'Prize winners as per award criteria, incl. President of India Gold Medal (A + 3×B, out of 967.50).', 'Merit & Ranking'],
        'honorarium' => ['Honorarium (Invigilation)', 'Invigilation and evaluation duties performed by faculty and staff during the course', 'UDC · AAO · COE',
            'Invigilation and evaluation duties of faculty & staff with rates and payable amount.', 'Venue Allocation · Duty roster'],
        'inter-se-seniority' => ['Inter se Seniority', 'Combined FC, Phase-I, District Training and Phase-II marks to fix inter se seniority within a service', 'COE',
            'FC, Phase-I, District Training and Phase-II marks combined to fix inter se seniority within a service.', 'FC + Phase-I + Phase-II results'],
        'invigilation-duty' => ['Invigilation Duty Report', 'Staff who received an exam-duty notification – role, course, examination, duties completed in the month and pay as per Duty Pay Settings', 'UDC · AAO · COE',
            'Month-wise duties of Chief Invigilators, Invigilators, Assistant Invigilators and MTS – course, exam, sessions completed and pay.', 'Duty notifications · Attendance · Duty Pay Settings'],
        'duty-pay-settings' => ['Duty Pay Settings', 'Role-wise pay per exam-duty session for Chief Invigilator, Invigilator, Assistant Invigilator and MTS. Used by the Invigilation Duty Report and Honorarium.', null, null, null],
    ];

    /** Reports that read the database and download. */
    public const LIVE = ['subject-breakup', 'final-tabulation'];

    public function __construct(private CoeReportData $data)
    {
    }

    public function index()
    {
        return view('admin.coe.reports.index', ['reports' => self::REPORTS]);
    }

    /** ?course=<pk>&drive=<examination drive id>&service=<short name> (live reports only). */
    public function show(Request $request, string $report)
    {
        abort_unless(isset(self::REPORTS[$report]), 404);
        [$title, $subtitle] = self::REPORTS[$report];

        return view('admin.coe.reports.'.str_replace('-', '_', $report),
            compact('title', 'subtitle') + (in_array($report, self::LIVE, true) ? $this->live($request, $report) : []));
    }

    /** PDF / Excel of a live report, for the filters the page shows. */
    public function export(Request $request, string $report, string $format): Response
    {
        abort_unless(in_array($report, self::LIVE, true) && in_array($format, ['pdf', 'excel'], true), 404);
        $data = $this->live($request, $report);
        abort_if($data['drive'] === null, 404);

        // An export of personal data needs an audit record (as ExportsMasterGrid).
        Log::info('COE report download', LogSafe::context([
            'actor' => optional(auth()->user())->getKey(),
            'report' => $report,
            'format' => $format,
            'drive' => (int) $data['drive']->id,
            'service' => (string) ($data['service'] ?? ''),
            'ip' => $request->ip(),
        ]));

        $title = self::REPORTS[$report][0];
        $filename = str_replace(' ', '_', $title).'_'.$data['drive']->id;

        return $format === 'pdf'
            ? $this->pdf($report, $title, $data, $filename.'.pdf')
            : Excel::download($this->sheet($report, $title, $data), $filename.'.xlsx');
    }

    /** @return array<string, mixed> the filters, the drive (null: no drive yet) and the report's data */
    private function live(Request $request, string $report): array
    {
        $breakup = $report === 'subject-breakup';
        $filters = $this->data->filters($request->integer('course') ?: null, $request->integer('drive') ?: null, ! $breakup);
        $drive = $filters['drive'];
        $out = [
            'filters' => $filters,
            'drive' => $drive,
            'sub' => $drive ? $filters['courses'][$filters['course']].' · '.CoeReportData::driveName($drive) : '',
        ];
        if ($breakup) {
            $data = $drive ? $this->data->breakup($drive)
                : ['subjects' => [], 'maxA' => 0.0, 'maxB' => null, 'max' => 0.0, 'qualifying' => [], 'rows' => []];

            return $out + $data + ['max_total' => $data['max']];
        }
        $service = $request->query('service');

        return $out + ($drive ? $this->data->tabulation($drive, is_string($service) ? $service : null)
            : ['groups' => [], 'rows' => [], 'services' => [], 'service' => null, 'locked' => 0, 'total' => 0]);
    }

    private function pdf(string $report, string $title, array $data, string $filename): Response
    {
        $tempDir = storage_path('app/mpdf-temp');
        if (! is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }
        // Many component columns need the wider sheet.
        $columns = array_sum(array_map(fn ($g) => count($g['columns']), $data['groups'] ?? []));
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $columns > 12 ? 'A3-L' : 'A4-L',
            'tempDir' => $tempDir,
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'default_font' => 'dejavusans',
            'margin_top' => 10, 'margin_bottom' => 14, 'margin_left' => 10, 'margin_right' => 10,
        ]);
        $mpdf->shrink_tables_to_fit = 3;
        // One border style for every cell: much faster on a course of 600+ OTs.
        $mpdf->simpleTables = true;
        $mpdf->packTableData = true;
        $mpdf->SetTitle($title);
        $mpdf->SetAuthor('LBSNAA');
        $mpdf->SetFooter('System-generated from Sargam 2.0||Page {PAGENO} of {nbpg}');
        $mpdf->WriteHTML(view('admin.coe.reports.pdf', $data + compact('report', 'title'))->render());

        return response($mpdf->Output('', Destination::STRING_RETURN), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private, max-age=0',
        ]);
    }

    private function sheet(string $report, string $title, array $data): CoeReportExport
    {
        $head = [[$title], [$data['sub'].(($data['service'] ?? null) ? ' · '.$data['service'] : '')]];
        $rows = [];
        if ($report === 'subject-breakup') {
            $max = fn (string $name, ?float $m) => $name.($m === null ? '' : ' / '.CoeReportData::number($m));
            $head[] = array_merge(['#', 'Roll No.', 'OT Code', 'Officer Trainee', 'Service'],
                array_map(fn ($s) => $max($s['name'], $s['max']), array_values($data['subjects'])),
                [$max('Total (A)', $data['maxA']), $max('Director Assessment', $data['maxB']), $max('Grand Total (A+B)', $data['max'])],
                array_map($max, array_keys($data['qualifying']), array_values($data['qualifying'])), ['Pass']);
            foreach ($data['rows'] as $i => $r) {
                $rows[] = array_map(fn ($v) => $v ?? '—', array_merge([$i + 1, $r['roll'], $r['code'], $r['name'], $r['service']],
                    array_map(fn ($key) => $r['subjects'][$key] ?? null, array_keys($data['subjects'])),
                    [$r['total_a'], $r['director'], $r['grand']], array_values($r['qualifying']), [$r['result']]));
            }

            return new CoeReportExport($head, $rows);
        }

        $subjects = array_fill(0, 5, '');
        $columns = ['#', 'Roll No.', 'OT Code', 'Officer Trainee', 'Service'];
        $keys = [];
        foreach ($data['groups'] as $group) {
            foreach ($group['columns'] as $key => $label) {
                $subjects[] = $key === array_key_first($group['columns']) ? $group['name'] : '';
                $columns[] = $label;
                $keys[] = $key;
            }
        }
        foreach ($data['rows'] as $i => $r) {
            $rows[] = array_merge([$i + 1, $r['roll'], $r['code'], $r['name'], $r['service']],
                array_map(fn ($key) => $r['marks'][$key] ?? '—', $keys));
        }

        return new CoeReportExport([...$head, $subjects, $columns], $rows);
    }
}
