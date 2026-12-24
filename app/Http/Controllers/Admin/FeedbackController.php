<?php

namespace App\Http\Controllers\Admin;

use App\DataTables\FC\PendingFeedbackDataTable;
use App\DataTables\FC\PendingFeedbackSummaryDataTable;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\CourseMaster;
use App\Models\FacultyMaster;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Exports\FacultyFeedbackExport;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str; // Add this import
use App\Exports\PendingFeedbackExport;
use App\Exports\FacultyFeedback_AvgExport;
use App\Exports\PendingFeedbackSummaryExport;
use App\Exports\FeedbackDatabaseExport;
use App\Services\FacultyFeedbackReportService;
use App\Services\Timetable\FacultySessionScope;
use App\Http\Controllers\Admin\Concerns\ScopesSessionFeedbackReports;
use App\Support\FeedbackReportCache;
use App\Support\FeedbackReportGrouping;
use App\Support\FeedbackReportRouteRegistry;
use App\Support\PdfPageNumbers;

class FeedbackController extends Controller
{
    use ScopesSessionFeedbackReports;

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function database(Request $request, \App\DataTables\FeedbackDatabaseDataTable $dataTable)
    {
        try {
            $courseType = $request->get('course_type', 'current');
            if (! in_array($courseType, ['current', 'archived'], true)) {
                $courseType = 'current';
            }

            $courses = $this->coursesForFeedbackDatabase($courseType);

            // Fetch all active faculties for dropdown
            $faculties = FacultyMaster::where('active_inactive', 1)
                ->select('pk', 'full_name')
                ->orderBy('full_name')
                ->get();

            return $dataTable->render('admin.feedback.feedback_database', compact('courses', 'faculties', 'courseType'));
        } catch (\Exception $e) {
            \Log::error('Error in FeedbackController@database: ' . $e->getMessage());

            // Fallback empty collections
            $courses = collect();
            $faculties = collect();
            $courseType = 'current';

            return view('admin.feedback.feedback_database', compact('courses', 'faculties', 'courseType'));
        }
    }

    /**
     * JSON course options when switching Active / Archived on Feedback Database.
     */
    public function getDatabaseCourses(Request $request)
    {
        $request->validate([
            'course_type' => 'required|string|in:current,archived',
        ]);

        try {
            $courses = $this->coursesForFeedbackDatabase($request->course_type);

            return response()->json([
                'success' => true,
                'course_type' => $request->course_type,
                'courses' => $courses,
            ]);
        } catch (\Exception $e) {
            \Log::error('getDatabaseCourses: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'courses' => [],
            ], 500);
        }
    }


    /**
     * Joins + filters shared by the Feedback Database grid, its row count and its exports.
     *
     * Deliberately carries no SELECT / GROUP BY / ORDER BY so the row-count path can reuse
     * it without paying for aggregation it throws away (see {@see databaseRowCount()}).
     */
    private function databaseQueryFoundation(Request $request)
    {
        $query = DB::table('topic_feedback as tf')
            ->join('timetable as t', 'tf.timetable_pk', '=', 't.pk')
            ->join('faculty_master as f', 'tf.faculty_pk', '=', 'f.pk')
            ->join('course_master as c', 't.course_master_pk', '=', 'c.pk')
            ->where('tf.is_submitted', 1)
            // Include remark-only feedback: sessions whose per-faculty feedback mode is
            // "remark" store NULL content/presentation by design (see studentFeedback).
            // Qualify a row if it has any rating OR a non-empty remark.
            ->where(function ($q) {
                $q->whereRaw("(tf.content IS NOT NULL AND tf.content <> '')")
                  ->orWhereRaw("(tf.presentation IS NOT NULL AND tf.presentation <> '')")
                  ->orWhereRaw("(tf.remark IS NOT NULL AND TRIM(tf.remark) <> '')");
            });

        // Filter by course if specified
        if ($request->filled('course_id')) {
            $query->where('t.course_master_pk', $request->course_id);
        }

        /* 🔍 Filters - all apply simultaneously */
        if ($request->filled('faculty_id')) {
            $query->where('f.pk', $request->faculty_id);
        }

        if ($request->filled('topic_value')) {
            $query->where('t.subject_topic', 'like', "%{$request->topic_value}%");
        }

        if ($request->filled('search_term')) {
            $s = $request->search_term;
            $query->where(function ($q) use ($s) {
                $q->where('f.full_name', 'LIKE', "%{$s}%")
                  ->orWhere('c.course_name', 'LIKE', "%{$s}%")
                  ->orWhere('t.subject_topic', 'LIKE', "%{$s}%")
                  ->orWhere('f.email_id', 'LIKE', "%{$s}%");
            });
        }

        return $query;
    }

    /**
     * Is the optional average-based HAVING filter active for this request?
     *
     * It can only be evaluated after aggregation, so its presence forces the row count
     * down the expensive materialised path.
     */
    private function databaseHasConditionalFilter(Request $request): bool
    {
        return $request->filled('cond_field')
            && $request->filled('cond_operator')
            && $request->filled('cond_value')
            && in_array($request->cond_field, ['content', 'presentation'], true)
            && in_array($request->cond_operator, ['>=', '<=', '>', '<', '='], true);
    }

    private function baseDatabaseQuery(Request $request)
    {
        $query = $this->databaseQueryFoundation($request)
            ->select([
                'f.pk as faculty_id',
                'f.full_name as faculty_name',
                'f.email_id as faculty_email',
                DB::raw('IFNULL(f.Permanent_Address, "N/A") as faculty_address'),
                'c.course_name',
                't.subject_topic',

                // NULLIF so blank ratings never count as 0; remark-only groups average to NULL → shown as N/A.
                DB::raw('ROUND(AVG(NULLIF(tf.content, "")) * 20, 2) as avg_content_percent'),
                DB::raw('ROUND(AVG(NULLIF(tf.presentation, "")) * 20, 2) as avg_presentation_percent'),

                DB::raw('COUNT(DISTINCT tf.student_master_pk) as participant_count'),
                DB::raw('DATE(t.START_DATE) as session_date'),
                DB::raw('GROUP_CONCAT(DISTINCT CASE WHEN tf.remark IS NOT NULL AND TRIM(tf.remark) != "" THEN tf.remark ELSE NULL END SEPARATOR " | ") as all_comments'),

                't.pk as timetable_pk'
            ]);

        // Group on the two primary keys only. Every other selected column is functionally
        // dependent on f.pk or t.pk, so listing them cannot split a group further — it only
        // widens the sort key, and t.subject_topic being TEXT forced MySQL into a row-ID sort
        // over the whole join. Same groups and the same values, roughly half the time — except
        // which case variant GROUP_CONCAT(DISTINCT) keeps for duplicate remarks ("Good" vs
        // "good"), which depends on the plan under either key. See the optimisation doc.
        $query->groupBy(FeedbackReportGrouping::DATABASE_GRID);

        // Conditional filter (content/presentation with comparison operator)
        if ($this->databaseHasConditionalFilter($request)) {
            $query->havingRaw(
                "ROUND(AVG(tf.{$request->cond_field}) * 20, 2) {$request->cond_operator} ?",
                [(float) $request->cond_value]
            );
        }

        $query->orderBy('t.START_DATE', 'ASC')
            ->orderByRaw("
              COALESCE(
                  TIME_TO_SEC(STR_TO_DATE(TRIM(SUBSTRING_INDEX(t.class_session, ' - ', 1)), '%h:%i %p')),
                  86400
              ) ASC
          ")
            // Deterministic tie-break. Date + session start time are not unique — several
            // faculty share one slot — so without this the order of tied rows was whatever
            // the plan happened to emit, and OFFSET/LIMIT could repeat or skip a row between
            // pages. Grouping on the primary keys made that latent instability visible.
            ->orderBy('t.pk', 'ASC')
            ->orderBy('f.pk', 'ASC');

        return $query;
    }

    /**
     * Number of grid rows for the current filters.
     *
     * Counting distinct group keys straight off the join avoids building every group's
     * averages, participant counts and GROUP_CONCAT of remarks only to discard them.
     * The HAVING filter has no such shortcut — it needs the aggregates — so that case
     * keeps the original materialised count.
     */
    private function databaseRowCount(Request $request): int
    {
        if ($this->databaseHasConditionalFilter($request)) {
            $query = $this->baseDatabaseQuery($request);

            return DB::table(DB::raw("({$query->toSql()}) as sub"))
                ->mergeBindings($query)
                ->count();
        }

        $row = $this->databaseQueryFoundation($request)
            ->selectRaw('COUNT(DISTINCT f.pk, t.pk) as aggregate')
            ->first();

        return (int) ($row->aggregate ?? 0);
    }


    public function getDatabaseData(Request $request)
    {
        try {
            DB::statement("SET SESSION group_concat_max_len = 1000000;");

            /* ---------------- Validation ---------------- */
            $validated = $request->validate([
                'course_id'    => 'nullable|integer',
                'search_param' => 'nullable|string|in:all,faculty,topic,conditional',
                'faculty_id'   => 'nullable|integer',
                'topic_value'  => 'nullable|string',
                'cond_field'   => 'nullable|string|in:content,presentation',
                'cond_operator' => 'nullable|string|in:>=,<=,>,<,=',
                'cond_value'   => 'nullable|numeric|min:0|max:100',
                'per_page'     => 'nullable|integer',
                'page'         => 'nullable|integer',
            ]);

            if (!empty($validated['course_id'])) {
                $this->assertFacultyReportCourseAccess($request, (int) $validated['course_id']);
            }

            /* ---------------- Base Query ---------------- */
            $query = $this->baseDatabaseQuery($request);

            /* ---------------- Pagination ---------------- */
            $perPage = $request->per_page ?? 10;
            $page    = $request->page ?? 1;

            // Total rows count
            $total = $this->databaseRowCount($request);

            // Fetch paginated data
            $data = $query
                ->offset(($page - 1) * $perPage)
                ->limit($perPage)
                ->get();

            /* ---------------- Row Number + Encrypt ---------------- */
            $data->transform(function ($item, $index) use ($page, $perPage) {
                $item->row_num = (($page - 1) * $perPage) + $index + 1;
                $item->faculty_enc_id = encrypt($item->faculty_id);
                return $item;
            });

            /* ---------------- Response ---------------- */
            return response()->json([
                'success'      => true,
                'data'         => $data,
                'total'        => $total,
                'page'         => (int) $page,
                'per_page'     => (int) $perPage,
                'total_pages'  => ceil($total / $perPage),
            ]);
        } catch (\Exception $e) {

            \Log::error('Error in getDatabaseData', [
                'message' => $e->getMessage(),
                'trace'   => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'error'   => 'Error loading feedback database data',
                'data'    => [],
                'total'   => 0
            ], 500);
        }
    }


    public function getDatabaseFaculties(Request $request)
    {
        try {
            $request->validate(['course_id' => 'nullable|integer']);

            if ($request->filled('course_id')) {
                $this->assertFacultyReportCourseAccess($request, (int) $request->course_id);
            }

            // Same list for every viewer (access to the course is asserted above, not
            // filtered here), so it is safe to share across users.
            $faculties = FeedbackReportCache::remember(
                'db_faculties:course:' . ($request->filled('course_id') ? (int) $request->course_id : 'all'),
                FeedbackReportCache::TTL_LOOKUP,
                fn () => $this->databaseFacultyOptions($request)
            );

            return response()->json(['success' => true, 'faculties' => $faculties]);
        } catch (\Exception $e) {
            \Log::error('getDatabaseFaculties: ' . $e->getMessage());

            return response()->json(['success' => false, 'faculties' => []], 500);
        }
    }

    /**
     * Faculty who have received qualifying feedback, optionally within one course.
     *
     * Driven from faculty_master with a semi-join rather than scanning every topic_feedback
     * row and de-duplicating: this walks the few hundred faculty and stops at the first
     * matching feedback row for each, instead of reading tens of thousands of rows only to
     * collapse them back down to the same list.
     */
    private function databaseFacultyOptions(Request $request)
    {
        return DB::table('faculty_master as f')
                ->select('f.pk', 'f.full_name')
                ->whereExists(function ($sub) use ($request) {
                    $sub->select(DB::raw(1))
                        ->from('topic_feedback as tf')
                        ->join('timetable as t', 'tf.timetable_pk', '=', 't.pk')
                        ->whereColumn('tf.faculty_pk', 'f.pk')
                        ->where('tf.is_submitted', 1)
                        // Include faculty who only received remark-only feedback (NULL ratings).
                        ->where(function ($q) {
                            $q->whereRaw("(tf.content IS NOT NULL AND tf.content <> '')")
                              ->orWhereRaw("(tf.presentation IS NOT NULL AND tf.presentation <> '')")
                              ->orWhereRaw("(tf.remark IS NOT NULL AND TRIM(tf.remark) <> '')");
                        });

                    if ($request->filled('course_id')) {
                        $sub->where('t.course_master_pk', $request->course_id);
                    }
                })
                ->orderBy('f.full_name')
                // Deterministic tie-break so faculty sharing a name keep a stable order.
                ->orderBy('f.pk')
                ->get();
    }

    public function getTopicsForCourse(Request $request)
    {
        try {
            $request->validate([
                'course_id' => 'required|integer'
            ]);

            // Topic list for one course: reference data, identical for every viewer.
            $topics = FeedbackReportCache::remember(
                'topics:course:' . (int) $request->course_id,
                FeedbackReportCache::TTL_LOOKUP,
                fn () => DB::table('timetable')
                    ->where('course_master_pk', $request->course_id)
                    ->whereNotNull('subject_topic')
                    ->where('subject_topic', '!=', '')
                    ->select('subject_topic')
                    ->distinct()
                    ->orderBy('subject_topic')
                    ->get()
                    ->pluck('subject_topic')
            );

            return response()->json([
                'success' => true,
                'topics' => $topics
            ]);
        } catch (\Exception $e) {
            \Log::error('Error in getTopicsForCourse: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function exportDatabase(Request $request)
    {
        try {
            $validated = $request->validate([
                'course_id'    => 'nullable|integer',
                'export_type'  => 'required|in:excel,csv,pdf',
                'faculty_id'   => 'nullable|integer',
                'topic_value'  => 'nullable|string',
                'cond_field'   => 'nullable|string|in:content,presentation',
                'cond_operator' => 'nullable|string|in:>=,<=,>,<,=',
                'cond_value'   => 'nullable|numeric|min:0|max:100',
            ]);

            $data = $this->baseDatabaseQuery($request)->get();

            $exportData = $data->map(function ($item, $index) {
                return [
                    'S.No.' => $index + 1,
                    'Faculty Name' => $item->faculty_name,
                    'Course Name' => $item->course_name,
                    'Faculty Address' => ($item->faculty_address ?? 'N/A') .
                        ($item->faculty_email ? "\n" . $item->faculty_email : ''),

                    'Topic' => $item->subject_topic,

                    'Content (%)' => $item->avg_content_percent === null ? 'N/A' : number_format($item->avg_content_percent, 2),
                    'Presentation (%)' => $item->avg_presentation_percent === null ? 'N/A' : number_format($item->avg_presentation_percent, 2),

                    'No. of Participants' => $item->participant_count,
                    'Session Date' => \Carbon\Carbon::parse($item->session_date)->format('d-m-Y'),
                    'Comments' => $item->all_comments ?: 'No comments',
                ];
            });

            return response()->json([
                'success'  => true,
                'data'     => $exportData,
                'filename' => 'feedback_database_' . now()->format('Y_m_d_H_i_s'),
            ]);
        } catch (\Exception $e) {

            \Log::error('Error in exportDatabase', [
                'message' => $e->getMessage(),
                'trace'   => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'error'   => 'Export failed. Please try again.',
            ], 500);
        }
    }

    /**
     * Shared payload for Feedback Database print / PDF / Excel (mess-style reports).
     */
    private function buildFeedbackDatabaseExportContext(Request $request): array
    {
        $request->validate([
            'course_id'    => 'nullable|integer',
            'faculty_id'   => 'nullable|integer',
            'topic_value'  => 'nullable|string',
            'search_term'  => 'nullable|string|max:200',
            'cond_field'   => 'nullable|string|in:content,presentation',
            'cond_operator' => 'nullable|string|in:>=,<=,>,<,=',
            'cond_value'   => 'nullable|numeric|min:0|max:100',
        ]);

        DB::statement("SET SESSION group_concat_max_len = 1000000;");

        $data = $this->baseDatabaseQuery($request)->get();

        $program = $request->filled('course_id')
            ? (DB::table('course_master')->where('pk', $request->course_id)->value('course_name') ?? '—')
            : 'All Programs';

        $scope = 'All records';
        $scopeParts = [];
        if ($request->filled('faculty_id')) {
            $fname = DB::table('faculty_master')->where('pk', $request->faculty_id)->value('full_name');
            $scopeParts[] = 'Faculty: ' . ($fname ?? '—');
        }
        if ($request->filled('topic_value')) {
            $scopeParts[] = 'Topic: ' . $request->topic_value;
        }
        if ($request->filled('search_term')) {
            $scopeParts[] = 'Search: "' . $request->search_term . '"';
        }
        if ($request->filled('cond_field') && $request->filled('cond_value')) {
            $scopeParts[] = ucfirst($request->cond_field) . ' ' . ($request->cond_operator ?? '>=') . ' ' . $request->cond_value . '%';
        }
        if (!empty($scopeParts)) {
            $scope = implode(' | ', $scopeParts);
        }

        $rows = [];
        foreach ($data as $index => $item) {
            $addr = $item->faculty_address ?? 'N/A';
            $emailLine = !empty($item->faculty_email) ? ("\n" . $item->faculty_email) : '';
            $rows[] = [
                's_no' => $index + 1,
                'faculty_name' => $item->faculty_name,
                'course_name' => $item->course_name,
                'faculty_address' => $addr . $emailLine,
                'topic' => $item->subject_topic ?? '—',
                'content_pct' => $item->avg_content_percent === null ? 'N/A' : number_format((float) $item->avg_content_percent, 2),
                'presentation_pct' => $item->avg_presentation_percent === null ? 'N/A' : number_format((float) $item->avg_presentation_percent, 2),
                'participants' => (int) $item->participant_count,
                'session_date' => Carbon::parse($item->session_date)->format('d-m-Y'),
                'comments' => $item->all_comments ? str_replace(' | ', "\n", $item->all_comments) : '—',
            ];
        }

        // Determine visible columns based on request
        // Column indices: 0=S.No, 1=Faculty, 2=Course, 3=Address, 4=Topic, 5=Content, 6=Presentation, 7=Participants, 8=Date, 9=Comments
        $allColumnKeys = ['s_no', 'faculty_name', 'course_name', 'faculty_address', 'topic', 'content_pct', 'presentation_pct', 'participants', 'session_date', 'comments'];
        $visibleKeys = $allColumnKeys; // default: all visible

        if ($request->filled('visible_columns')) {
            $visibleIndices = array_map('intval', explode(',', $request->visible_columns));
            $visibleKeys = [];
            foreach ($visibleIndices as $idx) {
                if (isset($allColumnKeys[$idx])) {
                    $visibleKeys[] = $allColumnKeys[$idx];
                }
            }
        }

        // Filter rows to only visible columns
        $filteredRows = array_map(function ($row) use ($visibleKeys) {
            return array_intersect_key($row, array_flip($visibleKeys));
        }, $rows);

        return [
            'rows' => $filteredRows,
            'all_rows' => $rows,
            'visible_keys' => $visibleKeys,
            'filters' => [
                'program' => $program,
                'scope' => $scope,
            ],
            'record_count' => count($rows),
            'export_date' => now()->format('d-m-Y H:i'),
        ];
    }

    public function printFeedbackDatabase(Request $request)
    {
        try {
            $ctx = $this->buildFeedbackDatabaseExportContext($request);

            return view('admin.feedback.feedback_database_export', array_merge($ctx, ['mode' => 'print']));
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->route('admin.feedback.database')->with(
                'error',
                'Select a program on the Feedback Database page, then use Print, PDF, or Excel.'
            );
        } catch (\Exception $e) {
            \Log::error('printFeedbackDatabase: ' . $e->getMessage());

            return redirect()->route('admin.feedback.database')->with('error', 'Could not open the print view.');
        }
    }

    public function exportFeedbackDatabasePdf(Request $request)
    {
        try {
            $ctx = $this->buildFeedbackDatabaseExportContext($request);

            $pdf = Pdf::loadView('admin.feedback.feedback_database_export', array_merge($ctx, ['mode' => 'pdf']))
                ->setPaper('A4', 'landscape')
                ->setOptions([
                    'defaultFont' => 'sans-serif',
                    'isHtml5ParserEnabled' => true,
                    'isRemoteEnabled' => false,
                    'dpi' => 96,
                    'margin_top' => 8,
                    'margin_right' => 8,
                    'margin_bottom' => 8,
                    'margin_left' => 8,
                ]);

            return $pdf->download('feedback_database_' . date('Y-m-d_His') . '.pdf');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->route('admin.feedback.database')->with(
                'error',
                'Select a program on the Feedback Database page, then download PDF again.'
            );
        } catch (\Exception $e) {
            \Log::error('exportFeedbackDatabasePdf: ' . $e->getMessage());

            return redirect()->route('admin.feedback.database')->with('error', 'PDF export failed.');
        }
    }

    public function exportFeedbackDatabaseExcel(Request $request)
    {
        try {
            $ctx = $this->buildFeedbackDatabaseExportContext($request);

            return Excel::download(
                new FeedbackDatabaseExport(
                    $ctx['rows'],
                    $ctx['filters'],
                    $ctx['export_date'],
                    $ctx['record_count'],
                    $ctx['visible_keys']
                ),
                'feedback_database_' . now()->format('Y-m-d_H-i') . '.xlsx'
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->route('admin.feedback.database')->with(
                'error',
                'Select a program on the Feedback Database page, then export Excel again.'
            );
        } catch (\Exception $e) {
            \Log::error('exportFeedbackDatabaseExcel: ' . $e->getMessage());

            return redirect()->route('admin.feedback.database')->with('error', 'Excel export failed.');
        }
    }


    // private function getDatabaseQuery(Request $request)
    // {
    //     $query = DB::table('topic_feedback as tf')
    //         ->select([
    //             'f.pk as faculty_id',
    //             'f.full_name as faculty_name',
    //             'f.email_id as faculty_email',
    //             DB::raw('IFNULL(f.Permanent_Address, "N/A") as faculty_address'),
    //             'c.course_name',
    //             't.subject_topic',
    //             DB::raw('AVG(tf.content) * 20 as avg_content_percent'),
    //             DB::raw('AVG(tf.presentation) * 20 as avg_presentation_percent'),
    //             DB::raw('COUNT(DISTINCT tf.student_master_pk) as participant_count'),
    //             DB::raw('DATE(t.START_DATE) as session_date'),
    //             DB::raw('GROUP_CONCAT(DISTINCT tf.remark SEPARATOR " | ") as all_comments')
    //         ])
    //         ->join('timetable as t', 'tf.timetable_pk', '=', 't.pk')
    //         ->join('faculty_master as f', 't.faculty_master', '=', 'f.pk')
    //         ->join('course_master as c', 't.course_master_pk', '=', 'c.pk')
    //         ->where('t.course_master_pk', $request->course_id);

    //     // Apply filters
    //     if ($request->filled('search_param')) {
    //         if ($request->search_param === 'faculty' && $request->filled('faculty_id')) {
    //             $query->where('f.pk', $request->faculty_id);
    //         } elseif ($request->search_param === 'topic' && $request->filled('topic_value')) {
    //             $query->where('t.subject_topic', 'like', "%{$request->topic_value}%");
    //         }
    //     }

    //     $query->groupBy(
    //         'f.pk',
    //         'f.full_name',
    //         'f.email_id',
    //         'f.Residence_address',
    //         'f.Permanent_Address',
    //         'c.course_name',
    //         't.subject_topic',
    //         't.START_DATE'
    //     )
    //         ->orderBy('t.START_DATE', 'DESC');

    //     return $query;
    // }

    /**
     * Course ids matching the Faculty Average course-type filter.
     *
     * Must stay byte-for-byte equivalent to the course-type predicate applied to the main
     * query in showFacultyAverage() — archived: end_date < today; current/default: end_date
     * IS NULL OR end_date >= today. It exists only so the optimiser can eliminate courses by
     * primary key instead of evaluating a non-indexable date expression per feedback row.
     *
     * Deliberately does NOT filter on active_inactive: the dropdown list ($programs) does,
     * and borrowing it here made the screen disagree with its own exports.
     *
     * @return array<int, int|string>
     */
    private function facultyAverageCourseIdsForType(string $courseType): array
    {
        return DB::table('course_master')
            ->when(
                $courseType === 'archived',
                fn ($q) => $q->whereDate('end_date', '<', Carbon::today()),
                fn ($q) => $q->where(function ($q2) {
                    $q2->whereNull('end_date')
                        ->orWhereDate('end_date', '>=', Carbon::today());
                })
            )
            ->pluck('pk')
            ->all();
    }

    public function showFacultyAverage(Request $request)
    {
        // Get filter parameters with defaults
        $programName = $request->input('program_name');
        $facultyName = $request->input('faculty_name');
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        $courseType = $request->input('course_type', 'current');

        // 1. Get programs from course_master table
        $currentDate = now()->toDateString();

        // Fetch programs based on selected course type
        $programsQuery = DB::table('course_master')
            ->where('active_inactive', 1)
            ->when($courseType === 'current', function ($q) use ($currentDate) {
                $q->where(function ($q2) use ($currentDate) {
                    $q2->whereNull('end_date')
                        ->orWhereDate('end_date', '>=', $currentDate);
                });
            })
            ->when($courseType === 'archived', function ($q) use ($currentDate) {
                $q->whereDate('end_date', '<', $currentDate);
            })
            ->orderBy('course_name');

        $this->applyFeedbackReportCourseScopeOnPrograms($programsQuery);

        $programs = $programsQuery->pluck('course_name', 'pk');

        // Default fallback if no programs found
        if ($programs->isEmpty()) {
            $programs = collect([]); // Empty collection instead of dummy data
        }

        if ($this->isFacultySessionFeedbackReport() && ! $request->filled('program_name')) {
            $defaultProgram = $this->defaultProgramIdForFacultyReport($courseType);
            if ($defaultProgram && $programs->has($defaultProgram)) {
                $programName = $defaultProgram;
            }
        }

        // 2. Get faculties from faculty_master
        $faculties = DB::table('faculty_master')
            ->select('full_name as name', 'pk')
            ->orderBy('full_name')
            ->pluck('name', 'pk');

        if ($faculties->isEmpty()) {
            // Fallback: Get faculty names from topic_feedback faculty_pk
            $faculties = DB::table('topic_feedback as tf')
                ->join('faculty_master as fm', 'tf.faculty_pk', '=', 'fm.pk')
                ->select('fm.full_name as name', 'fm.pk')
                ->distinct()
                ->orderBy('fm.full_name')
                ->pluck('name', 'fm.pk');
        }

        // Only set default program if programs exist and none selected
        // IMPORTANT FIX: Check if selected program exists in current programs list
        if (!$programName && !$programs->isEmpty()) {
            $programName = $programs->keys()->first();
        } elseif ($programName && !$programs->has($programName)) {
            // If selected program doesn't exist in current course type, reset it
            $programName = null;
        }

        // 3. Build the main query with CORRECT JOIN
        $query = DB::table('topic_feedback as tf')
            ->join('timetable as tt', 'tf.timetable_pk', '=', 'tt.pk')
            ->join('course_master as cm', 'tt.course_master_pk', '=', 'cm.pk')
            ->join('faculty_master as fm', 'tf.faculty_pk', '=', 'fm.pk')
            ->select(
                'tf.faculty_pk',
                'fm.full_name as faculty_name',
                'tf.topic_name',
                'cm.course_name as program_name',
                'tt.START_DATE as session_date',
                'tt.class_session',
                DB::raw('COUNT(DISTINCT tf.student_master_pk) as participants'),
                // Presentation rating counts
                DB::raw('SUM(CASE WHEN tf.presentation = "5" THEN 1 ELSE 0 END) as presentation_5'),
                DB::raw('SUM(CASE WHEN tf.presentation = "4" THEN 1 ELSE 0 END) as presentation_4'),
                DB::raw('SUM(CASE WHEN tf.presentation = "3" THEN 1 ELSE 0 END) as presentation_3'),
                DB::raw('SUM(CASE WHEN tf.presentation = "2" THEN 1 ELSE 0 END) as presentation_2'),
                DB::raw('SUM(CASE WHEN tf.presentation = "1" THEN 1 ELSE 0 END) as presentation_1'),
                // Content rating counts
                DB::raw('SUM(CASE WHEN tf.content = "5" THEN 1 ELSE 0 END) as content_5'),
                DB::raw('SUM(CASE WHEN tf.content = "4" THEN 1 ELSE 0 END) as content_4'),
                DB::raw('SUM(CASE WHEN tf.content = "3" THEN 1 ELSE 0 END) as content_3'),
                DB::raw('SUM(CASE WHEN tf.content = "2" THEN 1 ELSE 0 END) as content_2'),
                DB::raw('SUM(CASE WHEN tf.content = "1" THEN 1 ELSE 0 END) as content_1')
            )
            ->where('tf.is_submitted', 1)
            // Include remark-only feedback (feedback mode "remark" → NULL ratings). Rows with
            // no rating contribute 0 to the SUM(CASE) counts, so remark-only sessions surface
            // with empty rating distributions (the view renders N/A instead of 0%).
            ->where(function ($q) {
                $q->whereNotNull('tf.content')
                  ->orWhereNotNull('tf.presentation')
                  ->orWhereRaw("(tf.remark IS NOT NULL AND TRIM(tf.remark) <> '')");
            })
            ->groupBy(FeedbackReportGrouping::FACULTY_AVERAGE);

        // Apply filters
        if (!empty($programName)) {
            $this->assertFacultyReportProgramAccess((int) $programName);
            $query->where('cm.pk', $programName);
        } else {
            /*
             * No single program selected, so the only thing narrowing courses is the
             * course-type filter below — and that is a date expression MySQL cannot use an
             * index for, so it reads every feedback row and evaluates the date per row
             * (31,515 rows scanned to return nothing, ~119 ms). Restricting on the matching
             * course ids lets the optimiser eliminate courses through the primary key
             * first — measured 119 ms -> 0.02 ms.
             *
             * The ids are derived from the SAME predicate the main query applies (end_date
             * only), NOT from $programs. $programs additionally requires active_inactive = 1
             * because it populates the dropdown; reusing it here silently added that
             * restriction to the report, so a deactivated course carrying feedback vanished
             * from the screen while exportExcel/exportPdf/printFacultyAverage — which have
             * no such filter — still listed it. Screen and export must agree.
             *
             * Role scope is deliberately not repeated here: applyFeedbackReportCourseScope()
             * is applied to $query immediately below and already constrains the same column.
             *
             * An empty list means no course matches the selected type, so no feedback can
             * qualify either; whereIn([]) correctly yields nothing.
             */
            $query->whereIn('cm.pk', $this->facultyAverageCourseIdsForType($courseType));
        }

        $this->applyFeedbackReportCourseScope($query);

        $currentProgramName = null;
        if (!empty($programName) && $programs->has($programName)) {
            $currentProgramName = $programs[$programName];
        }

        if ($facultyName && $facultyName !== 'All Faculty') {
            $query->where('tf.faculty_pk', $facultyName);
        }

        if ($fromDate) {
            $query->whereDate('tf.created_date', '>=', $fromDate);
        }

        if ($toDate) {
            $query->whereDate('tf.created_date', '<=', $toDate);
        }

        // IMPORTANT FIX: ALWAYS apply course type filter to main query
        if ($courseType === 'archived') {
            $query->whereDate('cm.end_date', '<', Carbon::today());
        } else { // current or default
            $query->where(function ($q) {
                $q->whereNull('cm.end_date')
                    ->orWhereDate('cm.end_date', '>=', Carbon::today());
            });
        }

        // Order by date then by actual start time extracted from class_session
        $query->orderBy('tt.START_DATE', 'asc')
            ->orderByRaw("
              COALESCE(
                  TIME_TO_SEC(STR_TO_DATE(TRIM(SUBSTRING_INDEX(tt.class_session, ' - ', 1)), '%h:%i %p')),
                  86400
              ) ASC
          ");

        // Execute query
        $feedbackData = $query->get();

        // 4. Process each record to calculate percentages
        $processedData = $feedbackData->map(function ($item) {
            // IMPORTANT: Convert counts to integers since they're from SUM() functions
            $presentation_5 = (int)$item->presentation_5;
            $presentation_4 = (int)$item->presentation_4;
            $presentation_3 = (int)$item->presentation_3;
            $presentation_2 = (int)$item->presentation_2;
            $presentation_1 = (int)$item->presentation_1;

            $content_5 = (int)$item->content_5;
            $content_4 = (int)$item->content_4;
            $content_3 = (int)$item->content_3;
            $content_2 = (int)$item->content_2;
            $content_1 = (int)$item->content_1;

            // Calculate presentation percentage
            $presentationWeightedSum =
                (5 * $presentation_5) +
                (4 * $presentation_4) +
                (3 * $presentation_3) +
                (2 * $presentation_2) +
                (1 * $presentation_1);

            $presentationTotal =
                $presentation_5 + $presentation_4 +
                $presentation_3 + $presentation_2 +
                $presentation_1;

            // dynamic max rating used
            $presentationMaxRating = 0;
            if ($presentation_5 > 0) $presentationMaxRating = 5;
            elseif ($presentation_4 > 0) $presentationMaxRating = 4;
            elseif ($presentation_3 > 0) $presentationMaxRating = 3;
            elseif ($presentation_2 > 0) $presentationMaxRating = 2;
            elseif ($presentation_1 > 0) $presentationMaxRating = 1;

            $presentationPercentage = ($presentationTotal > 0 && $presentationMaxRating > 0)
                ? round(($presentationWeightedSum / ($presentationTotal * $presentationMaxRating)) * 100, 2)
                : 0;

            $contentWeightedSum =
                (5 * $content_5) +
                (4 * $content_4) +
                (3 * $content_3) +
                (2 * $content_2) +
                (1 * $content_1);

            $contentTotal =
                $content_5 + $content_4 +
                $content_3 + $content_2 +
                $content_1;

            $contentMaxRating = 0;
            if ($content_5 > 0) $contentMaxRating = 5;
            elseif ($content_4 > 0) $contentMaxRating = 4;
            elseif ($content_3 > 0) $contentMaxRating = 3;
            elseif ($content_2 > 0) $contentMaxRating = 2;
            elseif ($content_1 > 0) $contentMaxRating = 1;

            $contentPercentage = ($contentTotal > 0 && $contentMaxRating > 0)
                ? round(($contentWeightedSum / ($contentTotal * $contentMaxRating)) * 100, 2)
                : 0;

            return [
                'faculty_pk' => $item->faculty_pk,
                'faculty_name' => $item->faculty_name,
                'topic_name' => $item->topic_name,
                'program_name' => $item->program_name,
                'participants' => (int)$item->participants,
                'presentation_percentage' => $presentationPercentage,
                'content_percentage' => $contentPercentage,
                'session_date' => $item->session_date,
                'class_session' => $item->class_session,
                'presentation_counts' => [
                    '5' => $presentation_5,
                    '4' => $presentation_4,
                    '3' => $presentation_3,
                    '2' => $presentation_2,
                    '1' => $presentation_1,
                ],
                'content_counts' => [
                    '5' => $content_5,
                    '4' => $content_4,
                    '3' => $content_3,
                    '2' => $content_2,
                    '1' => $content_1,
                ]
            ];
        });

        return view('admin.feedback.faculty_average', [
            'feedbackData' => $processedData,
            'programs' => $programs,
            'faculties' => $faculties,
            'currentProgram' => $programName,
            'currentProgramName' => $currentProgramName,
            'currentFaculty' => $facultyName,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'courseType' => $courseType,
            'refreshTime' => now()->format('d-M-Y H:i'),
        ]);
    }



    // Add this method for Excel export
    public function exportExcel(Request $request)
    {
        // Get filter parameters
        $programName = $request->input('program_name');
        $facultyName = $request->input('faculty_name');
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        $courseType = $request->input('course_type', 'current');

        $currentDate = now()->toDateString();

        // Get programs for filter display
        $programsQuery = DB::table('course_master')
            ->where('active_inactive', 1)
            ->when($courseType === 'current', function ($q) use ($currentDate) {
                $q->where(function ($q2) use ($currentDate) {
                    $q2->whereNull('end_date')
                        ->orWhereDate('end_date', '>=', $currentDate);
                });
            })
            ->when($courseType === 'archived', function ($q) use ($currentDate) {
                $q->whereDate('end_date', '<', $currentDate);
            })
            ->orderBy('course_name');

        $this->applyFeedbackReportCourseScopeOnPrograms($programsQuery);

        $programs = $programsQuery->pluck('course_name', 'pk');

        // Get faculties
        $faculties = DB::table('faculty_master')
            ->select('full_name as name', 'pk')
            ->orderBy('full_name')
            ->pluck('name', 'pk');

        // Build the query
        $query = DB::table('topic_feedback as tf')
            ->join('timetable as tt', 'tf.timetable_pk', '=', 'tt.pk')
            ->join('course_master as cm', 'tt.course_master_pk', '=', 'cm.pk')
            ->join('faculty_master as fm', 'tf.faculty_pk', '=', 'fm.pk')
            ->select(
                'tf.faculty_pk',
                'fm.full_name as faculty_name',
                'tf.topic_name',
                'cm.course_name as program_name',
                'tt.START_DATE as session_date',
                'tt.class_session',
                DB::raw('COUNT(DISTINCT tf.student_master_pk) as participants'),
                DB::raw('SUM(CASE WHEN tf.presentation = "5" THEN 1 ELSE 0 END) as presentation_5'),
                DB::raw('SUM(CASE WHEN tf.presentation = "4" THEN 1 ELSE 0 END) as presentation_4'),
                DB::raw('SUM(CASE WHEN tf.presentation = "3" THEN 1 ELSE 0 END) as presentation_3'),
                DB::raw('SUM(CASE WHEN tf.presentation = "2" THEN 1 ELSE 0 END) as presentation_2'),
                DB::raw('SUM(CASE WHEN tf.presentation = "1" THEN 1 ELSE 0 END) as presentation_1'),
                DB::raw('SUM(CASE WHEN tf.content = "5" THEN 1 ELSE 0 END) as content_5'),
                DB::raw('SUM(CASE WHEN tf.content = "4" THEN 1 ELSE 0 END) as content_4'),
                DB::raw('SUM(CASE WHEN tf.content = "3" THEN 1 ELSE 0 END) as content_3'),
                DB::raw('SUM(CASE WHEN tf.content = "2" THEN 1 ELSE 0 END) as content_2'),
                DB::raw('SUM(CASE WHEN tf.content = "1" THEN 1 ELSE 0 END) as content_1')
            )
            ->where('tf.is_submitted', 1)
            // Include remark-only feedback (feedback mode "remark" → NULL ratings). Rows with
            // no rating contribute 0 to the SUM(CASE) counts, so remark-only sessions surface
            // with empty rating distributions (the view renders N/A instead of 0%).
            ->where(function ($q) {
                $q->whereNotNull('tf.content')
                  ->orWhereNotNull('tf.presentation')
                  ->orWhereRaw("(tf.remark IS NOT NULL AND TRIM(tf.remark) <> '')");
            })
            ->groupBy(FeedbackReportGrouping::FACULTY_AVERAGE);

        // Apply filters
        if (!empty($programName)) {
            $this->assertFacultyReportProgramAccess((int) $programName);
            $query->where('cm.pk', $programName);
        }

        $this->applyFeedbackReportCourseScope($query);

        if ($facultyName && $facultyName !== 'All Faculty') {
            $query->where('tf.faculty_pk', $facultyName);
        }

        if ($fromDate) {
            $query->whereDate('tf.created_date', '>=', $fromDate);
        }

        if ($toDate) {
            $query->whereDate('tf.created_date', '<=', $toDate);
        }

        // Apply course type filter
        if ($courseType === 'archived') {
            $query->whereDate('cm.end_date', '<', $currentDate);
        } else {
            $query->where(function ($q) use ($currentDate) {
                $q->whereNull('cm.end_date')
                    ->orWhereDate('cm.end_date', '>=', $currentDate);
            });
        }

        // Get data
        $feedbackData = $query->get();

        // Process the data
        $processedData = $feedbackData->map(function ($item) {
            $presentation_5 = (int)$item->presentation_5;
            $presentation_4 = (int)$item->presentation_4;
            $presentation_3 = (int)$item->presentation_3;
            $presentation_2 = (int)$item->presentation_2;
            $presentation_1 = (int)$item->presentation_1;
            $content_5 = (int)$item->content_5;
            $content_4 = (int)$item->content_4;
            $content_3 = (int)$item->content_3;
            $content_2 = (int)$item->content_2;
            $content_1 = (int)$item->content_1;

            // Calculate presentation percentage
            $presentationWeightedSum = (5 * $presentation_5) + (4 * $presentation_4) + (3 * $presentation_3) + (2 * $presentation_2) + (1 * $presentation_1);
            $presentationTotal = $presentation_5 + $presentation_4 + $presentation_3 + $presentation_2 + $presentation_1;

            $presentationMaxRating = 0;
            if ($presentation_5 > 0) $presentationMaxRating = 5;
            elseif ($presentation_4 > 0) $presentationMaxRating = 4;
            elseif ($presentation_3 > 0) $presentationMaxRating = 3;
            elseif ($presentation_2 > 0) $presentationMaxRating = 2;
            elseif ($presentation_1 > 0) $presentationMaxRating = 1;

            $presentationPercentage = ($presentationTotal > 0 && $presentationMaxRating > 0)
                ? round(($presentationWeightedSum / ($presentationTotal * $presentationMaxRating)) * 100, 2)
                : 0;

            // Calculate content percentage
            $contentWeightedSum = (5 * $content_5) + (4 * $content_4) + (3 * $content_3) + (2 * $content_2) + (1 * $content_1);
            $contentTotal = $content_5 + $content_4 + $content_3 + $content_2 + $content_1;

            $contentMaxRating = 0;
            if ($content_5 > 0) $contentMaxRating = 5;
            elseif ($content_4 > 0) $contentMaxRating = 4;
            elseif ($content_3 > 0) $contentMaxRating = 3;
            elseif ($content_2 > 0) $contentMaxRating = 2;
            elseif ($content_1 > 0) $contentMaxRating = 1;

            $contentPercentage = ($contentTotal > 0 && $contentMaxRating > 0)
                ? round(($contentWeightedSum / ($contentTotal * $contentMaxRating)) * 100, 2)
                : 0;

            return [
                'faculty_pk' => $item->faculty_pk,
                'faculty_name' => $item->faculty_name,
                'topic_name' => $item->topic_name,
                'program_name' => $item->program_name,
                'participants' => (int)$item->participants,
                'presentation_percentage' => $presentationPercentage,
                'content_percentage' => $contentPercentage,
                'session_date' => $item->session_date,
                'class_session' => $item->class_session,
            ];
        });

        $filters = [
            'program_name' => $programName,
            'faculty_name' => $facultyName,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'course_type' => $courseType,
        ];

        $filename = 'faculty_feedback_average_' . now()->format('Y-m-d_His') . '.xlsx';

        return Excel::download(new FacultyFeedback_AvgExport($filters, $processedData, $programs, $faculties), $filename);
    }

    // Add this method for PDF export
    public function exportPdf(Request $request)
    {
        // Get filter parameters
        $programName = $request->input('program_name');
        $facultyName = $request->input('faculty_name');
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        $courseType = $request->input('course_type', 'current');

        $currentDate = now()->toDateString();

        // 1. Get programs for filter display (same as showFacultyAverage)
        $programsQuery = DB::table('course_master')
            ->where('active_inactive', 1)
            ->when($courseType === 'current', function ($q) use ($currentDate) {
                $q->where(function ($q2) use ($currentDate) {
                    $q2->whereNull('end_date')
                        ->orWhereDate('end_date', '>=', $currentDate);
                });
            })
            ->when($courseType === 'archived', function ($q) use ($currentDate) {
                $q->whereDate('end_date', '<', $currentDate);
            })
            ->orderBy('course_name');

        $this->applyFeedbackReportCourseScopeOnPrograms($programsQuery);

        $programs = $programsQuery->pluck('course_name', 'pk');

        // 2. Get faculties (same as showFacultyAverage)
        $faculties = DB::table('faculty_master')
            ->select('full_name as name', 'pk')
            ->orderBy('full_name')
            ->pluck('name', 'pk');

        if ($faculties->isEmpty()) {
            $faculties = DB::table('topic_feedback as tf')
                ->join('faculty_master as fm', 'tf.faculty_pk', '=', 'fm.pk')
                ->select('fm.full_name as name', 'fm.pk')
                ->distinct()
                ->orderBy('fm.full_name')
                ->pluck('name', 'fm.pk');
        }

        // 3. Build the main query (EXACT same as showFacultyAverage)
        $query = DB::table('topic_feedback as tf')
            ->join('timetable as tt', 'tf.timetable_pk', '=', 'tt.pk')
            ->join('course_master as cm', 'tt.course_master_pk', '=', 'cm.pk')
            ->join('faculty_master as fm', 'tf.faculty_pk', '=', 'fm.pk')
            ->select(
                'tf.faculty_pk',
                'fm.full_name as faculty_name',
                'tf.topic_name',
                'cm.course_name as program_name',
                'tt.START_DATE as session_date',
                'tt.class_session',
                DB::raw('COUNT(DISTINCT tf.student_master_pk) as participants'),
                // Presentation rating counts
                DB::raw('SUM(CASE WHEN tf.presentation = "5" THEN 1 ELSE 0 END) as presentation_5'),
                DB::raw('SUM(CASE WHEN tf.presentation = "4" THEN 1 ELSE 0 END) as presentation_4'),
                DB::raw('SUM(CASE WHEN tf.presentation = "3" THEN 1 ELSE 0 END) as presentation_3'),
                DB::raw('SUM(CASE WHEN tf.presentation = "2" THEN 1 ELSE 0 END) as presentation_2'),
                DB::raw('SUM(CASE WHEN tf.presentation = "1" THEN 1 ELSE 0 END) as presentation_1'),
                // Content rating counts
                DB::raw('SUM(CASE WHEN tf.content = "5" THEN 1 ELSE 0 END) as content_5'),
                DB::raw('SUM(CASE WHEN tf.content = "4" THEN 1 ELSE 0 END) as content_4'),
                DB::raw('SUM(CASE WHEN tf.content = "3" THEN 1 ELSE 0 END) as content_3'),
                DB::raw('SUM(CASE WHEN tf.content = "2" THEN 1 ELSE 0 END) as content_2'),
                DB::raw('SUM(CASE WHEN tf.content = "1" THEN 1 ELSE 0 END) as content_1')
            )
            ->where('tf.is_submitted', 1)
            // Include remark-only feedback (feedback mode "remark" → NULL ratings). Rows with
            // no rating contribute 0 to the SUM(CASE) counts, so remark-only sessions surface
            // with empty rating distributions (the view renders N/A instead of 0%).
            ->where(function ($q) {
                $q->whereNotNull('tf.content')
                  ->orWhereNotNull('tf.presentation')
                  ->orWhereRaw("(tf.remark IS NOT NULL AND TRIM(tf.remark) <> '')");
            })
            ->groupBy(FeedbackReportGrouping::FACULTY_AVERAGE);

        // Apply filters (EXACT same as showFacultyAverage)
        if (!empty($programName)) {
            $this->assertFacultyReportProgramAccess((int) $programName);
            $query->where('cm.pk', $programName);
        }

        $this->applyFeedbackReportCourseScope($query);

        $currentProgramName = null;
        if (!empty($programName) && $programs->has($programName)) {
            $currentProgramName = $programs[$programName];
        }

        if ($facultyName && $facultyName !== 'All Faculty') {
            $query->where('tf.faculty_pk', $facultyName);
        }

        if ($fromDate) {
            $query->whereDate('tf.created_date', '>=', $fromDate);
        }

        if ($toDate) {
            $query->whereDate('tf.created_date', '<=', $toDate);
        }

        // Apply course type filter (EXACT same as showFacultyAverage)
        if ($courseType === 'archived') {
            $query->whereDate('cm.end_date', '<', Carbon::today());
        } else { // current or default
            $query->where(function ($q) {
                $q->whereNull('cm.end_date')
                    ->orWhereDate('cm.end_date', '>=', Carbon::today());
            });
        }

        // Order by date then by actual start time extracted from class_session
        $query->orderBy('tt.START_DATE', 'asc')
            ->orderByRaw("
              COALESCE(
                  TIME_TO_SEC(STR_TO_DATE(TRIM(SUBSTRING_INDEX(tt.class_session, ' - ', 1)), '%h:%i %p')),
                  86400
              ) ASC
          ");

        // Execute query
        $feedbackData = $query->get();

        // Process each record to calculate percentages (EXACT same as showFacultyAverage)
        $processedData = $feedbackData->map(function ($item) {
            $presentation_5 = (int)$item->presentation_5;
            $presentation_4 = (int)$item->presentation_4;
            $presentation_3 = (int)$item->presentation_3;
            $presentation_2 = (int)$item->presentation_2;
            $presentation_1 = (int)$item->presentation_1;

            $content_5 = (int)$item->content_5;
            $content_4 = (int)$item->content_4;
            $content_3 = (int)$item->content_3;
            $content_2 = (int)$item->content_2;
            $content_1 = (int)$item->content_1;

            // Calculate presentation percentage
            $presentationWeightedSum =
                (5 * $presentation_5) +
                (4 * $presentation_4) +
                (3 * $presentation_3) +
                (2 * $presentation_2) +
                (1 * $presentation_1);

            $presentationTotal =
                $presentation_5 + $presentation_4 +
                $presentation_3 + $presentation_2 +
                $presentation_1;

            // dynamic max rating used
            $presentationMaxRating = 0;
            if ($presentation_5 > 0) $presentationMaxRating = 5;
            elseif ($presentation_4 > 0) $presentationMaxRating = 4;
            elseif ($presentation_3 > 0) $presentationMaxRating = 3;
            elseif ($presentation_2 > 0) $presentationMaxRating = 2;
            elseif ($presentation_1 > 0) $presentationMaxRating = 1;

            $presentationPercentage = ($presentationTotal > 0 && $presentationMaxRating > 0)
                ? round(($presentationWeightedSum / ($presentationTotal * $presentationMaxRating)) * 100, 2)
                : 0;

            $contentWeightedSum =
                (5 * $content_5) +
                (4 * $content_4) +
                (3 * $content_3) +
                (2 * $content_2) +
                (1 * $content_1);

            $contentTotal =
                $content_5 + $content_4 +
                $content_3 + $content_2 +
                $content_1;

            $contentMaxRating = 0;
            if ($content_5 > 0) $contentMaxRating = 5;
            elseif ($content_4 > 0) $contentMaxRating = 4;
            elseif ($content_3 > 0) $contentMaxRating = 3;
            elseif ($content_2 > 0) $contentMaxRating = 2;
            elseif ($content_1 > 0) $contentMaxRating = 1;

            $contentPercentage = ($contentTotal > 0 && $contentMaxRating > 0)
                ? round(($contentWeightedSum / ($contentTotal * $contentMaxRating)) * 100, 2)
                : 0;

            return [
                'faculty_name' => $item->faculty_name,
                'topic_name' => $item->topic_name,
                'program_name' => $item->program_name,
                'participants' => (int)$item->participants,
                'presentation_percentage' => $presentationPercentage,
                'content_percentage' => $contentPercentage,
                'session_date' => $item->session_date,
                'class_session' => $item->class_session,
            ];
        });

        // Prepare data for PDF view
        $data = [
            'feedbackData' => $processedData,
            'programs' => $programs,
            'faculties' => $faculties,
            'currentProgram' => $programName,
            'currentProgramName' => $currentProgramName,
            'currentFaculty' => $facultyName,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'courseType' => $courseType,
        ];

        $pdf = Pdf::loadView('admin.feedback.faculty_average_export', $data);
        $pdf->setPaper('A4', 'landscape');

        $filename = 'faculty_feedback_average_' . now()->format('Y-m-d_His') . '.pdf';

        return $pdf->download($filename);
    }

    /**
     * Print Faculty Feedback Average – opens LBSNAA-themed view in a new tab.
     */
    public function printFacultyAverage(Request $request)
    {
        try {
            $programName = $request->input('program_name');
            $facultyName = $request->input('faculty_name');
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');
            $courseType = $request->input('course_type', 'current');
            $currentDate = now()->toDateString();

            $programsQuery = DB::table('course_master')
                ->where('active_inactive', 1)
                ->when($courseType === 'current', fn($q) => $q->where(fn($q2) => $q2->whereNull('end_date')->orWhereDate('end_date', '>=', $currentDate)))
                ->when($courseType === 'archived', fn($q) => $q->whereDate('end_date', '<', $currentDate))
                ->orderBy('course_name');
            $this->applyFeedbackReportCourseScopeOnPrograms($programsQuery);
            $programs = $programsQuery->pluck('course_name', 'pk');

            $faculties = DB::table('faculty_master')->select('full_name as name', 'pk')->orderBy('full_name')->pluck('name', 'pk');
            if ($faculties->isEmpty()) {
                $faculties = DB::table('topic_feedback as tf')
                    ->join('faculty_master as fm', 'tf.faculty_pk', '=', 'fm.pk')
                    ->select('fm.full_name as name', 'fm.pk')->distinct()->orderBy('fm.full_name')->pluck('name', 'fm.pk');
            }

            $query = DB::table('topic_feedback as tf')
                ->join('timetable as tt', 'tf.timetable_pk', '=', 'tt.pk')
                ->join('course_master as cm', 'tt.course_master_pk', '=', 'cm.pk')
                ->join('faculty_master as fm', 'tf.faculty_pk', '=', 'fm.pk')
                ->select(
                    'tf.faculty_pk', 'fm.full_name as faculty_name', 'tf.topic_name',
                    'cm.course_name as program_name', 'tt.START_DATE as session_date', 'tt.class_session',
                    DB::raw('COUNT(DISTINCT tf.student_master_pk) as participants'),
                    DB::raw('SUM(CASE WHEN tf.presentation = "5" THEN 1 ELSE 0 END) as presentation_5'),
                    DB::raw('SUM(CASE WHEN tf.presentation = "4" THEN 1 ELSE 0 END) as presentation_4'),
                    DB::raw('SUM(CASE WHEN tf.presentation = "3" THEN 1 ELSE 0 END) as presentation_3'),
                    DB::raw('SUM(CASE WHEN tf.presentation = "2" THEN 1 ELSE 0 END) as presentation_2'),
                    DB::raw('SUM(CASE WHEN tf.presentation = "1" THEN 1 ELSE 0 END) as presentation_1'),
                    DB::raw('SUM(CASE WHEN tf.content = "5" THEN 1 ELSE 0 END) as content_5'),
                    DB::raw('SUM(CASE WHEN tf.content = "4" THEN 1 ELSE 0 END) as content_4'),
                    DB::raw('SUM(CASE WHEN tf.content = "3" THEN 1 ELSE 0 END) as content_3'),
                    DB::raw('SUM(CASE WHEN tf.content = "2" THEN 1 ELSE 0 END) as content_2'),
                    DB::raw('SUM(CASE WHEN tf.content = "1" THEN 1 ELSE 0 END) as content_1')
                )
                ->where('tf.is_submitted', 1)
                // Include remark-only feedback (feedback mode "remark" → NULL ratings).
                ->where(function ($q) {
                    $q->whereNotNull('tf.content')
                      ->orWhereNotNull('tf.presentation')
                      ->orWhereRaw("(tf.remark IS NOT NULL AND TRIM(tf.remark) <> '')");
                })
                ->groupBy(FeedbackReportGrouping::FACULTY_AVERAGE);

            if (!empty($programName)) {
                $this->assertFacultyReportProgramAccess((int) $programName);
                $query->where('cm.pk', $programName);
            }
            $this->applyFeedbackReportCourseScope($query);
            $currentProgramName = (!empty($programName) && $programs->has($programName)) ? $programs[$programName] : null;
            if ($facultyName && $facultyName !== 'All Faculty') $query->where('tf.faculty_pk', $facultyName);
            if ($fromDate) $query->whereDate('tf.created_date', '>=', $fromDate);
            if ($toDate) $query->whereDate('tf.created_date', '<=', $toDate);
            if ($courseType === 'archived') {
                $query->whereDate('cm.end_date', '<', Carbon::today());
            } else {
                $query->where(fn($q) => $q->whereNull('cm.end_date')->orWhereDate('cm.end_date', '>=', Carbon::today()));
            }

            // Order by date then by actual start time extracted from class_session
            $query->orderBy('tt.START_DATE', 'asc')
                ->orderByRaw("
                  COALESCE(
                      TIME_TO_SEC(STR_TO_DATE(TRIM(SUBSTRING_INDEX(tt.class_session, ' - ', 1)), '%h:%i %p')),
                      86400
                  ) ASC
              ");

            $feedbackData = $query->get();

            $processedData = $feedbackData->map(function ($item) {
                $p5=(int)$item->presentation_5; $p4=(int)$item->presentation_4; $p3=(int)$item->presentation_3;
                $p2=(int)$item->presentation_2; $p1=(int)$item->presentation_1;
                $c5=(int)$item->content_5; $c4=(int)$item->content_4; $c3=(int)$item->content_3;
                $c2=(int)$item->content_2; $c1=(int)$item->content_1;
                $pT=$p5+$p4+$p3+$p2+$p1; $pW=5*$p5+4*$p4+3*$p3+2*$p2+1*$p1;
                $pM=$p5>0?5:($p4>0?4:($p3>0?3:($p2>0?2:($p1>0?1:0))));
                $pP=($pT>0&&$pM>0)?round(($pW/($pT*$pM))*100,2):0;
                $cT=$c5+$c4+$c3+$c2+$c1; $cW=5*$c5+4*$c4+3*$c3+2*$c2+1*$c1;
                $cM=$c5>0?5:($c4>0?4:($c3>0?3:($c2>0?2:($c1>0?1:0))));
                $cP=($cT>0&&$cM>0)?round(($cW/($cT*$cM))*100,2):0;
                return [
                    'faculty_name'=>$item->faculty_name, 'topic_name'=>$item->topic_name,
                    'program_name'=>$item->program_name, 'participants'=>(int)$item->participants,
                    'presentation_percentage'=>$pP, 'content_percentage'=>$cP,
                    'session_date'=>$item->session_date, 'class_session'=>$item->class_session,
                ];
            });

            return view('admin.feedback.faculty_average_export', [
                'feedbackData' => $processedData,
                'programs' => $programs,
                'faculties' => $faculties,
                'currentProgram' => $programName,
                'currentProgramName' => $currentProgramName,
                'currentFaculty' => $facultyName,
                'fromDate' => $fromDate,
                'toDate' => $toDate,
                'courseType' => $courseType,
                'mode' => 'print',
            ]);
        } catch (\Exception $e) {
            \Log::error('Faculty Average Print Error: ' . $e->getMessage());
            return back()->with('error', 'Error generating print view: ' . $e->getMessage());
        }
    }



    /**
     * Faculty portal: session feedback for logged-in faculty (own feedback, enrolled courses).
     */
    public function facultyPortalIndex(FacultyFeedbackReportService $reportService)
    {
        $reportService->assertFacultyRole();
        

        $facultyPk = $reportService->resolveFacultyPk();
        if (! $facultyPk) {
            return view('admin.feedback.index', [
                'facultyMissing' => true,
                'programs' => collect(),
                'currentProgram' => null,
                'courseType' => 'current',
            ]);
        }

        $courseType = request('course_type', 'current');
        $currentProgram = $reportService->getDefaultProgramId($facultyPk);

        return view('admin.feedback.index', [
            'facultyMissing' => false,
            'programs' => $reportService->getPrograms($facultyPk, $courseType),
            'currentProgram' => $currentProgram,
            'courseType' => $courseType,
        ]);
    }

    public function facultyPortalData(Request $request, FacultyFeedbackReportService $reportService)
    {
        $reportService->assertFacultyRole();

        $facultyPk = $reportService->resolveFacultyPk();
        if (! $facultyPk) {
            return response()->json([
                'success' => false,
                'message' => 'Faculty profile not linked to your account.',
            ], 403);
        }

        $courseType = $request->input('course_type', 'current');
        $filters = $this->portalFiltersFromRequest($request);
        $filters['page'] = $request->input('page', 1);
        $filters['per_page'] = 1;

        $report = $reportService->getPaginatedReport($facultyPk, $filters);
        $programs = $reportService->getPrograms($facultyPk, $courseType);

        $html = view('admin.feedback.partials.portal_results', [
            'feedbackData' => $report['items'],
            'currentPage' => $report['currentPage'],
            'totalPages' => $report['totalPages'],
            'totalRecords' => $report['totalRecords'],
        ])->render();

        return response()->json([
            'success' => true,
            'html' => $html,
            'currentPage' => $report['currentPage'],
            'totalPages' => $report['totalPages'],
            'totalRecords' => $report['totalRecords'],
            'programs' => $programs,
            'refreshTime' => now()->format('d-M-Y H:i'),
        ]);
    }

    public function portalExport(Request $request, FacultyFeedbackReportService $reportService)
    {
        $reportService->assertFacultyRole();

        $viewerFacultyPk = $reportService->resolveFacultyPk();
        if (! $viewerFacultyPk) {
            return response()->json(['success' => false, 'message' => 'Faculty profile not linked.'], 403);
        }

        $filters = $this->portalFiltersFromRequest($request);
        $exportType = $request->input('export_type', 'excel');
        $processedData = $reportService->getExportSpreadsheetRows($viewerFacultyPk, $filters);
        $filterMeta = $reportService->buildPortalExportFiltersMeta($viewerFacultyPk, $filters);

        if ($exportType === 'excel') {
            return $this->exportExcelWithDesign($processedData, $request);
        }

        $pdf = Pdf::loadView('admin.feedback.faculty_feedback_export', [
            'feedbackData' => $processedData,
            'filters' => $filterMeta,
            'export_date' => now()->format('d-M-Y H:i'),
        ])
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'defaultFont' => 'Arial',
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => false,
                // Never true: isPhpEnabled makes the renderer a PHP
                // execution context for the whole view, so any raw block
                // that later appears in an export blade would execute.
                // Page numbers are stamped on the canvas after render
                // instead - see PdfPageNumbers.
                'isPhpEnabled' => false,
                'dpi' => 96,
                'margin_top' => 15,
                'margin_right' => 15,
                'margin_bottom' => 15,
                'margin_left' => 15,
            ]);

        return $pdf->download('my_session_feedback_'.date('Y_m_d').'.pdf');
    }

    public function portalPrint(Request $request, FacultyFeedbackReportService $reportService)
    {
        $reportService->assertFacultyRole();

        $viewerFacultyPk = $reportService->resolveFacultyPk();
        if (! $viewerFacultyPk) {
            return redirect()->route('feedback.get.feedbackList')
                ->with('error', 'Faculty profile not linked to your account.');
        }

        $filters = $this->portalFiltersFromRequest($request);
        $processedData = $reportService->getExportSpreadsheetRows($viewerFacultyPk, $filters);
        $filterMeta = $reportService->buildPortalExportFiltersMeta($viewerFacultyPk, $filters);

        return view('admin.feedback.faculty_feedback_export', [
            'feedbackData' => $processedData,
            'filters' => $filterMeta,
            'export_date' => now()->format('d-M-Y H:i'),
            'mode' => 'print',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function portalFiltersFromRequest(Request $request): array
    {
        return [
            'course_type' => $request->input('course_type', 'current'),
            'program_id' => $request->input('program_id', ''),
            'from_date' => $request->input('from_date', ''),
            'to_date' => $request->input('to_date', ''),
        ];
    }

    /**
     * Confine a /faculty_view query to the logged-in faculty's own feedback.
     *
     * That page is the admin feedback report and is NOT behind
     * EnsureFacultyPortalUser, so the request attributes the session-feedback
     * reports rely on are absent here; the lock is resolved from the session the
     * same way the Timetable Session Report does it. Super Admin is not confined,
     * so the admin view is unchanged.
     *
     * Applied on top of the faculty_name filter rather than instead of it: that
     * filter is a free-text LIKE the viewer can set to any colleague's name, so it
     * cannot serve as the boundary.
     */
    private function applyFacultyViewOwnerScope($query): void
    {
        $lockedFacultyPk = FacultySessionScope::lockedFacultyPk();

        if ($lockedFacultyPk !== null) {
            $query->where('tf.faculty_pk', $lockedFacultyPk);
        }
    }

    /**
     * The name /faculty_view's Faculty Name field is pinned to, or null when the
     * viewer may search freely.
     *
     * Deliberately NOT memoised in a method static: that outlives the request under
     * a persistent worker, and a cached name would then be served to whoever asked
     * next — an admin was handed the previous faculty's name and a read-only field.
     */
    private function facultyViewLockedName(): ?string
    {
        $pk = FacultySessionScope::lockedFacultyPk();

        return $pk !== null
            ? (FacultyMaster::where('pk', $pk)->value('full_name') ?: null)
            : null;
    }

    public function facultyView(Request $request)
    {
        // Handle POST requests (form submissions)
        if ($request->isMethod('post')) {
            // Get all parameters from POST
            $programId = $request->input('program_id');
            $facultyName = $request->input('faculty_name');
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');
            $courseType = $request->input('course_type', 'current');
            $facultyType = $request->input('faculty_type', []);
            $page = $request->input('page', 1);
        } else {
            // GET request (initial load or refresh)
            $programId = $request->input('program_id', '');
            $facultyName = $request->input('faculty_name', '');
            $fromDate = $request->input('from_date', '');
            $toDate = $request->input('to_date', '');
            $courseType = $request->input('course_type', 'current');
            $facultyType = $request->input('faculty_type', []);
            $page = $request->input('page', 1);
        }

        // ?faculty_name[]= reached a LIKE concatenation (PR #334 F-072: was a 500).
        $facultyName = is_scalar($facultyName) ? (string) $facultyName : '';

        // Ensure faculty_type is always an array
        if (is_string($facultyType)) {
            $facultyType = [$facultyType];
        }

        // A faculty viewer searches only themselves. Their own name replaces whatever
        // was submitted, so a colleague's name typed into the field cannot turn the
        // page into a confusing empty result — the query is scoped either way, but
        // the filter should say what it is actually doing.
        $lockedFacultyName = $this->facultyViewLockedName();
        if ($lockedFacultyName !== null) {
            $facultyName = $lockedFacultyName;
        }

        // Get programs based on course type - THIS MUST BE OUTSIDE THE IF/ELSE
        $programsQuery = DB::table('course_master')
            ->select('pk as id', 'course_name', 'active_inactive', 'start_year', 'end_date');

        if ($courseType === 'current') {
            $programsQuery->where('active_inactive', 1)
                ->whereDate('end_date', '>=', Carbon::today());
        } else {
            $programsQuery->where(function ($query) {
                $query->where('active_inactive', 0)
                    ->orWhereDate('end_date', '<', Carbon::today());
            });
        }

        $this->applyFeedbackReportCourseScopeOnPrograms($programsQuery);

        $programs = $programsQuery->orderBy('course_name')
            ->pluck('course_name', 'id');

        if ($programs->isEmpty()) {
            $programs = collect([]);
        }

        // Define faculty types for filter checkboxes
        $facultyTypes = [
            '2' => 'Guest',
            '1' => 'Internal',
        ];

        // Get faculty suggestions - THIS ALSO MUST BE OUTSIDE THE IF/ELSE
        $facultySuggestions = collect();
        if (!empty($facultyType)) {
            $facultyQuery = DB::table('faculty_master')
                ->select('full_name', 'pk', 'faculty_type')
                ->whereIn('faculty_type', $facultyType)
                ->whereNotNull('full_name')
                ->orderBy('full_name');

            if ($facultyName) {
                $facultyQuery->where('full_name', 'LIKE', '%' . $facultyName . '%');
            }

            $facultySuggestions = $facultyQuery->limit(10)->get();
        }

        // Build query for detailed feedback data - ADD class_session TO SELECT
        $query = DB::table('topic_feedback as tf')
            ->join('timetable as tt', 'tf.timetable_pk', '=', 'tt.pk')
            ->join('course_master as cm', 'tt.course_master_pk', '=', 'cm.pk')
            ->join('faculty_master as fm', 'tf.faculty_pk', '=', 'fm.pk')
            ->select(
                'tf.topic_name',
                'cm.pk as program_id',
                'cm.course_name as program_name',
                'cm.active_inactive as program_status',
                'cm.end_date as program_end_date',
                'fm.full_name as faculty_name',
                'tt.faculty_type',
                'tf.faculty_pk',
                'tt.START_DATE',
                'tt.END_DATE',
                'tt.class_session', // ADD THIS - session time column
                'tf.timetable_pk',
                DB::raw('SUM(CASE WHEN tf.content = "5" THEN 1 ELSE 0 END) as content_5'),
                DB::raw('SUM(CASE WHEN tf.content = "4" THEN 1 ELSE 0 END) as content_4'),
                DB::raw('SUM(CASE WHEN tf.content = "3" THEN 1 ELSE 0 END) as content_3'),
                DB::raw('SUM(CASE WHEN tf.content = "2" THEN 1 ELSE 0 END) as content_2'),
                DB::raw('SUM(CASE WHEN tf.content = "1" THEN 1 ELSE 0 END) as content_1'),
                DB::raw('SUM(CASE WHEN tf.presentation = "5" THEN 1 ELSE 0 END) as presentation_5'),
                DB::raw('SUM(CASE WHEN tf.presentation = "4" THEN 1 ELSE 0 END) as presentation_4'),
                DB::raw('SUM(CASE WHEN tf.presentation = "3" THEN 1 ELSE 0 END) as presentation_3'),
                DB::raw('SUM(CASE WHEN tf.presentation = "2" THEN 1 ELSE 0 END) as presentation_2'),
                DB::raw('SUM(CASE WHEN tf.presentation = "1" THEN 1 ELSE 0 END) as presentation_1'),
                DB::raw('COUNT(DISTINCT tf.student_master_pk) as participants'),
                DB::raw('GROUP_CONCAT(DISTINCT CASE 
                WHEN tf.remark IS NOT NULL 
                AND TRIM(tf.remark) != "" 
                THEN tf.remark 
                ELSE NULL 
             END SEPARATOR "|||") as remarks')
            );
        // Include remark-only feedback. Sessions whose per-faculty feedback mode is
        // "remark" (see CalendarController::resolveFacultyFeedbackType / studentFeedback)
        // are captured with NULL content/presentation by design — the student form only
        // renders the remark box, not the rating stars. Requiring both ratings therefore
        // silently dropped all such feedback (e.g. current-course internal faculty). A row
        // now qualifies if it carries any rating OR a non-empty remark.
        $query->where('tf.is_submitted', 1)
              ->where(function ($q) {
                  $q->whereNotNull('tf.content')
                    ->orWhereNotNull('tf.presentation')
                    ->orWhereRaw("(tf.remark IS NOT NULL AND TRIM(tf.remark) <> '')");
              });
        // Group by - ADD class_session to group by
        $query->groupBy(FeedbackReportGrouping::FACULTY_VIEW);

        // Apply filters
        if ($programId && $programId !== '') {
            $this->assertFacultyReportProgramAccess((int) $programId);
            $query->where('cm.pk', $programId);
        }

        if ($facultyName && $facultyName !== 'All Faculty') {
            $query->where('fm.full_name', 'LIKE', '%' . $facultyName . '%');
        }

        // ...then confined to the viewer, if they are a faculty. The name filter
        // above is a free-text LIKE, so it is not a boundary — this is.
        $this->applyFacultyViewOwnerScope($query);

        if (!empty($facultyType)) {
            $query->whereIn('tt.faculty_type', $facultyType);
        }

        if ($fromDate) {
            $query->whereDate('tt.START_DATE', '>=', $fromDate);
        }

        if ($toDate) {
            $query->whereDate('tt.END_DATE', '<=', $toDate);
        }

        // Course type filter
        if ($courseType === 'archived') {
            $query->where(function ($q) {
                $q->where('cm.active_inactive', 0)
                    ->orWhereDate('cm.end_date', '<', Carbon::today());
            });
        } elseif ($courseType === 'current') {
            $query->where('cm.active_inactive', 1)
                ->whereDate('cm.end_date', '>=', Carbon::today());
        }

        // Order by date then by actual start time extracted from class_session
        $query->orderBy('tt.START_DATE', 'asc')
            ->orderByRaw("
              COALESCE(
                  TIME_TO_SEC(STR_TO_DATE(TRIM(SUBSTRING_INDEX(tt.class_session, ' - ', 1)), '%h:%i %p')),
                  86400
              ) ASC
          ");

        // Increase GROUP_CONCAT max length BEFORE getting data
        DB::statement("SET SESSION group_concat_max_len = 1000000;");

        // Get the data
        $feedbackData = $query->get();

        // Process ALL data for display
        $processedData = $feedbackData->map(function ($item) {
            // Convert to integers
            $content_5 = (int)$item->content_5;
            $content_4 = (int)$item->content_4;
            $content_3 = (int)$item->content_3;
            $content_2 = (int)$item->content_2;
            $content_1 = (int)$item->content_1;

            $presentation_5 = (int)$item->presentation_5;
            $presentation_4 = (int)$item->presentation_4;
            $presentation_3 = (int)$item->presentation_3;
            $presentation_2 = (int)$item->presentation_2;
            $presentation_1 = (int)$item->presentation_1;

            $contentWeightedSum =
                (5 * $content_5) +
                (4 * $content_4) +
                (3 * $content_3) +
                (2 * $content_2) +
                (1 * $content_1);

            $contentTotal =
                $content_5 + $content_4 + $content_3 + $content_2 + $content_1;

            // find max rating actually used
            $contentMaxRating = 0;
            if ($content_5 > 0) $contentMaxRating = 5;
            elseif ($content_4 > 0) $contentMaxRating = 4;
            elseif ($content_3 > 0) $contentMaxRating = 3;
            elseif ($content_2 > 0) $contentMaxRating = 2;
            elseif ($content_1 > 0) $contentMaxRating = 1;

            $contentPercentage = ($contentTotal > 0 && $contentMaxRating > 0)
                ? round(($contentWeightedSum / ($contentTotal * $contentMaxRating)) * 100, 2)
                : 0;

            $presentationWeightedSum =
                (5 * $presentation_5) +
                (4 * $presentation_4) +
                (3 * $presentation_3) +
                (2 * $presentation_2) +
                (1 * $presentation_1);

            $presentationTotal =
                $presentation_5 + $presentation_4 + $presentation_3 + $presentation_2 + $presentation_1;

            // find max rating actually used
            $presentationMaxRating = 0;
            if ($presentation_5 > 0) $presentationMaxRating = 5;
            elseif ($presentation_4 > 0) $presentationMaxRating = 4;
            elseif ($presentation_3 > 0) $presentationMaxRating = 3;
            elseif ($presentation_2 > 0) $presentationMaxRating = 2;
            elseif ($presentation_1 > 0) $presentationMaxRating = 1;

            $presentationPercentage = ($presentationTotal > 0 && $presentationMaxRating > 0)
                ? round(($presentationWeightedSum / ($presentationTotal * $presentationMaxRating)) * 100, 2)
                : 0;

            // Process remarks
            // Process remarks - FIXED: Filter out empty/dot remarks
            $remarks = [];
            if (!empty($item->remarks)) {
                $rawRemarks = explode('|||', $item->remarks);
                $remarks = array_filter(array_map('trim', $rawRemarks), function ($remark) {
                    // Filter out empty remarks, single dots, and common placeholders
                    $remark = trim($remark);
                    return !empty($remark) &&
                        $remark !== '.' &&
                        $remark !== '..' &&
                        $remark !== '...' &&
                        $remark !== '-' &&
                        $remark !== '--' &&
                        strlen($remark) > 1; // At least 2 characters
                });
                $remarks = array_unique($remarks);

                // Sort remarks alphabetically or keep in natural order
                sort($remarks);
            }

            // Get faculty type display name
            $facultyTypeMap = [
                '1' => 'Internal',
                '2' => 'Guest',
            ];
            $facultyTypeDisplay = $facultyTypeMap[$item->faculty_type] ?? ucfirst($item->faculty_type);

            // Determine course status
            $courseStatus = 'Archived';
            if ($item->program_status == 1 && Carbon::parse($item->program_end_date)->gte(Carbon::today())) {
                $courseStatus = 'Current';
            }

            // Format date and extract session time
            $startDate = $item->START_DATE ? Carbon::parse($item->START_DATE) : null;
            $formattedStartDate = $startDate ? $startDate->format('d-M-Y') : '';

            // Get session time from class_session column
            $sessionTime = '';
            if (!empty($item->class_session) && trim($item->class_session) !== '') {
                $sessionTime = trim($item->class_session);
                // Clean up common formats
                $sessionTime = str_replace(['08:00 AM - 08:00 PM', '00:00 - 00:00'], '', $sessionTime);
                $sessionTime = trim($sessionTime);

                // If session time is empty after cleaning, don't show it
                if (empty($sessionTime) || $sessionTime === '-') {
                    $sessionTime = '';
                }
            }

            // Prepare time display
            $timeDisplay = '';
            if ($sessionTime) {
                $timeDisplay = "({$sessionTime})";
            }

            return [
                'topic_name' => $item->topic_name ?? '',
                'program_id' => $item->program_id ?? '',
                'program_name' => $item->program_name ?? '',
                'course_status' => $courseStatus,
                'faculty_name' => $item->faculty_name ?? '',
                'faculty_type' => $facultyTypeDisplay,
                'faculty_pk' => $item->faculty_pk ?? '',
                'start_date' => $item->START_DATE ?? '',
                'end_date' => $item->END_DATE ?? '',
                'class_session' => $item->class_session ?? '', // Add class session
                'session_time' => $sessionTime, // Add cleaned session time
                'time_display' => $timeDisplay, // Add formatted time display
                'formatted_start_date' => $formattedStartDate, // Add formatted date
                'timetable_pk' => $item->timetable_pk ?? '',
                'participants' => (int)($item->participants ?? 0),
                'content_counts' => [
                    '5' => $content_5,
                    '4' => $content_4,
                    '3' => $content_3,
                    '2' => $content_2,
                    '1' => $content_1,
                ],
                'presentation_counts' => [
                    '5' => $presentation_5,
                    '4' => $presentation_4,
                    '3' => $presentation_3,
                    '2' => $presentation_2,
                    '1' => $presentation_1,
                ],
                'content_percentage' => $contentPercentage,
                'presentation_percentage' => $presentationPercentage,
                // Whether any numeric rating was collected for this session. Remark-only
                // sessions (feedback mode "remark") have no ratings, so the view shows the
                // remarks and marks the rating table as not applicable instead of "0.00%".
                'has_ratings' => ($contentTotal + $presentationTotal) > 0,
                'remarks' => $remarks,
                'raw_start_date' => $startDate ? $startDate->format('Y-m-d H:i:s') : null, // For sorting
            ];
        });

        // Sort the processed data by date (in case pagination needs it)
        $processedData = $processedData->sortBy('raw_start_date')->values();

        // Paginate the processed array data
        $perPage = 1;
        $currentPage = $page;
        $totalRecords = $processedData->count();
        $totalPages = ceil($totalRecords / $perPage);

        // Ensure current page is valid
        if ($currentPage < 1) {
            $currentPage = 1;
        } elseif ($currentPage > $totalPages && $totalPages > 0) {
            $currentPage = $totalPages;
        }

        // Slice the processed data for the current page
        $currentPageData = $processedData->slice(($currentPage - 1) * $perPage, $perPage)->values();

        // If current page has no data but total records > 0, go to page 1
        if ($currentPageData->isEmpty() && $totalRecords > 0) {
            $currentPage = 1;
            $currentPageData = $processedData->slice(0, $perPage)->values();
        }

        // Return view with ALL necessary variables for both initial load and AJAX
        return view('admin.feedback.faculty_view', [
            'feedbackData' => $currentPageData,
            'currentPage' => $currentPage,
            'totalPages' => $totalPages,
            'totalRecords' => $totalRecords,
            'programs' => $programs,
            'facultyTypes' => $facultyTypes,
            'facultySuggestions' => $facultySuggestions,
            'currentProgram' => $programId,
            'currentFaculty' => $facultyName,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'courseType' => $courseType,
            'selectedFacultyTypes' => $facultyType,
            'refreshTime' => now()->format('d-M-Y H:i'),
            'lockedFacultyName' => $lockedFacultyName,
        ]);
    }


    public function getFacultySuggestions(Request $request)
    {
        // Handle faculty_type parameter - it might be string or array
        $selectedTypes = $request->input('faculty_type', []);
        // ?faculty_name[]= would reach the sha1() key and the LIKE below as an array.
        $searchTerm = is_scalar($request->input('faculty_name')) ? (string) $request->input('faculty_name') : '';

        // Ensure selectedTypes is always an array
        if (is_string($selectedTypes)) {
            $selectedTypes = [$selectedTypes];
        }

        // Validate: keep only allowed values
        $validTypes = array_values(array_filter((array) $selectedTypes, fn($t) => in_array($t, ['1', '2'], true)));

        // Build query from actual session records so suggestions reflect how
        // faculty were scheduled (session-level type on the timetable), matching
        // the report's classification rather than the faculty's global type.
        $query = DB::table('topic_feedback as tf')
            ->join('timetable as tt', 'tf.timetable_pk', '=', 'tt.pk')
            ->join('faculty_master as fm', 'tf.faculty_pk', '=', 'fm.pk')
            ->select('fm.full_name', 'tt.faculty_type')
            ->where('tf.is_submitted', 1)
            ->whereNotNull('fm.full_name')
            ->where('fm.full_name', '!=', '')
            ->groupBy('fm.full_name', 'tt.faculty_type');

        // A faculty viewer's autocomplete offers only their own name — otherwise the
        // control lists every colleague who has feedback, which is a disclosure in
        // itself even though the report behind it is scoped.
        $this->applyFacultyViewOwnerScope($query);

        // Only apply type filter when specific types are requested
        if (!empty($validTypes)) {
            $query->whereIn('tt.faculty_type', $validTypes);
        } else {
            // No type filter — search across Guest (2) and Internal (1)
            $query->whereIn('tt.faculty_type', ['1', '2']);
        }

        if (!empty($searchTerm)) {
            $query->where('fm.full_name', 'LIKE', '%' . $searchTerm . '%');
        }

        // Typeahead: fired on every keystroke, so cache it per (viewer scope, type
        // filter, search term). The viewer scope is part of the key because the query
        // above is narrowed for a faculty viewer — without it an admin's full list was
        // served to a faculty login, and a faculty's single name to admins, for the TTL
        // (PR #334 F-039).
        //
        // The term is hashed rather than normalised. Normalising only the key while the LIKE
        // above still uses the raw term would let " Ravi" and "ravi" — which produce different
        // patterns, '% Ravi%' and '%ravi%' — share one entry, so whichever ran first would serve
        // the other for the whole TTL. Hashing keeps one entry per distinct term and keeps the
        // key safe for every store.
        $viewerScope = FacultySessionScope::lockedFacultyPk() ?? 'all';
        $suggestionKey = 'faculty_suggestions:' . $viewerScope . ':' . implode(',', $validTypes) . ':' . sha1($searchTerm);
        $faculties = FeedbackReportCache::remember(
            $suggestionKey,
            FeedbackReportCache::TTL_SUGGESTIONS,
            fn () => $query->orderBy('fm.full_name')->orderBy('tt.faculty_type')->limit(20)->get()
        );

        // Map faculty types to display names (only Internal and Guest)
        $facultyTypeMap = [
            '1' => 'Internal',
            '2' => 'Guest',
        ];

        $faculties = $faculties->map(function ($faculty) use ($facultyTypeMap) {
            return [
                'full_name' => $faculty->full_name,
                'faculty_type_display' => $facultyTypeMap[$faculty->faculty_type] ?? 'Unknown'
            ];
        });

        return response()->json([
            'success' => true,
            'faculties' => $faculties
        ]);
    }

    public function exportFacultyFeedback(Request $request)
    {
        // Get filter parameters
        $programId = $request->input('program_id');
        $facultyName = is_scalar($v = $request->input('faculty_name')) ? (string) $v : ''; // PR #334 F-072
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        $courseType = $request->input('course_type', 'current');
        $facultyType = $request->input('faculty_type', []);
        $exportType = $request->input('export_type', 'excel');
        if (is_string($facultyType)) {
            $facultyType = [$facultyType];
        }
        if ($lockedFacultyName = $this->facultyViewLockedName()) {
            $facultyName = $lockedFacultyName; // a faculty exports only their own
        }
        $facultyTypeMap = [
            '1' => 'Internal',
            '2' => 'Guest',
        ];

        $query = DB::table('topic_feedback as tf')
            ->join('timetable as tt', 'tf.timetable_pk', '=', 'tt.pk')
            ->join('course_master as cm', 'tt.course_master_pk', '=', 'cm.pk')
            ->join('faculty_master as fm', 'tf.faculty_pk', '=', 'fm.pk')
            ->select(
                'tf.topic_name',
                'cm.pk as program_id',
                'cm.course_name as program_name',
                'cm.active_inactive as program_status',
                'cm.end_date as program_end_date',
                'fm.full_name as faculty_name',
                'tt.faculty_type',
                'tf.faculty_pk',
                'tt.START_DATE',
                'tt.END_DATE',
                'tt.class_session',
                'tf.timetable_pk',
                DB::raw('SUM(CASE WHEN tf.content = "5" THEN 1 ELSE 0 END) as content_5'),
                DB::raw('SUM(CASE WHEN tf.content = "4" THEN 1 ELSE 0 END) as content_4'),
                DB::raw('SUM(CASE WHEN tf.content = "3" THEN 1 ELSE 0 END) as content_3'),
                DB::raw('SUM(CASE WHEN tf.content = "2" THEN 1 ELSE 0 END) as content_2'),
                DB::raw('SUM(CASE WHEN tf.content = "1" THEN 1 ELSE 0 END) as content_1'),
                DB::raw('SUM(CASE WHEN tf.presentation = "5" THEN 1 ELSE 0 END) as presentation_5'),
                DB::raw('SUM(CASE WHEN tf.presentation = "4" THEN 1 ELSE 0 END) as presentation_4'),
                DB::raw('SUM(CASE WHEN tf.presentation = "3" THEN 1 ELSE 0 END) as presentation_3'),
                DB::raw('SUM(CASE WHEN tf.presentation = "2" THEN 1 ELSE 0 END) as presentation_2'),
                DB::raw('SUM(CASE WHEN tf.presentation = "1" THEN 1 ELSE 0 END) as presentation_1'),
                DB::raw('COUNT(DISTINCT tf.student_master_pk) as participants'),
                DB::raw('GROUP_CONCAT(DISTINCT CASE 
                    WHEN tf.remark IS NOT NULL 
                    AND TRIM(tf.remark) != "" 
                    THEN tf.remark 
                    ELSE NULL 
                 END SEPARATOR "|||") as remarks')
            )
            // Match the on-screen report: include remark-only feedback (NULL ratings).
            ->where('tf.is_submitted', 1)
            ->where(function ($q) {
                $q->whereNotNull('tf.content')
                  ->orWhereNotNull('tf.presentation')
                  ->orWhereRaw("(tf.remark IS NOT NULL AND TRIM(tf.remark) <> '')");
            });

        $this->applyFeedbackReportCourseScope($query);

        $query->groupBy(FeedbackReportGrouping::FACULTY_VIEW);

        if ($programId && $programId !== '') {
            $this->assertFacultyReportProgramAccess((int) $programId);
            $query->where('cm.pk', $programId);
        }

        if ($facultyName && $facultyName !== 'All Faculty') {
            $query->where('fm.full_name', 'LIKE', '%' . $facultyName . '%');
        }

        // ...then confined to the viewer, if they are a faculty. The name filter
        // above is a free-text LIKE, so it is not a boundary — this is.
        $this->applyFacultyViewOwnerScope($query);

        if (!empty($facultyType)) {
            $query->whereIn('tt.faculty_type', $facultyType);
        }

        if ($fromDate) {
            $query->whereDate('tt.START_DATE', '>=', $fromDate);
        }

        if ($toDate) {
            $query->whereDate('tt.END_DATE', '<=', $toDate);
        }

        if ($courseType === 'archived') {
            $query->where(function ($q) {
                $q->where('cm.active_inactive', 0)
                    ->orWhereDate('cm.end_date', '<', Carbon::today());
            });
        } elseif ($courseType === 'current') {
            $query->where('cm.active_inactive', 1)
                ->whereDate('cm.end_date', '>=', Carbon::today());
        }
        $query->orderBy('tt.START_DATE', 'asc')
            ->orderByRaw("
              COALESCE(
                  TIME_TO_SEC(STR_TO_DATE(TRIM(SUBSTRING_INDEX(tt.class_session, ' - ', 1)), '%h:%i %p')),
                  86400
              ) ASC
          ");

        DB::statement("SET SESSION group_concat_max_len = 1000000;");

        $feedbackData = $query->get();

        $processedData = $feedbackData->map(function ($item) use ($facultyTypeMap) {
            $content_5 = (int)$item->content_5;
            $content_4 = (int)$item->content_4;
            $content_3 = (int)$item->content_3;
            $content_2 = (int)$item->content_2;
            $content_1 = (int)$item->content_1;

            $presentation_5 = (int)$item->presentation_5;
            $presentation_4 = (int)$item->presentation_4;
            $presentation_3 = (int)$item->presentation_3;
            $presentation_2 = (int)$item->presentation_2;
            $presentation_1 = (int)$item->presentation_1;

            $contentWeightedSum =
                (5 * $content_5) +
                (4 * $content_4) +
                (3 * $content_3) +
                (2 * $content_2) +
                (1 * $content_1);

            $contentTotal =
                $content_5 + $content_4 + $content_3 + $content_2 + $content_1;

            $contentMaxRating = 0;
            if ($content_5 > 0) $contentMaxRating = 5;
            elseif ($content_4 > 0) $contentMaxRating = 4;
            elseif ($content_3 > 0) $contentMaxRating = 3;
            elseif ($content_2 > 0) $contentMaxRating = 2;
            elseif ($content_1 > 0) $contentMaxRating = 1;

            $contentPercentage = ($contentTotal > 0 && $contentMaxRating > 0)
                ? round(($contentWeightedSum / ($contentTotal * $contentMaxRating)) * 100, 2)
                : 0;

            $presentationWeightedSum =
                (5 * $presentation_5) +
                (4 * $presentation_4) +
                (3 * $presentation_3) +
                (2 * $presentation_2) +
                (1 * $presentation_1);

            $presentationTotal =
                $presentation_5 + $presentation_4 + $presentation_3 + $presentation_2 + $presentation_1;

            $presentationMaxRating = 0;
            if ($presentation_5 > 0) $presentationMaxRating = 5;
            elseif ($presentation_4 > 0) $presentationMaxRating = 4;
            elseif ($presentation_3 > 0) $presentationMaxRating = 3;
            elseif ($presentation_2 > 0) $presentationMaxRating = 2;
            elseif ($presentation_1 > 0) $presentationMaxRating = 1;

            $presentationPercentage = ($presentationTotal > 0 && $presentationMaxRating > 0)
                ? round(($presentationWeightedSum / ($presentationTotal * $presentationMaxRating)) * 100, 2)
                : 0;

            $remarks = [];
            if (!empty($item->remarks)) {
                $rawRemarks = explode('|||', $item->remarks);
                $remarks = array_filter(array_map('trim', $rawRemarks), function ($remark) {
                    $remark = trim($remark);
                    return !empty($remark) &&
                        $remark !== '.' &&
                        $remark !== '..' &&
                        $remark !== '...' &&
                        $remark !== '-' &&
                        $remark !== '--' &&
                        strlen($remark) > 1;
                });
                $remarks = array_unique($remarks);

                sort($remarks);
            }
            $facultyTypeDisplay = $facultyTypeMap[$item->faculty_type] ?? ucfirst($item->faculty_type);

            $courseStatus = 'Archived';
            if ($item->program_status == 1 && Carbon::parse($item->program_end_date)->gte(Carbon::today())) {
                $courseStatus = 'Current';
            }

            $startDate = $item->START_DATE ? Carbon::parse($item->START_DATE) : null;
            $lectureDate = $startDate ? $startDate->format('d-M-Y') : '';

            $sessionTime = '';
            if (!empty($item->class_session) && trim($item->class_session) !== '') {
                $sessionTime = trim($item->class_session);
                $sessionTime = str_replace(['08:00 AM - 08:00 PM', '00:00 - 00:00', '00:00 to 00:00'], '', $sessionTime);
                $sessionTime = trim($sessionTime);

                if (empty($sessionTime) || $sessionTime === '-') {
                    $sessionTime = '';
                }
            }

            $timeDisplay = '';
            if ($sessionTime) {
                $timeDisplay = "({$sessionTime})";
            }

            $remarksText = implode("\n", $remarks);

            return [
                'Program Name' => $item->program_name ?? '',
                'Course Status' => $courseStatus,
                'Faculty Name' => $item->faculty_name ?? '',
                'Faculty Type' => $facultyTypeDisplay,
                'Topic' => $item->topic_name ?? '',
                'Lecture Date' => $lectureDate,
                'Time' => $timeDisplay,
                'Total Participants' => (int)($item->participants ?? 0),
                'Content - Excellent' => $content_5,
                'Content - Very Good' => $content_4,
                'Content - Good' => $content_3,
                'Content - Average' => $content_2,
                'Content - Below Average' => $content_1,
                'Content Percentage' => $contentPercentage > 0 ? number_format($contentPercentage, 2) . '%' : 'N/A',
                'Presentation - Excellent' => $presentation_5,
                'Presentation - Very Good' => $presentation_4,
                'Presentation - Good' => $presentation_3,
                'Presentation - Average' => $presentation_2,
                'Presentation - Below Average' => $presentation_1,
                'Presentation Percentage' => $presentationPercentage > 0 ? number_format($presentationPercentage, 2) . '%' : 'N/A',
                'Remarks' => $remarksText,
                'Raw Start Date' => $startDate ? $startDate->format('Y-m-d H:i:s') : null, // For sorting
            ];
        })->toArray();

        usort($processedData, function ($a, $b) {
            $dateA = $a['Raw Start Date'] ? strtotime($a['Raw Start Date']) : 0;
            $dateB = $b['Raw Start Date'] ? strtotime($b['Raw Start Date']) : 0;
            return $dateA <=> $dateB;
        });

        foreach ($processedData as &$item) {
            unset($item['Raw Start Date']);
        }

        if ($exportType === 'excel') {
            return $this->exportExcelWithDesign($processedData, $request);
        } else {
            $programName = 'All Programs';
            if ($programId) {
                $program = DB::table('course_master')->where('pk', $programId)->first();
                $programName = $program ? $program->course_name : 'All Programs';
            }

            $facultyTypeDisplay = 'All Types';
            if (!empty($facultyType)) {
                if (count($facultyType) === 2) {
                    $facultyTypeDisplay = 'All Types';
                } else {
                    $facultyTypeDisplay = in_array('1', $facultyType) ? 'Internal' : 'Guest';
                }
            }

            $data = [
                'feedbackData' => $processedData,
                'filters' => [
                    'program' => $programName,
                    'faculty_name' => $facultyName ?: 'All Faculty',
                    'date_range' => ($fromDate && $toDate) ?
                        Carbon::parse($fromDate)->format('d-M-Y') . ' to ' . Carbon::parse($toDate)->format('d-M-Y') :
                        'All Dates',
                    'course_type' => $courseType === 'current' ? 'Current Courses' : 'Archived Courses',
                    'faculty_type' => $facultyTypeDisplay,
                ],
                'export_date' => now()->format('d-M-Y H:i'),
            ];

            $pdf = PDF::loadView('admin.feedback.faculty_feedback_export', $data)
                ->setPaper('a4', 'portrait')
                ->setOptions([
                    'defaultFont' => 'Arial',
                    'isHtml5ParserEnabled' => true,
                    'isRemoteEnabled' => false,
                    // Never true: isPhpEnabled makes the renderer a PHP
                    // execution context for the whole view, so any raw
                    // block that later appears in an export blade would
                    // execute. Page numbers are stamped on the canvas
                    // after render instead - see PdfPageNumbers.
                    'isPhpEnabled' => false,
                    'dpi' => 96,
                    'margin_top' => 15,
                    'margin_right' => 15,
                    'margin_bottom' => 15,
                    'margin_left' => 15,
                ]);

            return $pdf->download('faculty_feedback_' . date('Y_m_d') . '.pdf');
        }
    }

    /**
     * Print Faculty Feedback – opens LBSNAA-themed view in a new tab.
     */
    public function printFacultyFeedback(Request $request)
    {
        try {
            $programId = $request->input('program_id');
            $facultyName = is_scalar($v = $request->input('faculty_name')) ? (string) $v : ''; // PR #334 F-072
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');
            $courseType = $request->input('course_type', 'current');
            $facultyType = $request->input('faculty_type', []);
            if (is_string($facultyType)) {
                $facultyType = [$facultyType];
            }
            $facultyTypeMap = ['1' => 'Internal', '2' => 'Guest'];
            if ($lockedFacultyName = $this->facultyViewLockedName()) {
                $facultyName = $lockedFacultyName; // a faculty prints only their own
            }

            $query = DB::table('topic_feedback as tf')
                ->join('timetable as tt', 'tf.timetable_pk', '=', 'tt.pk')
                ->join('course_master as cm', 'tt.course_master_pk', '=', 'cm.pk')
                ->join('faculty_master as fm', 'tf.faculty_pk', '=', 'fm.pk')
                ->select(
                    'tf.topic_name',
                    'cm.pk as program_id',
                    'cm.course_name as program_name',
                    'cm.active_inactive as program_status',
                    'cm.end_date as program_end_date',
                    'fm.full_name as faculty_name',
                    'tt.faculty_type',
                    'tf.faculty_pk',
                    'tt.START_DATE',
                    'tt.END_DATE',
                    'tt.class_session',
                    'tf.timetable_pk',
                    DB::raw('SUM(CASE WHEN tf.content = "5" THEN 1 ELSE 0 END) as content_5'),
                    DB::raw('SUM(CASE WHEN tf.content = "4" THEN 1 ELSE 0 END) as content_4'),
                    DB::raw('SUM(CASE WHEN tf.content = "3" THEN 1 ELSE 0 END) as content_3'),
                    DB::raw('SUM(CASE WHEN tf.content = "2" THEN 1 ELSE 0 END) as content_2'),
                    DB::raw('SUM(CASE WHEN tf.content = "1" THEN 1 ELSE 0 END) as content_1'),
                    DB::raw('SUM(CASE WHEN tf.presentation = "5" THEN 1 ELSE 0 END) as presentation_5'),
                    DB::raw('SUM(CASE WHEN tf.presentation = "4" THEN 1 ELSE 0 END) as presentation_4'),
                    DB::raw('SUM(CASE WHEN tf.presentation = "3" THEN 1 ELSE 0 END) as presentation_3'),
                    DB::raw('SUM(CASE WHEN tf.presentation = "2" THEN 1 ELSE 0 END) as presentation_2'),
                    DB::raw('SUM(CASE WHEN tf.presentation = "1" THEN 1 ELSE 0 END) as presentation_1'),
                    DB::raw('COUNT(DISTINCT tf.student_master_pk) as participants'),
                    DB::raw('GROUP_CONCAT(DISTINCT CASE WHEN tf.remark IS NOT NULL AND TRIM(tf.remark) != "" THEN tf.remark ELSE NULL END SEPARATOR "|||") as remarks')
                )
                // Match the on-screen report: include remark-only feedback (NULL ratings).
                ->where('tf.is_submitted', 1)
                ->where(function ($q) {
                    $q->whereNotNull('tf.content')
                      ->orWhereNotNull('tf.presentation')
                      ->orWhereRaw("(tf.remark IS NOT NULL AND TRIM(tf.remark) <> '')");
                });

            $this->applyFeedbackReportCourseScope($query);

            $query->groupBy(FeedbackReportGrouping::FACULTY_VIEW);

            if ($programId && $programId !== '') {
                $this->assertFacultyReportProgramAccess((int) $programId);
                $query->where('cm.pk', $programId);
            }
            if ($facultyName && $facultyName !== 'All Faculty') {
                $query->where('fm.full_name', 'LIKE', '%' . $facultyName . '%');
            }

            // ...then confined to the viewer, if they are a faculty. The name filter
            // above is a free-text LIKE, so it is not a boundary — this is.
            $this->applyFacultyViewOwnerScope($query);
            if (!empty($facultyType)) {
                $query->whereIn('tt.faculty_type', $facultyType);
            }
            if ($fromDate) {
                $query->whereDate('tt.START_DATE', '>=', $fromDate);
            }
            if ($toDate) {
                $query->whereDate('tt.END_DATE', '<=', $toDate);
            }
            if ($courseType === 'archived') {
                $query->where(function ($q) {
                    $q->where('cm.active_inactive', 0)
                        ->orWhereDate('cm.end_date', '<', Carbon::today());
                });
            } elseif ($courseType === 'current') {
                $query->where('cm.active_inactive', 1)
                    ->whereDate('cm.end_date', '>=', Carbon::today());
            }
            $query->orderBy('tt.START_DATE', 'asc')
                ->orderByRaw("
                  COALESCE(
                      TIME_TO_SEC(STR_TO_DATE(TRIM(SUBSTRING_INDEX(tt.class_session, ' - ', 1)), '%h:%i %p')),
                      86400
                  ) ASC
              ");

            DB::statement("SET SESSION group_concat_max_len = 1000000;");
            $feedbackData = $query->get();

            $processedData = $feedbackData->map(function ($item) use ($facultyTypeMap) {
                $c5 = (int) $item->content_5; $c4 = (int) $item->content_4; $c3 = (int) $item->content_3;
                $c2 = (int) $item->content_2; $c1 = (int) $item->content_1;
                $p5 = (int) $item->presentation_5; $p4 = (int) $item->presentation_4; $p3 = (int) $item->presentation_3;
                $p2 = (int) $item->presentation_2; $p1 = (int) $item->presentation_1;
                $cTotal = $c5+$c4+$c3+$c2+$c1;
                $cWeighted = 5*$c5 + 4*$c4 + 3*$c3 + 2*$c2 + 1*$c1;
                $cMax = $c5 > 0 ? 5 : ($c4 > 0 ? 4 : ($c3 > 0 ? 3 : ($c2 > 0 ? 2 : ($c1 > 0 ? 1 : 0))));
                $cPct = ($cTotal > 0 && $cMax > 0) ? round(($cWeighted / ($cTotal * $cMax)) * 100, 2) : 0;
                $pTotal = $p5+$p4+$p3+$p2+$p1;
                $pWeighted = 5*$p5 + 4*$p4 + 3*$p3 + 2*$p2 + 1*$p1;
                $pMax = $p5 > 0 ? 5 : ($p4 > 0 ? 4 : ($p3 > 0 ? 3 : ($p2 > 0 ? 2 : ($p1 > 0 ? 1 : 0))));
                $pPct = ($pTotal > 0 && $pMax > 0) ? round(($pWeighted / ($pTotal * $pMax)) * 100, 2) : 0;
                $remarks = [];
                if (!empty($item->remarks)) {
                    $raw = explode('|||', $item->remarks);
                    $remarks = array_values(array_unique(array_filter(array_map('trim', $raw), fn($r) =>
                        !empty($r) && !in_array($r, ['.','..','...','-','--']) && strlen($r) > 1
                    )));
                    sort($remarks);
                }
                $courseStatus = ($item->program_status == 1 && Carbon::parse($item->program_end_date)->gte(Carbon::today())) ? 'Current' : 'Archived';
                $startDate = $item->START_DATE ? Carbon::parse($item->START_DATE) : null;
                $sessionTime = trim($item->class_session ?? '');
                $sessionTime = str_replace(['08:00 AM - 08:00 PM','00:00 - 00:00','00:00 to 00:00'], '', $sessionTime);
                $sessionTime = trim($sessionTime);
                if (empty($sessionTime) || $sessionTime === '-') $sessionTime = '';
                return [
                    'Program Name' => $item->program_name ?? '',
                    'Course Status' => $courseStatus,
                    'Faculty Name' => $item->faculty_name ?? '',
                    'Faculty Type' => $facultyTypeMap[$item->faculty_type] ?? ucfirst($item->faculty_type),
                    'Topic' => $item->topic_name ?? '',
                    'Lecture Date' => $startDate ? $startDate->format('d-M-Y') : '',
                    'Time' => $sessionTime ? "({$sessionTime})" : '',
                    'Content - Excellent' => $c5, 'Content - Very Good' => $c4, 'Content - Good' => $c3,
                    'Content - Average' => $c2, 'Content - Below Average' => $c1,
                    'Content Percentage' => $cPct > 0 ? number_format($cPct, 2) . '%' : 'N/A',
                    'Presentation - Excellent' => $p5, 'Presentation - Very Good' => $p4, 'Presentation - Good' => $p3,
                    'Presentation - Average' => $p2, 'Presentation - Below Average' => $p1,
                    'Presentation Percentage' => $pPct > 0 ? number_format($pPct, 2) . '%' : 'N/A',
                    'Remarks' => implode("\n", $remarks),
                ];
            })->toArray();

            $facultyTypeDisplay = 'All Types';
            if (!empty($facultyType)) {
                $facultyTypeDisplay = count($facultyType) === 2 ? 'All Types' : (in_array('1', $facultyType) ? 'Internal' : 'Guest');
            }
            $programName = 'All Programs';
            if ($programId) {
                $prog = DB::table('course_master')->where('pk', $programId)->first();
                $programName = $prog ? $prog->course_name : 'All Programs';
            }

            return view('admin.feedback.faculty_feedback_export', [
                'feedbackData' => $processedData,
                'filters' => [
                    'program' => $programName,
                    'faculty_name' => $facultyName ?: 'All Faculty',
                    'date_range' => ($fromDate && $toDate)
                        ? Carbon::parse($fromDate)->format('d-M-Y') . ' to ' . Carbon::parse($toDate)->format('d-M-Y')
                        : 'All Dates',
                    'course_type' => $courseType === 'current' ? 'Current Courses' : 'Archived Courses',
                    'faculty_type' => $facultyTypeDisplay,
                ],
                'export_date' => now()->format('d-M-Y H:i'),
                'mode' => 'print',
            ]);
        } catch (\Exception $e) {
            \Log::error('Faculty Feedback Print Error: ' . $e->getMessage());
            return back()->with('error', 'Error generating print view: ' . $e->getMessage());
        }
    }

    private function getProgramName($programId)
    {
        $program = DB::table('course_master')
            ->where('pk', $programId)
            ->first();

        return $program ? $program->course_name : 'Unknown Program';
    }

    /**
     * Data-URI for PDF/DomPDF (embed Ashoka / LBSNAA logo like mess print reports).
     */
    private function feedbackReportBrandingImageDataUri(?string $path): ?string
    {
        if (!$path || !is_file($path)) {
            return null;
        }

        $mime = @mime_content_type($path) ?: 'image/png';
        if (str_starts_with($mime, 'image/svg')) {
            $mime = 'image/svg+xml';
        }

        return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($path));
    }

    private function exportExcelWithDesign($data, $request)
    {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $spreadsheet->getProperties()
            ->setCreator("Sargam LMS")
            ->setTitle("Faculty Feedback Report")
            ->setSubject("Faculty Feedback with Comments")
            ->setDescription("Export of faculty feedback data with detailed ratings and comments")
            ->setKeywords("faculty feedback ratings comments")
            ->setCategory("Report");

        $defaultFont = [
            'name' => 'Arial',
            'size' => 10,
        ];

        $spreadsheet->getDefaultStyle()->applyFromArray([
            'font' => $defaultFont,
        ]);

        $row = 1;

        $sheet->setCellValue('A' . $row, 'Faculty Feedback with Comments (Admin View)');
        $sheet->mergeCells('A' . $row . ':G' . $row);
        $sheet->getStyle('A' . $row)->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => 'AF2910']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
        ]);
        $row++;

        $sheet->setCellValue('A' . $row, 'Sargam | Lal Bahadur Shastri Institute of Management');
        $sheet->mergeCells('A' . $row . ':G' . $row);
        $sheet->getStyle('A' . $row)->applyFromArray([
            'font' => ['bold' => true, 'size' => 12],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
        ]);
        $row++;

        $sheet->setCellValue('A' . $row, 'Report Generated: ' . now()->format('d-M-Y H:i'));
        $sheet->mergeCells('A' . $row . ':G' . $row);
        $sheet->getStyle('A' . $row)->applyFromArray([
            'font' => ['italic' => true],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
        ]);
        $row += 2;

        $sheet->setCellValue('A' . $row, 'Applied Filters');
        $sheet->mergeCells('A' . $row . ':G' . $row);
        $sheet->getStyle('A' . $row)->applyFromArray([
            'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => 'AF2910']],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'F8F9FA']
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                    'color' => ['rgb' => 'D0D7DE']
                ]
            ],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT],
        ]);
        $row++;

        $programId = $request->input('program_id');
        $facultyName = $request->input('faculty_name');
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        $courseType = $request->input('course_type', 'archived');
        $facultyType = $request->input('faculty_type', []);

        foreach ($data as $index => $item) {
            $sheet->setCellValue('A' . $row, 'Course:');
            $sheet->getStyle('A' . $row)->applyFromArray(['font' => ['bold' => true]]);
            $sheet->setCellValue('B' . $row, $item['Program Name']);
            if (isset($item['Course Status'])) {
                $sheet->setCellValue('D' . $row, $item['Course Status']);
                $sheet->getStyle('D' . $row)->applyFromArray([
                    'fill' => [
                        'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'E9ECEF']
                    ],
                    'font' => ['size' => 9],
                    'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
                ]);
            }
            $row++;

            $sheet->setCellValue('A' . $row, 'Faculty:');
            $sheet->getStyle('A' . $row)->applyFromArray(['font' => ['bold' => true]]);
            $sheet->setCellValue('B' . $row, $item['Faculty Name']);
            if (isset($item['Faculty Type'])) {
                $sheet->setCellValue('D' . $row, $item['Faculty Type']);
                $sheet->getStyle('D' . $row)->applyFromArray([
                    'fill' => [
                        'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'E9ECEF']
                    ],
                    'font' => ['size' => 9],
                    'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
                ]);
            }
            $row++;

            $sheet->setCellValue('A' . $row, 'Topic:');
            $sheet->getStyle('A' . $row)->applyFromArray(['font' => ['bold' => true]]);
            $sheet->setCellValue('B' . $row, $item['Topic']);
            $row++;

            if (!empty($item['Lecture Date'])) {
                $sheet->setCellValue('A' . $row, 'Lecture Date:');
                $sheet->getStyle('A' . $row)->applyFromArray(['font' => ['bold' => true]]);

                $dateTimeText = $item['Lecture Date'];
                if (!empty($item['Time'])) {
                    $dateTimeText .= ' ' . $item['Time'];
                }
                $sheet->setCellValue('B' . $row, $dateTimeText);
                $row++;
            }
            $row++;

            $tableStartRow = $row;
            $isRemarkOnly = (($item['Content Percentage'] ?? '') === 'N/A') && (($item['Presentation Percentage'] ?? '') === 'N/A');
            if ($isRemarkOnly) {
                // Match the on-screen report: remark-only sessions show a note, not a 0/0 rating table.
                $sheet->mergeCells('A' . $row . ':C' . $row);
                $sheet->setCellValue('A' . $row, 'Remark-only feedback — numeric ratings were not collected for this session.');
                $sheet->getStyle('A' . $row)->applyFromArray([
                    'font' => ['italic' => true, 'color' => ['rgb' => '0B6B78']],
                    'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E8F6F8']],
                    'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
                    'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'D0D7DE']]],
                ]);
                $row++;
            } else {
            $sheet->setCellValue('A' . $row, 'Rating');
            $sheet->setCellValue('B' . $row, 'Content *');
            $sheet->setCellValue('C' . $row, 'Presentation *');

            $sheet->getStyle('A' . $row . ':C' . $row)->applyFromArray([
                'font' => ['bold' => true],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'EEF4FB']
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                        'color' => ['rgb' => 'D0D7DE']
                    ]
                ],
                'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
            ]);
            $row++;

            // EXCELLENT ROW
            $sheet->setCellValue('A' . $row, 'Excellent');
            $sheet->getStyle('A' . $row)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'AF2910']],
            ]);
            $sheet->setCellValue('B' . $row, $item['Content - Excellent']);
            $sheet->setCellValue('C' . $row, $item['Presentation - Excellent']);
            $this->applyTableCellStyle($sheet, 'A' . $row . ':C' . $row);
            $row++;

            // VERY GOOD ROW
            $sheet->setCellValue('A' . $row, 'Very Good');
            $sheet->getStyle('A' . $row)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'AF2910']],
            ]);
            $sheet->setCellValue('B' . $row, $item['Content - Very Good']);
            $sheet->setCellValue('C' . $row, $item['Presentation - Very Good']);
            $this->applyTableCellStyle($sheet, 'A' . $row . ':C' . $row);
            $row++;

            // GOOD ROW
            $sheet->setCellValue('A' . $row, 'Good');
            $sheet->getStyle('A' . $row)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'AF2910']],
            ]);
            $sheet->setCellValue('B' . $row, $item['Content - Good']);
            $sheet->setCellValue('C' . $row, $item['Presentation - Good']);
            $this->applyTableCellStyle($sheet, 'A' . $row . ':C' . $row);
            $row++;

            // AVERAGE ROW
            $sheet->setCellValue('A' . $row, 'Average');
            $sheet->getStyle('A' . $row)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'AF2910']],
            ]);
            $sheet->setCellValue('B' . $row, $item['Content - Average']);
            $sheet->setCellValue('C' . $row, $item['Presentation - Average']);
            $this->applyTableCellStyle($sheet, 'A' . $row . ':C' . $row);
            $row++;

            // BELOW AVERAGE ROW
            $sheet->setCellValue('A' . $row, 'Below Average');
            $sheet->getStyle('A' . $row)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'AF2910']],
            ]);
            $sheet->setCellValue('B' . $row, $item['Content - Below Average']);
            $sheet->setCellValue('C' . $row, $item['Presentation - Below Average']);
            $this->applyTableCellStyle($sheet, 'A' . $row . ':C' . $row);
            $row++;

            // PERCENTAGE ROW
            $sheet->setCellValue('A' . $row, 'Percentage');
            $sheet->getStyle('A' . $row)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'AF2910']],
            ]);
            $sheet->setCellValue('B' . $row, $item['Content Percentage']);
            $sheet->setCellValue('C' . $row, $item['Presentation Percentage']);
            $sheet->getStyle('B' . $row . ':C' . $row)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'AF2910']],
            ]);
            $this->applyTableCellStyle($sheet, 'A' . $row . ':C' . $row);
            $row++;
            }

            // TOTAL PARTICIPANTS NOTE
            // $sheet->setCellValue('A' . $row, '* is defined as Total Student Count: ' . $item['Total Participants']);
            $sheet->mergeCells('A' . $row . ':C' . $row);
            $sheet->getStyle('A' . $row)->applyFromArray([
                'font' => ['italic' => true, 'size' => 9],
                'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
            ]);
            $row++;

            // REMARKS SECTION
            if (!empty($item['Remarks'])) {
                $remarks = explode("\n", $item['Remarks']);
                if (!empty(array_filter($remarks))) {
                    $row++;
                    $sheet->setCellValue('A' . $row, 'Remarks (' . count(array_filter($remarks)) . ')');
                    $sheet->mergeCells('A' . $row . ':C' . $row);
                    $sheet->getStyle('A' . $row)->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                        'fill' => [
                            'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                            'startColor' => ['rgb' => 'AF2910']
                        ],
                        'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
                    ]);
                    $row++;

                    $remarkStartRow = $row;
                    foreach ($remarks as $remarkIndex => $remark) {
                        if (trim($remark) !== '') {
                            $sheet->setCellValue('A' . $row, ($remarkIndex + 1) . '. ' . trim($remark));
                            $sheet->mergeCells('A' . $row . ':C' . $row);
                            $row++;
                        }
                    }

                    // Style remarks area
                    $sheet->getStyle('A' . $remarkStartRow . ':C' . ($row - 1))->applyFromArray([
                        'borders' => [
                            'outline' => [
                                'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                                'color' => ['rgb' => 'D0D7DE']
                            ],
                            'inside' => [
                                'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_NONE
                            ]
                        ],
                        'alignment' => ['vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP],
                    ]);
                }
            }

            // Add separator between records (except last one)
            if ($index < count($data) - 1) {
                $row++;
                $sheet->mergeCells('A' . $row . ':C' . $row);
                $sheet->getStyle('A' . $row)->getBorders()->getTop()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_DASHED);
                $sheet->getStyle('A' . $row)->getBorders()->getTop()->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('DDDDDD'));
                $row += 2;
            }
        }

        // Set column widths
        $sheet->getColumnDimension('A')->setWidth(25);
        $sheet->getColumnDimension('B')->setWidth(15);
        $sheet->getColumnDimension('C')->setWidth(15);
        $sheet->getColumnDimension('D')->setWidth(15);
        $sheet->getColumnDimension('E')->setWidth(20);
        $sheet->getColumnDimension('F')->setWidth(15);
        $sheet->getColumnDimension('G')->setWidth(15);

        // Auto size for remarks
        $sheet->getColumnDimension('A')->setAutoSize(true);

        // Add footer
        $row += 2;
        $sheet->setCellValue('A' . $row, 'Confidential - For Internal Use Only');
        $sheet->mergeCells('A' . $row . ':C' . $row);
        $sheet->getStyle('A' . $row)->applyFromArray([
            'font' => ['size' => 9, 'color' => ['rgb' => '666666']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
        ]);
        $row++;
        $sheet->setCellValue('A' . $row, 'Generated by Sargam Faculty Feedback System');
        $sheet->mergeCells('A' . $row . ':C' . $row);
        $sheet->getStyle('A' . $row)->applyFromArray([
            'font' => ['size' => 9, 'color' => ['rgb' => '666666']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
        ]);

        // Create writer and save to temporary file
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

        $filename = 'faculty_feedback_' . date('Y_m_d_H_i') . '.xlsx';
        $tempFile = tempnam(sys_get_temp_dir(), 'faculty_feedback_');
        $writer->save($tempFile);

        // Return download response
        return response()->download($tempFile, $filename)->deleteFileAfterSend(true);
    }

    private function applyTableCellStyle($sheet, $range)
    {
        $sheet->getStyle($range)->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                    'color' => ['rgb' => 'D0D7DE']
                ]
            ],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
        ]);
    }

    /**
     * One page of Feedback Details rows, fetched with a deferred join.
     *
     * The report sorts by columns from three different tables (timetable.START_DATE,
     * faculty_master.full_name, student_master.first_name), so no index can serve the order:
     * MySQL joins every matching row and sorts the lot to hand back ten. On the archived set
     * that is ~20,800 fully-built rows — including the remark TEXT column and the concatenated
     * student name — discarded to keep 10.
     *
     * Sorting a narrow projection first (primary key only) and then re-reading just those ten
     * keys keeps the join and sort identical but stops the wide payload being carried through
     * them. Same rows, same order, materially less work.
     *
     * Relies on the ORDER BY being a total order — tf.pk is appended above for that — so the
     * narrow pass and the re-read agree on which ten rows to return.
     *
     * @param  \Illuminate\Database\Query\Builder  $query  fully filtered and ordered
     */
    private function feedbackDetailsPage($query, int $offset, int $perPage)
    {
        $pageKeys = (clone $query)
            ->select('tf.pk')
            ->offset($offset)
            ->limit($perPage)
            ->pluck('pk');

        if ($pageKeys->isEmpty()) {
            return collect();
        }

        // Re-read the full rows for just this page. The ORDER BY is still applied so the
        // rows come back in report order rather than whatever the lookup returns.
        return (clone $query)
            ->whereIn('tf.pk', $pageKeys->all())
            ->get();
    }

    public function feedbackDetails(Request $request)
    {


        // \Log::info('Feedback Details Request: ', $request->all());
        try {
            $data_course_id = get_Role_by_course();
            // Get filter parameters with defaults
            $programId = $request->input('program_id', '');
            $facultyName = $request->input('faculty_name', '');
            $fromDate = $request->input('from_date', '');
            $toDate = $request->input('to_date', '');
            $courseType = $request->input('course_type', 'current');
            $facultyType = $request->input('faculty_type', []);
            $page = $request->input('page', 1);

            // Ensure faculty_type is always an array
            if (is_string($facultyType)) {
                $facultyType = [$facultyType];
            }

            // Get active courses initially (for current type)
            $programsQuery = DB::table('course_master')
                ->select('pk as id', 'course_name', 'active_inactive', 'start_year', 'end_date');

            if ($courseType === 'current') {
                $programsQuery->where('active_inactive', 1)
                    ->whereDate('end_date', '>=', Carbon::today());
            } else {
                $programsQuery->where(function ($query) {
                    $query->where('active_inactive', 0)
                        ->orWhereDate('end_date', '<', Carbon::today());
                });
            }

            $this->applyFeedbackReportCourseScopeOnPrograms($programsQuery);

            $programs = $programsQuery->orderBy('course_name')
                ->pluck('course_name', 'id');

            if ($programs->isEmpty()) {
                $programs = collect([]);
            }

            // Default program to an active/current course on first full page load (non-AJAX).
            // AJAX requests keep empty program_id so "All Programs" still works after reset.
            if (
                ($programId === '' || $programId === null)
                && $programs->isNotEmpty()
                && ! $request->ajax()
            ) {
                if ($this->isFacultySessionFeedbackReport()) {
                    $programId = $this->defaultProgramIdForFacultyReport($courseType) ?? '';
                } elseif ($courseType === 'current') {
                    $programId = $this->defaultProgramIdForCurrentCourseFeedbackList($programs, $data_course_id);
                }
            }

            // print_r($programs->toArray());die;
            // Define faculty types
            $facultyTypes = [
                '2' => 'Guest',
                '1' => 'Internal',
            ];

            // Get faculty suggestions if faculty type is selected
            $facultySuggestions = collect();
            if (!empty($facultyType)) {
                $facultyQuery = DB::table('faculty_master')
                    ->select('full_name', 'pk', 'faculty_type')
                    ->whereIn('faculty_type', $facultyType)
                    ->whereNotNull('full_name')
                    ->orderBy('full_name');

                if ($facultyName) {
                    $facultyQuery->where('full_name', 'LIKE', '%' . $facultyName . '%');
                }

                $facultySuggestions = $facultyQuery->limit(10)->get();
            }

            // Build main query for feedback details
            // Update the select statement in the feedbackDetails method:
            // Build main query for feedback details
            $query = DB::table('topic_feedback as tf')
                ->join('timetable as tt', 'tf.timetable_pk', '=', 'tt.pk')
                ->join('course_master as cm', 'tt.course_master_pk', '=', 'cm.pk')
                ->join('faculty_master as fm', 'tf.faculty_pk', '=', 'fm.pk')
                ->join('student_master as sm', 'tf.student_master_pk', '=', 'sm.pk')
                ->select(
                    'tf.pk as feedback_id',
                    'tf.content',
                    'tf.presentation',
                    'tf.remark',
                    'tf.created_date as feedback_date',
                    // Create full name from separate name fields
                    DB::raw("CONCAT(
            COALESCE(sm.first_name, ''),
            CASE 
                WHEN sm.middle_name IS NOT NULL AND sm.middle_name != '' 
                THEN CONCAT(' ', sm.middle_name) 
                ELSE '' 
            END,
            CASE 
                WHEN sm.last_name IS NOT NULL AND sm.last_name != '' 
                THEN CONCAT(' ', sm.last_name) 
                ELSE '' 
            END
        ) as ot_name"),
                    DB::raw("COALESCE( sm.generated_OT_code) as ot_code"),
                    'tf.student_master_pk',
                    'cm.pk as program_id',
                    'cm.course_name as program_name',
                    'cm.active_inactive as program_status',
                    'cm.end_date as program_end_date',
                    'fm.full_name as faculty_name',
                    'tt.faculty_type',
                    'tf.faculty_pk',
                    'tt.START_DATE',
                    'tt.END_DATE',
                    'tt.subject_topic as topic_name',
                    'tf.timetable_pk'
                )

                ->where('tf.is_submitted', 1);

            $this->applyFeedbackReportCourseScope($query);

            $query->whereNotNull('tf.presentation')
                ->whereNotNull('tf.content')
                ->where('tf.presentation', '!=', '')
                ->where('tf.content', '!=', '');

            // Apply filters
            if ($programId && $programId !== '') {
                $this->assertFacultyReportProgramAccess((int) $programId);
                $query->where('cm.pk', $programId);
            }

            if ($facultyName && $facultyName !== 'All Faculty') {
                $query->where('fm.full_name', 'LIKE', '%' . $facultyName . '%');
            }

            if (!empty($facultyType)) {
                $query->whereIn('tt.faculty_type', $facultyType);
            }

            if ($fromDate) {
                $query->whereDate('tt.START_DATE', '>=', $fromDate);
            }

            if ($toDate) {
                $query->whereDate('tt.END_DATE', '<=', $toDate);
            }

            // Course type filter
            if ($courseType === 'archived') {
                $query->where(function ($q) {
                    $q->where('cm.active_inactive', 0)
                        ->orWhereDate('cm.end_date', '<', Carbon::today());
                });
            } elseif ($courseType === 'current') {
                $query->where('cm.active_inactive', 1)
                    ->whereDate('cm.end_date', '>=', Carbon::today());
            }

            if (
                ! $this->isFacultySessionFeedbackReport()
                && (hasRole('Internal Faculty') || hasRole('Guest Faculty') || hasRole('Faculty'))
            ) {
                $facultyPk = (Auth::user()->user_id);
                $query->where('fm.'.login_faculty_key_column(), $facultyPk);
            }

            // Order by. tf.pk is a deterministic tie-break: date + faculty name + student
            // first name is not unique, and with ties OFFSET/LIMIT may show one row on two
            // pages while another is unreachable. Measured on this report before the fix:
            // 4,708 rows reported, 4,707 actually reachable, 1 duplicated.
            $query->orderBy('tt.START_DATE', 'DESC')
                ->orderBy('fm.full_name')
                ->orderBy('sm.first_name')
                ->orderBy('tf.pk');

            // Get total count for pagination
            $totalRecords = $query->count();

            // Apply pagination - 10 records per page
            $perPage = 10;
            $currentPage = $page;
            $totalPages = ceil($totalRecords / $perPage);

            // Ensure current page is valid
            if ($currentPage < 1) {
                $currentPage = 1;
            } elseif ($currentPage > $totalPages && $totalPages > 0) {
                $currentPage = $totalPages;
            }

            $feedbackData = $this->feedbackDetailsPage($query, ($currentPage - 1) * $perPage, $perPage);

            // Process data for display
            $processedData = $feedbackData->map(function ($item) {
                // Get faculty type display name
                $facultyTypeMap = [
                    '1' => 'Internal',
                    '2' => 'Guest',
                ];
                $facultyTypeDisplay = $facultyTypeMap[$item->faculty_type] ?? ucfirst($item->faculty_type);

                // Determine course status
                $courseStatus = 'Archived';
                if ($item->program_status == 1 && Carbon::parse($item->program_end_date)->gte(Carbon::today())) {
                    $courseStatus = 'Current';
                }

                return [
                    'feedback_id' => $item->feedback_id ?? '',
                    'ot_name' => $item->ot_name ?? '',
                    'ot_code' => $item->ot_code ?? '',
                    'content' => $item->content ?? '',
                    'presentation' => $item->presentation ?? '',
                    'remark' => $item->remark ?? '',
                    'feedback_date' => $item->feedback_date ? Carbon::parse($item->feedback_date)->format('d-M-Y H:i') : '',
                    'program_id' => $item->program_id ?? '',
                    'program_name' => $item->program_name ?? '',
                    'course_status' => $courseStatus,
                    'faculty_name' => $item->faculty_name ?? '',
                    'faculty_type' => $facultyTypeDisplay,
                    'start_date' => $item->START_DATE ? Carbon::parse($item->START_DATE)->format('d-M-Y H:i') : '',
                    'end_date' => $item->END_DATE ? Carbon::parse($item->END_DATE)->format('H:i') : '',
                    'topic_name' => $item->topic_name ?? '',
                ];
            });

            // Group data by program, faculty, and topic for display
            $groupedData = $processedData->groupBy(function ($item) {
                return $item['program_name'] . '|' . $item['faculty_name'] . '|' . $item['topic_name'];
            });
            // print_r($groupedData);

            // Prepare response based on request type
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'groupedData' => $groupedData,
                    'currentPage' => $currentPage,
                    'totalPages' => $totalPages,
                    'totalRecords' => $totalRecords,
                    'programs' => $programs,
                    'facultyTypes' => $facultyTypes,
                    'facultySuggestions' => $facultySuggestions,
                    'currentProgram' => $programId,
                    'currentFaculty' => $facultyName,
                    'fromDate' => $fromDate,
                    'toDate' => $toDate,
                    'courseType' => $courseType,
                    'selectedFacultyTypes' => $facultyType,
                    'refreshTime' => now()->format('d-M-Y H:i'),
                ]);
            }

            return view('admin.feedback.feedback_details', [
                'groupedData' => $groupedData,
                'currentPage' => $currentPage,
                'totalPages' => $totalPages,
                'totalRecords' => $totalRecords,
                'programs' => $programs,
                'facultyTypes' => $facultyTypes,
                'facultySuggestions' => $facultySuggestions,
                'currentProgram' => $programId,
                'currentFaculty' => $facultyName,
                'fromDate' => $fromDate,
                'toDate' => $toDate,
                'courseType' => $courseType,
                'selectedFacultyTypes' => $facultyType,
                'refreshTime' => now()->format('d-M-Y H:i'),
            ]);
        } catch (\Exception $e) {
            \Log::error('Error in feedbackDetails: ' . $e->getMessage());

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'error' => 'Error loading data: ' . $e->getMessage()
                ], 500);
            }

            return view('admin.feedback.feedback_details', [
                'groupedData' => collect(),
                'currentPage' => 1,
                'totalPages' => 0,
                'totalRecords' => 0,
                'programs' => collect(),
                'facultyTypes' => [],
                'facultySuggestions' => collect(),
                'currentProgram' => '',
                'currentFaculty' => '',
                'fromDate' => '',
                'toDate' => '',
                'courseType' => 'current',
                'selectedFacultyTypes' => [],
                'refreshTime' => now()->format('d-M-Y H:i'),
            ]);
        }
    }

    public function exportFeedbackDetails(Request $request)
    {
        try {
            // Get filter parameters
            $programId = $request->input('program_id');
            $facultyName = $request->input('faculty_name');
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');
            $courseType = $request->input('course_type', 'current');
            $facultyType = $request->input('faculty_type', []);
            $exportType = $request->input('export_type', 'excel');

            // Ensure faculty_type is always an array
            if (is_string($facultyType)) {
                $facultyType = [$facultyType];
            }

            // Build query for export (same as feedbackDetails but without pagination)
            $query = DB::table('topic_feedback as tf')
                ->join('timetable as tt', 'tf.timetable_pk', '=', 'tt.pk')
                ->join('course_master as cm', 'tt.course_master_pk', '=', 'cm.pk')
                ->join('faculty_master as fm', 'tf.faculty_pk', '=', 'fm.pk')
                ->join('student_master as sm', 'tf.student_master_pk', '=', 'sm.pk')
                ->select(
                    'tf.pk as feedback_id',
                    'tf.content',
                    'tf.presentation',
                    'tf.remark',
                    'tf.created_date as feedback_date',
                    DB::raw("CONCAT(
                        COALESCE(sm.first_name, ''),
                        CASE 
                            WHEN sm.middle_name IS NOT NULL AND sm.middle_name != '' 
                            THEN CONCAT(' ', sm.middle_name) 
                            ELSE '' 
                        END,
                        CASE 
                            WHEN sm.last_name IS NOT NULL AND sm.last_name != '' 
                            THEN CONCAT(' ', sm.last_name) 
                            ELSE '' 
                        END
                    ) as ot_name"),
                    DB::raw("COALESCE(sm.generated_OT_code) as ot_code"),
                    'cm.course_name as program_name',
                    'cm.active_inactive as program_status',
                    'cm.end_date as program_end_date',
                    'fm.full_name as faculty_name',
                    'tt.faculty_type',
                    'tt.START_DATE',
                    'tt.END_DATE',
                    'tt.subject_topic as topic_name'
                )
                ->where('tf.is_submitted', 1)
                ->whereNotNull('tf.presentation')
                ->whereNotNull('tf.content')
                ->where('tf.presentation', '!=', '')
                ->where('tf.content', '!=', '');

            $this->applyFeedbackReportCourseScope($query);

            // Apply filters
            if ($programId && $programId !== '') {
                $this->assertFacultyReportProgramAccess((int) $programId);
                $query->where('cm.pk', $programId);
            }

            if ($facultyName && $facultyName !== 'All Faculty') {
                $query->where('fm.full_name', 'LIKE', '%' . $facultyName . '%');
            }

            if (!empty($facultyType)) {
                $query->whereIn('tt.faculty_type', $facultyType);
            }

            if ($fromDate) {
                $query->whereDate('tt.START_DATE', '>=', $fromDate);
            }

            if ($toDate) {
                $query->whereDate('tt.END_DATE', '<=', $toDate);
            }

            // Course type filter
            if ($courseType === 'archived') {
                $query->where(function ($q) {
                    $q->where('cm.active_inactive', 0)
                        ->orWhereDate('cm.end_date', '<', Carbon::today());
                });
            } elseif ($courseType === 'current') {
                $query->where('cm.active_inactive', 1)
                    ->whereDate('cm.end_date', '>=', Carbon::today());
            }

            // Apply faculty role restriction (same as feedbackDetails display)
            if (
                ! $this->isFacultySessionFeedbackReport()
                && (hasRole('Internal Faculty') || hasRole('Guest Faculty') || hasRole('Faculty'))
            ) {
                $facultyPk = (Auth::user()->user_id);
                $query->where('fm.'.login_faculty_key_column(), $facultyPk);
            }

            // Order by
            $query->orderBy('tt.START_DATE', 'DESC')
                ->orderBy('fm.full_name')
                ->orderByRaw("CONCAT(COALESCE(sm.first_name, ''), ' ', COALESCE(sm.last_name, ''))");

            // Get all data for export (no pagination)
            $feedbackData = $query->get();

            // Process data for export
            $processedData = $feedbackData->map(function ($item) {
                // Get faculty type display name
                $facultyTypeMap = [
                    '1' => 'Internal',
                    '2' => 'Guest',
                ];
                $facultyTypeDisplay = $facultyTypeMap[$item->faculty_type] ?? ucfirst($item->faculty_type);

                // Determine course status
                $courseStatus = 'Archived';
                if ($item->program_status == 1 && Carbon::parse($item->program_end_date)->gte(Carbon::today())) {
                    $courseStatus = 'Current';
                }

                // Format dates
                $sessionDate = '';
                $sessionTime = '';
                if ($item->START_DATE) {
                    $sessionDate = Carbon::parse($item->START_DATE)->format('d-M-Y');
                    $sessionTime = Carbon::parse($item->START_DATE)->format('H:i');
                    if ($item->END_DATE) {
                        $sessionTime .= ' - ' . Carbon::parse($item->END_DATE)->format('H:i');
                    }
                }

                $feedbackDate = $item->feedback_date ? Carbon::parse($item->feedback_date)->format('d-M-Y H:i') : '';

                return [
                    'S.No.' => '', // Will be populated in export
                    'Course Name' => $item->program_name ?? '',
                    'Course Status' => $courseStatus,
                    'Faculty Name' => $item->faculty_name ?? '',
                    'Faculty Type' => $facultyTypeDisplay,
                    'Topic' => $item->topic_name ?? '',
                    'Session Date' => $sessionDate,
                    'Session Time' => $sessionTime,
                    'OT Name' => $item->ot_name ?? '',
                    'OT Code' => $item->ot_code ?? '',
                    'Content Rating' => $item->content ?? '',
                    'Presentation Rating' => $item->presentation ?? '',
                    'Remarks' => $item->remark ?? '',
                    'Feedback Date' => $feedbackDate,
                ];
            });

            // Export based on type
            if ($exportType === 'excel') {
                return $this->exportExcelFeedbackDetails($processedData, $request);
            } else {
                return $this->exportPdfFeedbackDetails($processedData, $request);
            }
        } catch (\Exception $e) {
            \Log::error('Error in exportFeedbackDetails: ' . $e->getMessage());

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'error' => 'Export failed: ' . $e->getMessage()
                ], 500);
            }

            return back()->with('error', 'Export failed: ' . $e->getMessage());
        }
    }

    private function exportExcelFeedbackDetails($data, $request)
    {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Set document properties
        $spreadsheet->getProperties()
            ->setCreator("Sargam LMS")
            ->setTitle("Faculty Feedback Detailed Report")
            ->setSubject("Detailed feedback report with all individual responses")
            ->setDescription("Export of all individual faculty feedback responses")
            ->setKeywords("feedback faculty students detailed report")
            ->setCategory("Report");

        // Set default font
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

        $programId = $request->input('program_id');
        $facultyName = $request->input('faculty_name');
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        $courseType = $request->input('course_type', 'current');
        $facultyType = $request->input('faculty_type', []);
        $facultyTypeText = !empty($facultyType) ?
            (count($facultyType) === 2 ? 'All Types' : (in_array('1', $facultyType) ? 'Internal' : 'Guest')) :
            'All Types';
        $dateRange = ($fromDate && $toDate) ?
            Carbon::parse($fromDate)->format('d-M-Y') . ' to ' . Carbon::parse($toDate)->format('d-M-Y') :
            'All Dates';
        $programLabel = $programId ? $this->getProgramName($programId) : 'All Programs';

        $row = 1;
        $sheet->getRowDimension(1)->setRowHeight(52);
        $sheet->getColumnDimension('A')->setWidth(11);

        $emblemPath = public_path('images/ashoka.png');
        if (is_file($emblemPath)) {
            $drawingEmblem = new \PhpOffice\PhpSpreadsheet\Worksheet\Drawing();
            $drawingEmblem->setName('Emblem');
            $drawingEmblem->setDescription('Government emblem');
            $drawingEmblem->setPath($emblemPath);
            $drawingEmblem->setHeight(48);
            $drawingEmblem->setCoordinates('A1');
            $drawingEmblem->setWorksheet($sheet);
        }

        $logoPath = public_path('admin_assets/images/logos/logo.png');
        if (is_file($logoPath)) {
            $drawingLogo = new \PhpOffice\PhpSpreadsheet\Worksheet\Drawing();
            $drawingLogo->setName('LBSNAA Logo');
            $drawingLogo->setDescription('LBSNAA');
            $drawingLogo->setPath($logoPath);
            $drawingLogo->setHeight(48);
            $drawingLogo->setCoordinates('M1');
            $drawingLogo->setWorksheet($sheet);
        }

        $sheet->mergeCells('B1:K1');
        $sheet->setCellValue('B1', 'Government of India');
        $sheet->getStyle('B1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => '004A93']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT, 'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_BOTTOM],
        ]);

        $sheet->mergeCells('B2:K2');
        $sheet->setCellValue('B2', 'OFFICER\'S MESS LBSNAA MUSSOORIE');
        $sheet->getStyle('B2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => '1A1A1A']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT, 'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER],
        ]);

        $sheet->mergeCells('B3:K3');
        $sheet->setCellValue('B3', 'Lal Bahadur Shastri National Academy of Administration');
        $sheet->getStyle('B3')->applyFromArray([
            'font' => ['size' => 9, 'color' => ['rgb' => '555555']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT, 'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP],
        ]);

        $sheet->getStyle('A3:N3')->applyFromArray([
            'borders' => ['bottom' => [
                'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_MEDIUM,
                'color' => ['rgb' => '004A93'],
            ]],
        ]);

        $row = 5;
        $sheet->setCellValue('A' . $row, 'Faculty Feedback with Comments — All Details');
        $sheet->mergeCells('A' . $row . ':N' . $row);
        $sheet->getStyle('A' . $row)->applyFromArray([
            'font' => ['bold' => true, 'size' => 13, 'color' => ['rgb' => '1A1A1A']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
        ]);
        $row++;

        $printed = now()->format('d-M-Y H:i');
        $metaLine = 'Program: ' . $programLabel
            . '  |  Course status: ' . ($courseType === 'current' ? 'Current courses' : 'Archived courses')
            . '  |  Dates: ' . $dateRange
            . '  |  Faculty: ' . ($facultyName ?: '—')
            . '  |  Faculty type: ' . $facultyTypeText
            . '  |  Total records: ' . count($data)
            . '  |  Printed: ' . $printed;

        $sheet->setCellValue('A' . $row, $metaLine);
        $sheet->mergeCells('A' . $row . ':N' . $row);
        $sheet->getStyle('A' . $row)->applyFromArray([
            'font' => ['size' => 9, 'color' => ['rgb' => '333333']],
            'alignment' => [
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT,
                'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP,
                'wrapText' => true,
            ],
        ]);
        $row += 2;

        // COLUMN HEADERS
        $headers = [
            'S.No.',
            'Course Name',
            'Course Status',
            'Faculty Name',
            'Faculty Type',
            'Topic',
            'Session Date',
            'Session Time',
            'OT Name',
            'OT Code',
            'Content Rating',
            'Presentation Rating',
            'Remarks',
            'Feedback Date'
        ];

        $headerRow = $row;
        foreach ($headers as $index => $header) {
            $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 1) . $headerRow;
            $sheet->setCellValue($cell, $header);
        }

        // Style headers (LBSNAA / print theme blue)
        $sheet->getStyle('A' . $headerRow . ':N' . $headerRow)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '004A93']],
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
        ]);
        $row++;

        // DATA ROWS
        $ratingColors = [
            '5' => '198754',
            '4' => '20c997',
            '3' => 'ffc107',
            '2' => 'fd7e14',
            '1' => 'dc3545',
        ];

        /*
         * Styling is applied per contiguous block of rows rather than per row/cell.
         *
         * PhpSpreadsheet charges per styling call, and this export runs to thousands of rows:
         * a border applyFromArray for every row, plus one per rating cell and one per remark
         * cell, took ~17 s of pure PHP for 4,708 rows and risked hitting max_execution_time.
         *
         * The output is unchanged (verified cell by cell against the per-cell version: values,
         * fonts, fills, alignment and borders). Stacked single-row outlines are indistinguishable from an
         * outline around the block plus horizontal lines between its rows, and the blank row
         * every 10 records is exactly what bounds each block. Rating fills reuse one prepared
         * Style per rating via duplicateStyle() instead of re-parsing the same array each time.
         */
        $remarkColumn = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(
            array_search('Remarks', $headers, true) + 1
        );

        // One prepared style per rating. Note the (string) cast: PHP turns numeric array keys
        // into integers, and the colour choice below compares against the string '3'.
        //
        // duplicateStyle() replaces the cell's whole style with the prototype, and a bare
        // Style() carries PhpSpreadsheet's Calibri 11, not this workbook's default font. The
        // per-cell applyFromArray() this replaced merged onto the default instead, so the
        // default font's name and size are carried over explicitly to keep the output the same.
        $defaultFont = $spreadsheet->getDefaultStyle()->getFont();
        $ratingStyles = [];
        foreach ($ratingColors as $ratingKey => $rgb) {
            $rating = (string) $ratingKey;
            $prototype = new \PhpOffice\PhpSpreadsheet\Style\Style();
            $prototype->applyFromArray([
                'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => $rgb]],
                'font' => [
                    'name' => $defaultFont->getName(),
                    'size' => $defaultFont->getSize(),
                    'bold' => true,
                    'color' => ['rgb' => in_array($rating, ['3']) ? '000000' : 'FFFFFF'],
                ],
                'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
            ]);
            $ratingStyles[$rating] = $prototype;
        }

        $blocks = [];
        $blockStart = $row;

        foreach ($data as $index => $item) {
            $item['S.No.'] = $index + 1;

            foreach ($headers as $colIndex => $header) {
                $cell = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIndex + 1) . $row;
                $value = $item[$header] ?? '';
                $sheet->setCellValue($cell, $value);

                // Apply special formatting for rating columns
                if ($header === 'Content Rating' || $header === 'Presentation Rating') {
                    $rating = strval($value);
                    if (isset($ratingStyles[$rating])) {
                        $sheet->duplicateStyle($ratingStyles[$rating], $cell);
                    }
                }
            }

            $row++;

            // Add a blank row after every 10 records for readability
            if (($index + 1) % 10 === 0) {
                $blocks[] = [$blockStart, $row - 1];
                $row++;
                $blockStart = $row;
            }
        }

        // Trailing partial block (fewer than 10 records since the last blank row).
        if ($blockStart < $row) {
            $blocks[] = [$blockStart, $row - 1];
        }

        // Borders and remark wrapping, one call per block instead of one per row.
        foreach ($blocks as [$firstRow, $lastRow]) {
            $sheet->getStyle('A' . $firstRow . ':N' . $lastRow)->applyFromArray([
                'borders' => [
                    'outline' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN],
                    'horizontal' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN],
                ],
            ]);
            $sheet->getStyle($remarkColumn . $firstRow . ':' . $remarkColumn . $lastRow)
                ->getAlignment()->setWrapText(true);
        }

        // Set column widths
        $sheet->getColumnDimension('A')->setWidth(8);  // S.No.
        $sheet->getColumnDimension('B')->setWidth(25); // Course Name
        $sheet->getColumnDimension('C')->setWidth(12); // Course Status
        $sheet->getColumnDimension('D')->setWidth(25); // Faculty Name
        $sheet->getColumnDimension('E')->setWidth(12); // Faculty Type
        $sheet->getColumnDimension('F')->setWidth(30); // Topic
        $sheet->getColumnDimension('G')->setWidth(12); // Session Date
        $sheet->getColumnDimension('H')->setWidth(15); // Session Time
        $sheet->getColumnDimension('I')->setWidth(25); // OT Name
        $sheet->getColumnDimension('J')->setWidth(15); // OT Code
        $sheet->getColumnDimension('K')->setWidth(15); // Content Rating
        $sheet->getColumnDimension('L')->setWidth(18); // Presentation Rating
        $sheet->getColumnDimension('M')->setWidth(40); // Remarks
        $sheet->getColumnDimension('N')->setWidth(18); // Feedback Date

        // Auto-size remarks column
        $sheet->getColumnDimension('M')->setAutoSize(true);

        // Freeze header row
        $sheet->freezePane('A' . ($headerRow + 1));

        // Add footer
        $row += 2;
        $sheet->setCellValue('A' . $row, 'Confidential — For internal use only | LBSNAA Mussoorie | Sargam Faculty Feedback');
        $sheet->mergeCells('A' . $row . ':N' . $row);
        $sheet->getStyle('A' . $row)->applyFromArray([
            'font' => ['size' => 9, 'color' => ['rgb' => '666666']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
        ]);

        // Create writer and save
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $filename = 'feedback_details_' . date('Y_m_d_H_i') . '.xlsx';
        $tempFile = tempnam(sys_get_temp_dir(), 'feedback_details_');
        $writer->save($tempFile);

        return response()->download($tempFile, $filename)->deleteFileAfterSend(true);
    }

    private function exportPdfFeedbackDetails($data, $request)
    {
        // Add serial numbers to data
        $data = $data->map(function ($item, $index) {
            $item['S.No.'] = $index + 1;
            return $item;
        });

        // Get filter values for PDF
        $programId = $request->input('program_id');
        $facultyName = $request->input('faculty_name');
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        $courseType = $request->input('course_type', 'current');
        $facultyType = $request->input('faculty_type', []);

        $filters = [
            'course_status' => $courseType === 'current' ? 'Current courses' : 'Archived courses',
            'program' => $programId ? $this->getProgramName($programId) : 'All Programs',
            'faculty_name' => $facultyName ?: '—',
            'faculty_type' => !empty($facultyType) ?
                (count($facultyType) === 2 ? 'All types' : (in_array('1', $facultyType) ? 'Internal' : 'Guest')) :
                'All types',
            'date_range' => ($fromDate && $toDate) ?
                Carbon::parse($fromDate)->format('d-M-Y') . ' to ' . Carbon::parse($toDate)->format('d-M-Y') :
                '— to —',
            'total_records' => count($data),
        ];

        $exportDate = now()->format('d-M-Y H:i');

        $pdfData = [
            'data' => $data,
            'emblem_src' => $this->feedbackReportBrandingImageDataUri(public_path('images/ashoka.png')),
            'logo_src' => $this->feedbackReportBrandingImageDataUri(public_path('admin_assets/images/logos/logo.png')),
            'filters' => $filters,
            'export_date' => $exportDate,
            'rating_colors' => [
                '5' => '#198754',
                '4' => '#20c997',
                '3' => '#ffc107',
                '2' => '#fd7e14',
                '1' => '#dc3545',
            ],
        ];

        // Load PDF view
        $pdf = PDF::loadView('admin.feedback.feedback_details_pdf', $pdfData)
            ->setPaper('a4', 'landscape')
            ->setOptions([
                'defaultFont' => 'Arial',
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => false,
                // Never true: isPhpEnabled makes the renderer a PHP
                // execution context for the whole view, so any raw block
                // that later appears in an export blade would execute.
                // Page numbers are stamped on the canvas after render
                // instead - see PdfPageNumbers.
                'isPhpEnabled' => false,
                'dpi' => 96,
                'margin_top' => 20,
                'margin_right' => 10,
                'margin_bottom' => 15,
                'margin_left' => 10,
            ]);

        return $pdf->download('feedback_details_' . date('Y_m_d_H_i') . '.pdf');
    }


    public function pendingStudents()
    {
        try {
            $courseLists = $this->resolvePendingStudentsCourseLists();
            $activeCourses = $courseLists['active'];
            $archiveCourses = $courseLists['archive'];
            $courses = $activeCourses;
            $sessions = $this->resolvePendingStudentsSessionOptions();
            $activeCourse = $this->resolvePendingStudentsDefaultCourseId();

            return view('admin.feedback.pending_students', [
                'prefill' => $this->pendingStudentsPrefill(request()),
                'courses' => $courses,
                'activeCourses' => $activeCourses,
                'archiveCourses' => $archiveCourses,
                'sessions' => $sessions,
                'activeCourse' => $activeCourse,
                'pendingReportRoutes' => FeedbackReportRouteRegistry::pendingForRequest(),
                'pendingPageTitle' => $this->isFacultySessionFeedbackReport()
                    ? 'Faculty Feedback with OT Details'
                    : 'Pending Feedback – Students',
                'isFacultySessionFeedbackReport' => $this->isFacultySessionFeedbackReport(),
            ]);
        } catch (\Exception $e) {
            \Log::error('Pending Students View Error: ' . $e->getMessage());
            return back()->with('error', 'Error loading page: ' . $e->getMessage());
        }
    }

    /**
     * Filters carried in the URL (the OT/ Participants List's Pending Feedback link), to
     * pre-fill the page's filters; null when the URL carries none. The OT is labelled
     * only when this viewer may see them, else generically: the list is scoped anyway.
     *
     * @return array{course_type: string, course_pk: string, from_date: string, to_date: string, filter_feedback_state: string, student_pk: string, student_label: string}|null
     */
    private function pendingStudentsPrefill(Request $request): ?array
    {
        if (! $request->hasAny(['course_type', 'course_pk', 'from_date', 'to_date', 'filter_feedback_state', 'student_pk'])) {
            return null;
        }
        $scalar = fn (string $key) => is_scalar($v = $request->input($key)) ? trim((string) $v) : '';
        $date = fn (string $key) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $scalar($key)) ? $scalar($key) : '';

        $studentPk = $this->pendingStudentsStudentFilter($request)[0] ?? null;
        $label = '';
        if ($studentPk !== null) {
            $student = $this->pendingStudentsCanSeeStudent($studentPk)
                ? DB::table('student_master')->where('pk', $studentPk)->first(['first_name', 'middle_name', 'last_name', 'generated_OT_code'])
                : null;
            $name = $student ? trim(preg_replace('/\s+/', ' ', ($student->first_name ?? '').' '.($student->middle_name ?? '').' '.($student->last_name ?? ''))) : '';
            $label = $student
                ? $name.($student->generated_OT_code ? ' ('.$student->generated_OT_code.')' : '')
                : 'Selected OT';
        }

        return [
            'course_type' => $scalar('course_type') === 'archive' ? 'archive' : 'active',
            'course_pk' => ctype_digit($scalar('course_pk')) ? $scalar('course_pk') : '',
            'from_date' => $date('from_date'),
            'to_date' => $date('to_date'),
            'filter_feedback_state' => $scalar('filter_feedback_state') === 'given' ? 'given' : 'not_given',
            'student_pk' => $studentPk !== null ? (string) $studentPk : '',
            'student_label' => $label,
        ];
    }

    /** Whether this viewer's Pending Feedback scope reaches the student (see buildPendingStudentsGroupedBaseQuery()). */
    private function pendingStudentsCanSeeStudent(int $studentPk): bool
    {
        $roster = $this->pendingStudentsFacultyRoster();
        if ($roster !== null) {
            return in_array($studentPk, $roster, true);
        }
        $courses = $this->facultyReportCourseIds() ?? get_Role_by_course();
        if ($courses === []) {
            // [] is "every course" for an admin, but "none" on the faculty-portal report.
            return ! $this->isFacultySessionFeedbackReport();
        }

        return DB::table('student_master_course__map')
            ->where('student_master_pk', $studentPk)
            ->whereIn('course_master_pk', $courses)
            ->exists();
    }

    /**
     * @return array{active: \Illuminate\Support\Collection<int, string>, archive: \Illuminate\Support\Collection<int, string>}
     */
    private function resolvePendingStudentsCourseLists(): array
    {
        if ($this->isFacultySessionFeedbackReport()) {
            $facultyPk = (int) request()->attributes->get('faculty_report_faculty_pk');
            $service = app(FacultyFeedbackReportService::class);

            return [
                'active' => $service->getPrograms($facultyPk, 'current'),
                'archive' => $service->getPrograms($facultyPk, 'archived'),
            ];
        }

        $activeCourses = Cache::remember('pending_feedback_active_courses', 3600, function () {
            return DB::table('course_master')
                ->where('active_inactive', 1)
                ->whereDate('end_date', '>=', now()->toDateString())
                ->orderBy('course_name')
                ->pluck('course_name', 'pk');
        });

        $archiveCourses = Cache::remember('pending_feedback_archive_courses', 3600, function () {
            return DB::table('course_master')
                ->where(function ($q) {
                    $q->whereDate('end_date', '<', now()->toDateString())
                        ->orWhere('active_inactive', 0);
                })
                ->orderBy('course_name')
                ->pluck('course_name', 'pk');
        });

        return [
            'active' => $activeCourses,
            'archive' => $archiveCourses,
        ];
    }

    /**
     * @return \Illuminate\Support\Collection<int, string>
     */
    private function resolvePendingStudentsSessionOptions()
    {
        if ($this->isFacultySessionFeedbackReport()) {
            $scoped = $this->facultyReportCourseIds() ?? [];

            if ($scoped === []) {
                return collect();
            }

            return DB::table('timetable')
                ->select('pk', 'subject_topic', 'START_DATE')
                ->whereIn('course_master_pk', $scoped)
                ->where('active_inactive', 1)
                ->where('feedback_checkbox', 1)
                ->orderBy('START_DATE', 'desc')
                ->get()
                ->mapWithKeys(function ($item) {
                    $label = $item->subject_topic;
                    if ($item->START_DATE) {
                        $label .= ' (' . date('d-m-Y', strtotime($item->START_DATE)) . ')';
                    }

                    return [$item->pk => $label];
                });
        }

        return Cache::remember('pending_feedback_sessions', 3600, function () {
            return DB::table('timetable')
                ->select('pk', 'subject_topic', 'START_DATE')
                ->where('active_inactive', 1)
                ->where('feedback_checkbox', 1)
                ->orderBy('START_DATE', 'desc')
                ->get()
                ->mapWithKeys(function ($item) {
                    $label = $item->subject_topic;
                    if ($item->START_DATE) {
                        $label .= ' (' . date('d-m-Y', strtotime($item->START_DATE)) . ')';
                    }

                    return [$item->pk => $label];
                });
        });
    }

    private function resolvePendingStudentsDefaultCourseId(): ?int
    {
        if ($this->isFacultySessionFeedbackReport()) {
            return $this->defaultProgramIdForFacultyReport('current');
        }

        return DB::table('timetable as t')
            ->join('course_master as c', 't.course_master_pk', '=', 'c.pk')
            ->where('t.feedback_checkbox', 1)
            ->where('t.START_DATE', '<=', now())
            ->where('c.active_inactive', 1)
            ->orderBy('t.START_DATE', 'desc')
            ->value('c.pk');
    }

    /**
     * Pending rows per timetable row (faculty slots minus submitted feedback).
     */
    private function pendingStudentsPendingExpressionSql(): string
    {
        return '(' . $this->pendingStudentsExpectedExpressionSql() . ' - COALESCE(tf.submitted_count, 0))';
    }

    /**
     * Feedbacks expected per timetable row, before subtracting what was submitted.
     */
    private function pendingStudentsExpectedExpressionSql(): string
    {
        // A session with three Teaching faculty expects three feedbacks — but on the
        // faculty portal only the viewer's own is in scope, so at most one is
        // expected. Leaving it at three counted colleagues' missing feedback as this
        // faculty's, which is what made the totals read too high.
        $viewerFacultyPk = $this->facultyReportViewerPk();

        return $viewerFacultyPk !== null
            ? $this->viewerExpectedFeedbackSql($viewerFacultyPk, 't')
            : expected_feedback_count_sql('t');
    }

    /**
     * How many feedbacks a session owes THIS faculty viewer: 1 when they are a
     * Teaching faculty on it, else 0 (PR #334 F-040).
     *
     * The faculty-portal scope (FacultySessionScope::applyFaculty) matches every
     * faculty listed on the session whatever their role, but trainees are only
     * offered feedback for Teaching faculty (CalendarController::studentFacultyFeedback),
     * so a Sectional/Administration slot can never be answered.
     *
     * The conditions are the trainee pages' own:
     *  - valid faculty_details: it must hold {faculty_pk: <int pk>, role: Teaching}
     *    (CalendarController::studentFacultyFeedback / studentFeedback "new logic").
     *    A string faculty_pk is offered to no trainee (PR #334 F-048).
     *  - NULL / empty / invalid faculty_details: a legacy session. The trainee's
     *    Student Feedback page ("old logic", CalendarController::OLD_FACULTY_JSON_TABLE)
     *    offers it for every faculty_master entry stored as a JSON string pk — `["84"]`
     *    or a bare `"84"`, never a number — so it owes the viewer 1 when their pk is one
     *    of those (PR #334 F-054). JSON_CONTAINS with a quoted pk matches exactly those
     *    shapes, except that it also looks inside a nested array (`[["84"]]`), which
     *    the trainee page skips. The Add Event form does not write that shape; whether
     *    any stored row holds it is not verified.
     * Each JSON_CONTAINS sits in a nested CASE so it is never evaluated on invalid JSON.
     * The detail rows select this same expression (mergePendingGroupedAggregatesWithDetailRows),
     * so the listed sessions and the totals cannot disagree on any JSON shape (PR #334 F-059).
     */
    private function viewerExpectedFeedbackSql(int $facultyPk, string $alias = 't'): string
    {
        $details = "{$alias}.faculty_details";
        $master = "{$alias}.faculty_master";

        return "(CASE
            WHEN JSON_VALID({$details}) = 1 THEN
                CASE WHEN JSON_CONTAINS({$details}, JSON_OBJECT('faculty_pk', {$facultyPk}, 'role', 'Teaching')) = 1
                     THEN 1 ELSE 0 END
            WHEN JSON_VALID({$master}) = 1 THEN
                CASE WHEN JSON_CONTAINS({$master}, JSON_QUOTE('{$facultyPk}')) = 1
                     THEN 1 ELSE 0 END
            ELSE 0
        END)";
    }

    /**
     * Base join for pending-feedback-by-student (one row per student × session with attendance).
     *
     * Deduplication strategy (mirrors student-side logic):
     *   - smcm: joined as a DISTINCT subquery → prevents inflation from multiple enrollment rows
     *   - csa:  joined via whereExists → prevents inflation from duplicate attendance records
     *   - tf:   uses COUNT(DISTINCT faculty_pk) → accurately counts unique faculty feedbacks submitted
     *   - session filter: uses TIMESTAMP(END_DATE, session_end_time) <= NOW(IST) → only fully-ended sessions
     */
    private function buildPendingStudentsGroupedBaseQuery(Request $request): \Illuminate\Database\Query\Builder
    {
        $viewerFacultyPk = $this->facultyReportViewerPk();

        // Count distinct faculty PKs submitted per student per session — prevents over-count from duplicate topic_feedback rows.
        // On the faculty portal only the viewer's own feedback counts, matching the
        // single expected feedback in pendingStudentsPendingExpressionSql().
        $feedbackSub = $viewerFacultyPk !== null
            ? DB::raw("(
                SELECT timetable_pk, student_master_pk, COUNT(DISTINCT faculty_pk) as submitted_count
                FROM topic_feedback
                WHERE is_submitted = 1 AND faculty_pk = " . (int) $viewerFacultyPk . "
                GROUP BY timetable_pk, student_master_pk
            ) as tf")
            : DB::raw("(
                SELECT timetable_pk, student_master_pk, COUNT(DISTINCT faculty_pk) as submitted_count
                FROM topic_feedback
                WHERE is_submitted = 1
                GROUP BY timetable_pk, student_master_pk
            ) as tf");

        // Deduplicated enrollment: one row per (course, student) regardless of duplicate smcm entries
        $smcmSub = DB::raw("(
            SELECT DISTINCT course_master_pk, student_master_pk
            FROM student_master_course__map
            WHERE active_inactive = 1
        ) as smcm");

        $query = DB::table('timetable as t')
            ->join('course_master as c', 't.course_master_pk', '=', 'c.pk')
            ->join($smcmSub, 'smcm.course_master_pk', '=', 't.course_master_pk')
            ->join('student_master as sm', 'sm.pk', '=', 'smcm.student_master_pk')
            // Attendance check via EXISTS — avoids row multiplication from duplicate csa records
            ->whereExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('course_student_attendance as csa')
                    ->whereColumn('csa.timetable_pk', 't.pk')
                    ->whereColumn('csa.Student_master_pk', 'sm.pk')
                    ->where('csa.status', '1');
            })
            ->leftJoin($feedbackSub, function ($join) {
                $join->on('tf.timetable_pk', '=', 't.pk')
                    ->on('tf.student_master_pk', '=', 'sm.pk');
            })
            ->where('t.feedback_checkbox', 1)
            // Mirror student page: only include sessions whose end time has passed (IST)
            ->whereRaw("
                TIMESTAMP(
                    t.END_DATE,
                    STR_TO_DATE(
                        TRIM(SUBSTRING_INDEX(t.class_session, '-', -1)),
                        '%h:%i %p'
                    )
                ) <= CONVERT_TZ(NOW(), '+00:00', '+05:30')
            ");

        // A faculty whose roles map no course sees their OT / Participants roster
        // (pendingStudentsFacultyRoster()); everyone else keeps the role course scope.
        $roster = $this->pendingStudentsFacultyRoster();
        if ($roster !== null) {
            $roster === [] ? $query->whereRaw('1 = 0') : $query->whereIn('sm.pk', $roster);
        } else {
            $this->applyFeedbackReportCourseScope($query, 'c.pk');
        }

        // One OT (the OT/ Participants List link) or several (its per-row counts).
        // Narrows only: the scope above still decides who may be listed.
        $studentFilter = $this->pendingStudentsStudentFilter($request);
        if ($studentFilter !== []) {
            $query->whereIn('sm.pk', $studentFilter);
        }

        // Course scope alone still spans every faculty teaching those courses, so the
        // faculty portal narrows to the viewer's own sessions as well. Same predicate
        // the Timetable Session Report uses, so both agree on what "my sessions" is.
        if ($viewerFacultyPk !== null) {
            FacultySessionScope::applyFaculty($query, $viewerFacultyPk, 't');
        }

        if ($request->filled('course_pk')) {
            $this->assertFacultyReportProgramAccess((int) $request->course_pk);
            $query->where('t.course_master_pk', $request->course_pk);
        } elseif ($request->input('course_type') === 'archive') {
            $query->where(function ($q) {
                $q->whereDate('c.end_date', '<', now()->toDateString())
                    ->orWhere('c.active_inactive', 0);
            });
        } else {
            $query->where('c.active_inactive', 1)
                ->whereDate('c.end_date', '>=', now()->toDateString());
        }

        if ($request->filled('session_id')) {
            $query->where('t.pk', $request->session_id);
        }
        if ($request->filled('from_date')) {
            $query->whereDate('t.START_DATE', '>=', $request->from_date);
        }
        if ($request->filled('to_date')) {
            $query->whereDate('t.START_DATE', '<=', $request->to_date);
        }

        return $query;
    }

    /** pendingStudentsFacultyRoster() memo; false = not resolved yet. */
    private array|null|false $pendingFacultyRoster = false;

    /**
     * The students a faculty login may see on Pending Feedback – Students: their
     * OT / Participants roster (UserController::otParticipantRosterStudentPks(), the
     * OTs that list shows them), when their roles map no course at all
     * (get_Role_by_course() = [-1], which left the page empty for every faculty).
     * Null = the usual role course scope applies. Never on the faculty-portal
     * report, which is scoped to the viewer's own sessions instead, and never for a
     * login holding no role at all: get_Role_by_course() gives that one [-1] too,
     * meaning "no course-scoped data", and it keeps seeing nothing here.
     *
     * @return array<int, int>|null student_master pks
     */
    private function pendingStudentsFacultyRoster(): ?array
    {
        if ($this->pendingFacultyRoster !== false) {
            return $this->pendingFacultyRoster;
        }
        if ($this->isFacultySessionFeedbackReport() || get_Role_by_course() !== [-1] || ! get_auth_faculty_master_pk()
            || ! Auth::user()?->roles()->exists()) {
            return $this->pendingFacultyRoster = null;
        }
        $roster = app(UserController::class)->otParticipantRosterStudentPks();

        return $this->pendingFacultyRoster = $roster === null ? null : array_keys($roster);
    }

    /**
     * ?student_pk= (one pk, or several as an array), digits only.
     *
     * @return array<int, int>
     */
    private function pendingStudentsStudentFilter(Request $request): array
    {
        return collect((array) $request->input('student_pk', []))
            ->filter(fn ($v) => is_scalar($v) && ctype_digit((string) $v) && (int) $v > 0)
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Feedback Not Given per student, exactly as Pending Feedback – Students counts
     * it for this viewer under $params (course_pk, course_type, from_date, to_date):
     * the OT/ Participants List shows it per OT and links here with the same filters.
     *
     * @param  array<int, int>  $studentPks
     * @return array<int, int>  student pk => feedback not given (students with none omitted)
     */
    public function pendingFeedbackNotGivenCounts(array $studentPks, array $params): array
    {
        $studentPks = array_values(array_filter(array_map('intval', $studentPks)));
        if ($studentPks === []) {
            return [];
        }
        $request = Request::create('/', 'GET', ['student_pk' => $studentPks, 'filter_feedback_state' => 'not_given'] + $params);

        return $this->buildPendingStudentsAggregateSubquery($request)
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->student_pk => (int) $r->feedback_not_given])
            ->all();
    }

    /**
     * One row per student with aggregate counts and course list (for HAVING / pagination).
     */
    private function buildPendingStudentsAggregateSubquery(Request $request): \Illuminate\Database\Query\Builder
    {
        $pExpr = $this->pendingStudentsPendingExpressionSql();
        // The same expected count the pending column uses: on the faculty portal it
        // is the viewer's own (0 or 1), so "given" cannot count a session the detail
        // rows do not list (PR #334 F-054).
        $expectedExpr = $this->pendingStudentsExpectedExpressionSql();

        $aggSub = (clone $this->buildPendingStudentsGroupedBaseQuery($request))
            ->select([
                'sm.pk as student_pk',
                DB::raw("TRIM(CONCAT(COALESCE(sm.first_name,''),' ',COALESCE(sm.middle_name,''),' ',COALESCE(sm.last_name,''))) as student_name"),
                'sm.email',
                'sm.generated_OT_code',
                // Count per-faculty feedback ITEMS, not sessions: a session with N
                // Teaching faculty contributes N expected feedbacks. This makes the
                // totals match the student feedback page (one feedback per faculty).
                DB::raw("SUM(GREATEST({$pExpr}, 0)) as feedback_not_given"),
                DB::raw("SUM(LEAST(COALESCE(tf.submitted_count, 0), {$expectedExpr})) as feedback_given"),
                DB::raw("GROUP_CONCAT(DISTINCT c.course_name ORDER BY c.course_name SEPARATOR ', ') as course_summary_build"),
            ])
            // sm.pk alone: name parts, email and OT code all hang off the student primary key,
            // so listing them only widened the group sort key.
            ->groupBy('sm.pk');

        $this->applyPendingStudentsFeedbackStateHaving($aggSub, $request);

        return $aggSub;
    }

    /**
     * "Feedback given / not given" filter — expressed over the per-student aggregates.
     */
    private function applyPendingStudentsFeedbackStateHaving($query, Request $request): void
    {
        $pExpr = $this->pendingStudentsPendingExpressionSql();
        $eExpr = $this->pendingStudentsExpectedExpressionSql();

        if ($request->input('filter_feedback_state', 'not_given') === 'given') {
            // "Given" needs at least one session that owed feedback and got it. A
            // session that owed none (expected 0, e.g. the viewer is only Sectional
            // on it) is not evidence of anything given (PR #334 F-050).
            $query->havingRaw("SUM(CASE WHEN {$pExpr} > 0 THEN 1 ELSE 0 END) = 0")
                ->havingRaw("SUM(CASE WHEN {$eExpr} > 0 AND {$pExpr} <= 0 THEN 1 ELSE 0 END) >= 1");
        } else {
            $query->havingRaw("SUM(CASE WHEN {$pExpr} > 0 THEN 1 ELSE 0 END) >= 1");
        }
    }

    /**
     * One page of pending-feedback students, carrying the overall total with it.
     *
     * `pending_total` is a window count over the filtered set — evaluated before ORDER BY and
     * LIMIT, so it is the total number of matching students, not the size of the page. Reading
     * it off any returned row saves running the whole aggregate a second time just to count it.
     *
     * The column is ignored downstream: mergePendingGroupedAggregatesWithDetailRows() copies
     * named fields, so it never reaches the JSON response.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function pendingStudentsPage(
        \Illuminate\Database\Query\Builder $outer,
        string $sortColumn,
        string $sortDirection,
        int $offset,
        int $perPage
    ) {
        return (clone $outer)
            ->select('agg_students.*', DB::raw('COUNT(*) OVER () as pending_total'))
            ->orderBy($sortColumn, $sortDirection)
            ->offset($offset)
            ->limit($perPage)
            ->get();
    }

    /**
     * Student count for the current filters.
     *
     * Same grouping and HAVING as the display query, but selecting only what the HAVING
     * needs: the count does not care about names, emails or the GROUP_CONCAT of course
     * names, and building those for every student only to count the rows was most of the
     * cost. The HAVING itself depends on the aggregates, so the grouping cannot be skipped.
     */
    private function pendingStudentsTotal(Request $request, \Illuminate\Database\Query\Builder $outer): int
    {
        // The search box matches student_name and course_summary_build, which the lean
        // subquery below does not select. Count the full aggregate in that case.
        if ($request->filled('search')) {
            return (clone $outer)->count();
        }

        $countSub = (clone $this->buildPendingStudentsGroupedBaseQuery($request))
            ->select(['sm.pk as student_pk'])
            ->groupBy('sm.pk');

        $this->applyPendingStudentsFeedbackStateHaving($countSub, $request);

        return DB::query()->fromSub($countSub, 'agg_students')->count();
    }

    /**
     * Session rows behind the Pending Students aggregate, for the given students.
     *
     * On the faculty portal each row also carries viewer_expected — the very
     * expression the totals sum ({@see viewerExpectedFeedbackSql()}) — so whether a
     * session is listed is decided by the same SQL that counted it, not by a PHP
     * re-implementation of JSON_CONTAINS (PR #334 F-059).
     */
    private function pendingStudentsDetailQuery(Request $request, array $studentPks): \Illuminate\Database\Query\Builder
    {
        $columns = [
            'sm.pk as student_pk',
            't.pk as timetable_pk',
            't.subject_topic as session_name',
            't.START_DATE as date',
            't.class_session as time',
            'c.course_name',
            't.faculty_details',
            't.faculty_master',
        ];

        $viewerFacultyPk = $this->facultyReportViewerPk();
        if ($viewerFacultyPk !== null) {
            $columns[] = DB::raw($this->viewerExpectedFeedbackSql($viewerFacultyPk, 't') . ' as viewer_expected');
        }

        return $this->buildPendingStudentsGroupedBaseQuery($request)
            ->whereIn('sm.pk', $studentPks)
            ->select($columns)
            ->orderByRaw("TRIM(CONCAT(COALESCE(sm.first_name,''),' ',COALESCE(sm.middle_name,''),' ',COALESCE(sm.last_name,'')))")
            ->orderBy('t.START_DATE');
    }

    /**
     * Attach session rows for each aggregate row (same order as $aggRows).
     *
     * @param  \Illuminate\Support\Collection<int, object>  $aggRows
     */
    private function mergePendingGroupedAggregatesWithDetailRows(Request $request, $aggRows): array
    {
        if ($aggRows->isEmpty()) {
            return [];
        }

        $pks = $aggRows->pluck('student_pk')->all();

        $detailRows = $this->pendingStudentsDetailQuery($request, $pks)->get();

        // Which faculty the student has actually submitted feedback for, keyed by
        // "timetablePk_studentPk" -> [faculty_pk, ...]. Used to mark each faculty
        // row given/not-given.
        $submittedMap = [];
        $ttPks = $detailRows->pluck('timetable_pk')->unique()->values()->all();
        if (!empty($ttPks)) {
            DB::table('topic_feedback')
                ->whereIn('timetable_pk', $ttPks)
                ->whereIn('student_master_pk', $pks)
                ->where('is_submitted', 1)
                ->select('timetable_pk', 'student_master_pk', 'faculty_pk')
                ->get()
                ->each(function ($r) use (&$submittedMap) {
                    $submittedMap[$r->timetable_pk . '_' . $r->student_master_pk][] = (int) $r->faculty_pk;
                });
        }

        // Resolve the feedback faculty list per session up-front, then batch-load names.
        $facultyByRowKey = [];
        $facultyNamePks = [];
        $viewerFacultyPk = $this->facultyReportViewerPk();

        foreach ($detailRows as $idx => $row) {
            $facultyPks = $this->resolveSessionFeedbackFacultyPks($row->faculty_details, $row->faculty_master);

            // A session's expanded rows list one line per Teaching faculty. On the
            // faculty portal the other names are out of scope, so only the viewer's
            // line remains — otherwise the detail contradicts the totals above it.
            if ($viewerFacultyPk !== null) {
                // viewer_expected is the totals' own expression (viewerExpectedFeedbackSql()),
                // so a session the totals do not count is not listed either (F-048, F-059).
                $facultyPks = (int) $row->viewer_expected === 1
                    ? [$viewerFacultyPk]
                    : [];
                // Not Teaching on this session: it owes the viewer nothing
                // (viewerExpectedFeedbackSql() counts it as 0), so it is not listed.
                if (empty($facultyPks)) {
                    $facultyByRowKey[$idx] = null;
                    continue;
                }
            }
            $facultyByRowKey[$idx] = $facultyPks;
            foreach ($facultyPks as $fpk) {
                $facultyNamePks[$fpk] = true;
            }
        }
        $facultyNames = empty($facultyNamePks)
            ? collect()
            : DB::table('faculty_master')->whereIn('pk', array_keys($facultyNamePks))->pluck('full_name', 'pk');

        $studentsByPk = [];
        foreach ($aggRows as $r) {
            $studentsByPk[$r->student_pk] = [
                'student_name' => $r->student_name,
                'email' => $r->email,
                'ot_code' => $r->generated_OT_code,
                'feedback_given' => (int) $r->feedback_given,
                'feedback_not_given' => (int) $r->feedback_not_given,
                'sessions' => [],
            ];
        }

        foreach ($detailRows as $idx => $row) {
            $pk = $row->student_pk;
            if (!isset($studentsByPk[$pk])) {
                continue;
            }

            $submitted = $submittedMap[$row->timetable_pk . '_' . $pk] ?? [];
            $facultyPks = $facultyByRowKey[$idx];
            if ($facultyPks === null) {
                continue;
            }

            $base = [
                'session_name' => $row->session_name,
                'date' => $row->date ? date('d-m-Y', strtotime($row->date)) : '—',
                'time' => $row->time ?? '—',
                'course_name' => $row->course_name,
            ];

            // One detail row per faculty so multi-faculty sessions list each faculty
            // separately and reconcile with the per-faculty totals above.
            if (empty($facultyPks)) {
                $studentsByPk[$pk]['sessions'][] = $base + [
                    'faculty_name' => '—',
                    'feedback_status' => empty($submitted) ? 'not_given' : 'given',
                ];
                continue;
            }

            foreach ($facultyPks as $fpk) {
                $studentsByPk[$pk]['sessions'][] = $base + [
                    'faculty_name' => $facultyNames[$fpk] ?? ('Faculty #' . $fpk),
                    'feedback_status' => in_array($fpk, $submitted, true) ? 'given' : 'not_given',
                ];
            }
        }

        $ordered = [];
        foreach ($aggRows as $r) {
            $ordered[] = $studentsByPk[$r->student_pk];
        }

        return $this->enrichGroupedStudentsWithCourseSummary($ordered);
    }

    /**
     * Faculty a student is expected to give feedback for in a session.
     *
     * Mirrors expected_feedback_count_sql(): when faculty_details JSON is present we
     * return the Teaching-role faculty (the only ones the student feedback form
     * lists); otherwise we fall back to the legacy faculty_master id list.
     *
     * @return array<int>
     */
    private function resolveSessionFeedbackFacultyPks(?string $facultyDetailsJson, $facultyMasterRaw): array
    {
        if (!empty($facultyDetailsJson)) {
            $details = json_decode($facultyDetailsJson, true);
            if (is_array($details)) {
                $teaching = [];
                foreach ($details as $d) {
                    if (($d['role'] ?? null) === 'Teaching' && !empty($d['faculty_pk'])) {
                        $teaching[] = (int) $d['faculty_pk'];
                    }
                }

                return array_values(array_unique($teaching));
            }
        }

        return extract_faculty_ids_from_raw($facultyMasterRaw);
    }

    /**
     * "Pending Feedback Students" dashboard card: the student total Pending Feedback – Students
     * shows on landing (its default course, Active tab, Feedback "Not given"), read from the
     * same grouped endpoint the page loads.
     */
    public function dashboardPendingStudentsCount(): int
    {
        $request = Request::create('/', 'GET', [
            'course_pk' => $this->resolvePendingStudentsDefaultCourseId(),
            'course_type' => 'active',
            'filter_feedback_state' => 'not_given',
        ]);

        // The page's own total (pendingStudentsTotal(), what pendingStudentsGroupedData() falls back
        // to) without the page of rows and their session details, which a count never shows.
        try {
            return $this->pendingStudentsTotal($request, DB::query()->fromSub($this->buildPendingStudentsAggregateSubquery($request), 'agg_students'));
        } catch (\Exception $e) {
            // As before: the grouped-data endpoint logged a failure and the card read 0.
            \Log::error('Pending Students dashboard count error: '.$e->getMessage());

            return 0;
        }
    }

    /**
     * Return student-grouped pending feedback data for accordion view.
     * Uses SQL aggregation + pagination (no full scan into PHP).
     */
    public function pendingStudentsGroupedData(Request $request)
    {
        try {
            $aggSub = $this->buildPendingStudentsAggregateSubquery($request);

            $outer = DB::query()->fromSub($aggSub, 'agg_students');

            if ($request->filled('search')) {
                $raw = '%' . addcslashes(mb_strtolower(trim($request->search)), '%_\\') . '%';
                $outer->where(function ($q) use ($raw) {
                    $q->whereRaw('LOWER(agg_students.student_name) LIKE ?', [$raw])
                        ->orWhereRaw('LOWER(agg_students.email) LIKE ?', [$raw])
                        ->orWhereRaw('LOWER(agg_students.generated_OT_code) LIKE ?', [$raw])
                        ->orWhereRaw('LOWER(COALESCE(agg_students.course_summary_build, "")) LIKE ?', [$raw]);
                });
            }

            $sortBy = $request->input('sort_by', 'student_name');
            $sortDir = strtolower($request->input('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';
            $sortMap = [
                'student_name' => 'student_name',
                'course_summary' => 'course_summary_build',
                'feedback_given' => 'feedback_given',
                'feedback_not_given' => 'feedback_not_given',
            ];
            $sortCol = $sortMap[$sortBy] ?? 'student_name';

            $perPage = max(1, min((int) ($request->per_page ?: 20), 100));
            $page = max(1, (int) ($request->page ?: 1));

            // Take the page and its total in ONE pass. COUNT(*) OVER () is evaluated across the
            // whole filtered set before ORDER BY and LIMIT, so it returns the same number the
            // separate count query did — without re-running the aggregate underneath, which is
            // the expensive part of this report (timetable x enrolment x student, an attendance
            // EXISTS and a feedback sub-aggregate).
            $pageRows = $this->pendingStudentsPage($outer, $sortCol, $sortDir, ($page - 1) * $perPage, $perPage);

            if ($pageRows->isNotEmpty()) {
                $totalStudents = (int) $pageRows->first()->pending_total;
                $totalPages = (int) ceil($totalStudents / $perPage);
            } else {
                // An empty page means either there is nothing to show at all or the requested
                // page is past the end — the window function cannot say which, because it only
                // reports on rows it returned. Fall back to counting, then clamp and re-read, so
                // that asking for page 999 still lands on the last page as it always has.
                $totalStudents = $this->pendingStudentsTotal($request, $outer);
                $totalPages = $totalStudents > 0 ? (int) ceil($totalStudents / $perPage) : 1;
                $page = min($page, max($totalPages, 1));

                if ($totalStudents > 0) {
                    $pageRows = $this->pendingStudentsPage($outer, $sortCol, $sortDir, ($page - 1) * $perPage, $perPage);
                }
            }

            if ($pageRows->isEmpty()) {
                return response()->json([
                    'students' => [],
                    'total' => $totalStudents,
                    'page' => $page,
                    'per_page' => $perPage,
                    'total_pages' => $totalPages,
                ]);
            }

            $paginatedStudents = $this->mergePendingGroupedAggregatesWithDetailRows($request, $pageRows);

            return response()->json([
                'students' => $paginatedStudents,
                'total' => $totalStudents,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => $totalPages,
            ]);
        } catch (\Exception $e) {
            \Log::error('Pending Students Grouped Data Error: ' . $e->getMessage());
            return response()->json(['error' => 'Failed to load grouped data'], 500);
        }
    }



    public function getSessionsByCourse(Request $request)
    {
        try {
            $courseId = $request->course_pk;

            if (!$courseId) {
                return response()->json([]);
            }

            $this->assertFacultyReportProgramAccess((int) $courseId);

            $sessionsQuery = DB::table('timetable')
                ->select('pk', 'subject_topic', 'START_DATE')
                ->where('course_master_pk', $courseId)
                ->where('active_inactive', 1)
                ->where('feedback_checkbox', 1)
                ->orderBy('START_DATE', 'desc');

            $roster = $this->pendingStudentsFacultyRoster();
            if ($roster !== null) {
                // The courses the faculty's roster is enrolled on (see the base query).
                $sessionsQuery->whereIn('course_master_pk', $roster === [] ? [-1] : DB::table('student_master_course__map')
                    ->whereIn('student_master_pk', $roster)->where('active_inactive', 1)->distinct()->pluck('course_master_pk'));
            } else {
                $this->applyFeedbackReportCourseScope($sessionsQuery, 'course_master_pk');
            }

            $sessions = $sessionsQuery->get()
                ->map(function ($item) {
                    $item->label = $item->subject_topic;
                    if ($item->START_DATE) {
                        $item->label .= ' (' . date('d-m-Y', strtotime($item->START_DATE)) . ')';
                    }
                    return $item;
                });

            return response()->json($sessions);
        } catch (\Exception $e) {
            \Log::error('Get Sessions Error: ' . $e->getMessage());
            return response()->json(['error' => 'Failed to load sessions'], 500);
        }
    }




    public function exportPendingStudentsPDF(Request $request)
    {
        try {
            set_time_limit(600);
            ini_set('memory_limit', '2048M');

            $data = $this->buildGroupedExportData($request);

            if (empty($data['students'])) {
                return back()->with('error', 'No pending feedback records found.');
            }

            $data['mode'] = 'pdf';

            $pdf = Pdf::loadView('admin.feedback.pending_students_export', $data)
                ->setPaper('A4', 'portrait')
                ->setOptions([
                    'defaultFont' => 'sans-serif',
                    'isHtml5ParserEnabled' => true,
                    'isRemoteEnabled' => false,
                    'dpi' => 96,
                    'margin_top' => 8,
                    'margin_right' => 8,
                    'margin_bottom' => 8,
                    'margin_left' => 8,
                    'enable_php' => false,
                    'enable_javascript' => false,
                    'enable_css_float' => true,
                ]);

            return $pdf->download('pending_feedback_' . date('Y-m-d_His') . '.pdf');
        } catch (\Exception $e) {
            \Log::error('PDF Export Error: ' . $e->getMessage());
            $errorMessage = 'Failed to export PDF: ' . $e->getMessage();
            if (str_contains($e->getMessage(), 'memory')) {
                $errorMessage = 'Memory limit exceeded. Please apply more filters to reduce the dataset size.';
            }
            return back()->with('error', $errorMessage);
        }
    }

    /**
     * Print view — renders the same template in browser for printing.
     */
    public function printPendingStudents(Request $request)
    {
        try {
            $data = $this->buildGroupedExportData($request);
            $data['mode'] = 'print';

            return view('admin.feedback.pending_students_export', $data);
        } catch (\Exception $e) {
            \Log::error('Print View Error: ' . $e->getMessage());
            return back()->with('error', 'Failed to generate print view: ' . $e->getMessage());
        }
    }

    /**
     * Helper method to get session name
     */
    private function getSessionName($sessionId)
    {
        if (!$sessionId) return 'All Sessions';

        static $sessionCache = [];

        if (!isset($sessionCache[$sessionId])) {
            $sessionCache[$sessionId] = DB::table('timetable')
                ->where('pk', $sessionId)
                ->value('subject_topic');
        }

        return $sessionCache[$sessionId] ?? 'Unknown Session';
    }

    /**
     * Export to Excel — student-grouped view with LBSNAA header
     */
    public function exportPendingStudentsExcel(Request $request)
    {
        try {
            $data = $this->buildGroupedExportData($request);

            if (empty($data['students'])) {
                return back()->with('error', 'No pending feedback records found.');
            }

            return Excel::download(
                new PendingFeedbackExport($data['students'], $data['filters'], $data['export_date'], false),
                'pending_feedback_summary_' . now()->format('Y-m-d_H-i') . '.xlsx'
            );
        } catch (\Exception $e) {
            \Log::error('Excel Export Error: ' . $e->getMessage());
            return back()->with('error', 'Failed to export Excel: ' . $e->getMessage());
        }
    }

    /**
     * Excel export with per-session rows under each student (accordion-style detail).
     */
    public function exportPendingStudentsExcelDetailed(Request $request)
    {
        try {
            $data = $this->buildGroupedExportData($request);

            if (empty($data['students'])) {
                return back()->with('error', 'No pending feedback records found.');
            }

            return Excel::download(
                new PendingFeedbackExport($data['students'], $data['filters'], $data['export_date'], true),
                'pending_feedback_with_details_' . now()->format('Y-m-d_H-i') . '.xlsx'
            );
        } catch (\Exception $e) {
            \Log::error('Excel Detailed Export Error: ' . $e->getMessage());
            return back()->with('error', 'Failed to export Excel: ' . $e->getMessage());
        }
    }

    /**
     * Build student-grouped data array for PDF / Excel / Print exports.
     */
    private function buildGroupedExportData(Request $request): array
    {
        $aggSub = $this->buildPendingStudentsAggregateSubquery($request);
        $rows = $aggSub->orderBy('student_name')->get();
        $students = $this->mergePendingGroupedAggregatesWithDetailRows($request, $rows);

        return [
            'students' => $students,
            'export_date' => now()->format('d-m-Y H:i:s'),
            'filters' => [
                'course' => $this->getCourseName($request->course_pk),
                'session' => $request->session_id ? $this->getSessionName($request->session_id) : 'All Sessions',
                'from_date' => $request->from_date ? date('d-m-Y', strtotime($request->from_date)) : 'All',
                'to_date' => $request->to_date ? date('d-m-Y', strtotime($request->to_date)) : 'All',
                'course_scope' => $request->input('course_type') === 'archive' ? 'Archive' : 'Active',
                'feedback_state' => $this->formatFeedbackStateFilterLabel($request->input('filter_feedback_state', 'not_given')),
            ],
        ];
    }

    private function formatFeedbackStateFilterLabel(?string $value): string
    {
        return match ($value) {
            'given' => 'Feedback: Given (all completed in scope)',
            default => 'Feedback: Not given (has pending)',
        };
    }

    /**
     * Unique course names per student (for table, Excel, PDF).
     */
    private function enrichGroupedStudentsWithCourseSummary(array $students): array
    {
        foreach ($students as &$s) {
            $uniq = [];
            foreach ($s['sessions'] ?? [] as $sess) {
                if (!empty($sess['course_name'])) {
                    $uniq[$sess['course_name']] = true;
                }
            }
            $s['course_summary'] = empty($uniq) ? '—' : implode(', ', array_keys($uniq));
        }
        unset($s);

        return $students;
    }

   
    private function buildExportQuery()
    {
        //  Pre-aggregated feedback (FAST)
        $feedbackSub = DB::raw("
        (
            SELECT 
                timetable_pk,
                student_master_pk,
                COUNT(*) as submitted_count
            FROM topic_feedback
            WHERE is_submitted = 1
            GROUP BY timetable_pk, student_master_pk
        ) as tf
    ");

        return DB::table('timetable as t')

            ->join('course_master as c', 't.course_master_pk', '=', 'c.pk')

            ->join('venue_master as v', 't.venue_id', '=', 'v.venue_id')

            ->join('student_master_course__map as smcm', function ($join) {
                $join->on('smcm.course_master_pk', '=', 't.course_master_pk')
                    ->where('smcm.active_inactive', 1);
            })

            ->join('student_master as sm', 'sm.pk', '=', 'smcm.student_master_pk')

            ->join('course_student_attendance as csa', function ($join) {
                $join->on('csa.timetable_pk', '=', 't.pk')
                    ->on('csa.Student_master_pk', '=', 'sm.pk')
                    ->where('csa.status', '1');
            })

            //  FAST feedback join
            ->leftJoin($feedbackSub, function ($join) {
                $join->on('tf.timetable_pk', '=', 't.pk')
                    ->on('tf.student_master_pk', '=', 'sm.pk');
            })

            ->select([
                't.pk as timetable_pk',
                't.subject_topic',
                'c.course_name',
                'v.venue_name',

                //  simplified (correct instead of wrong JSON[0])
                DB::raw("'Multiple Faculty' as faculty_name"),

                DB::raw("TRIM(CONCAT(
                COALESCE(sm.first_name, ''),
                ' ',
                COALESCE(sm.middle_name, ''),
                ' ',
                COALESCE(sm.last_name, '')
            )) as student_name"),

                'sm.email',
                'sm.contact_no',
                'sm.generated_OT_code',

                't.START_DATE as from_date',
                't.END_DATE as to_date',
                't.class_session',

                //  correct pending logic
                DB::raw("
                (
                    " . expected_feedback_count_sql('t') . "
                )
                -
                COALESCE(tf.submitted_count, 0)
                as pending_count
            ")
            ])

            ->where('t.feedback_checkbox', 1)

            ->where('t.START_DATE', '<=', now())

            ->whereRaw("
            TIMESTAMP(
                t.END_DATE,
                STR_TO_DATE(
                    TRIM(SUBSTRING_INDEX(t.class_session, '-', -1)),
                    '%h:%i %p'
                )
            ) <= NOW()
        ")

            //  only export pending rows
            ->havingRaw('pending_count > 0');
    }

    /**
     * Apply filters to export query
     */
    private function applyExportFilters($query, Request $request)
    {
        // Log incoming filters for debugging
        \Log::info('Export Filters Applied:', $request->all());

        // Course filter
        if ($request->filled('course_pk')) {
            $query->where('t.course_master_pk', $request->course_pk);
        }

        // Session filter (timetable pk)
        if ($request->filled('session_id')) {
            $query->where('t.pk', $request->session_id);
        }

        // Date filters
        if ($request->filled('from_date')) {
            $query->whereDate('t.START_DATE', '>=', $request->from_date);
        }

        if ($request->filled('to_date')) {
            $query->whereDate('t.START_DATE', '<=', $request->to_date);
        }

        // Global search term (from DataTables search box)
        if ($request->filled('ot_name') && !empty($request->ot_name)) {
            $searchTerm = $request->ot_name;
            $query->where(function ($q) use ($searchTerm) {
                $q->where(DB::raw("TRIM(CONCAT(
                COALESCE(sm.first_name, ''),
                ' ',
                COALESCE(sm.middle_name, ''),
                ' ',
                COALESCE(sm.last_name, '')
            ))"), 'LIKE', '%' . $searchTerm . '%')
                    ->orWhere('sm.email', 'LIKE', '%' . $searchTerm . '%')
                    ->orWhere('sm.contact_no', 'LIKE', '%' . $searchTerm . '%')
                    ->orWhere('sm.generated_OT_code', 'LIKE', '%' . $searchTerm . '%')
                    ->orWhere('t.subject_topic', 'LIKE', '%' . $searchTerm . '%')
                    ->orWhere('c.course_name', 'LIKE', '%' . $searchTerm . '%');
            });
        }
    }

    /**
     * Get course name helper
     */
    private function getCourseName($coursePk)
    {
        if (!$coursePk) {
            return 'All Courses';
        }

        $course = DB::table('course_master')
            ->where('pk', $coursePk)
            ->first();

        return $course ? $course->course_name : 'Unknown Course';
    }

    /**
     * DataTable AJAX endpoint
     */
    public function pendingStudentsDataTable(PendingFeedbackDataTable $dataTable)
    {
        try {
            return $dataTable->ajax();
        } catch (\Exception $e) {
            \Log::error('DataTable Error: ' . $e->getMessage());
            return response()->json([
                'error' => true,
                'message' => 'Error loading data: ' . $e->getMessage()
            ], 500);
        }
    }



    /**
     * Display pending feedback summary by user
     */
    /**
     * Pending Feedback Summary View
     */
    public function pendingFeedbackSummary(PendingFeedbackSummaryDataTable $dataTable)
    {
        try {
            $currentDate = Carbon::now()->format('Y-m-d');
            $roleCourseIds = get_Role_by_course();

            $coursesActive = Cache::remember(
                'pending_feedback_courses_active_' . md5($currentDate . json_encode($roleCourseIds)),
                3600,
                function () use ($currentDate, $roleCourseIds) {
                    $q = DB::table('course_master')
                        ->where('active_inactive', 1)
                        ->where(function ($sub) use ($currentDate) {
                            $sub->whereNull('end_date')
                                ->orWhere('end_date', '>=', $currentDate);
                        })
                        ->orderBy('course_name');

                    if (!empty($roleCourseIds)) {
                        $q->whereIn('pk', $roleCourseIds);
                    }

                    return $q->pluck('course_name', 'pk');
                }
            );

            $coursesArchive = Cache::remember(
                'pending_feedback_courses_archive_' . md5($currentDate . json_encode($roleCourseIds)),
                3600,
                function () use ($currentDate, $roleCourseIds) {
                    $q = DB::table('course_master')
                        ->where('active_inactive', 1)
                        ->whereNotNull('end_date')
                        ->where('end_date', '<', $currentDate)
                        ->orderBy('course_name');

                    if (!empty($roleCourseIds)) {
                        $q->whereIn('pk', $roleCourseIds);
                    }

                    return $q->pluck('course_name', 'pk');
                }
            );

            $defaultCoursePk = $coursesActive->keys()->first();

            $sessions = Cache::remember('pending_feedback_sessions', 3600, function () {
                return DB::table('timetable')
                    ->select('pk', 'subject_topic', 'START_DATE')
                    ->where('active_inactive', 1)
                    ->where('feedback_checkbox', 1)
                    ->orderBy('START_DATE', 'desc')
                    ->get()
                    ->mapWithKeys(function ($item) {
                        $label = $item->subject_topic;
                        if ($item->START_DATE) {
                            $label .= ' (' . date('d-m-Y', strtotime($item->START_DATE)) . ')';
                        }
                        return [$item->pk => $label];
                    });
            });

            return $dataTable->render('admin.feedback.pending_feedback_summary', [
                'coursesActive' => $coursesActive,
                'coursesArchive' => $coursesArchive,
                'defaultCoursePk' => $defaultCoursePk,
                'sessions' => $sessions,
            ]);
        } catch (\Exception $e) {
            \Log::error('Pending Feedback Summary View Error: ' . $e->getMessage());
            return back()->with('error', 'Error loading page: ' . $e->getMessage());
        }
    }

    /**
     * Get sessions by course for summary (AJAX)
     */
    public function getSessionsByCourseForSummary(Request $request)
    {
        try {
            $courseId = $request->course_pk;

            if (!$courseId) {
                return response()->json([]);
            }

            $sessions = DB::table('timetable')
                ->select('pk', 'subject_topic', 'START_DATE')
                ->where('course_master_pk', $courseId)
                ->where('active_inactive', 1)
                ->where('feedback_checkbox', 1)
                ->orderBy('START_DATE', 'desc')
                ->get()
                ->map(function ($item) {
                    $item->label = $item->subject_topic;
                    if ($item->START_DATE) {
                        $item->label .= ' (' . date('d-m-Y', strtotime($item->START_DATE)) . ')';
                    }
                    return $item;
                });

            return response()->json($sessions);
        } catch (\Exception $e) {
            \Log::error('Get Sessions Error: ' . $e->getMessage());
            return response()->json(['error' => 'Failed to load sessions'], 500);
        }
    }

    /**
     * DataTable AJAX endpoint for summary
     */
    public function pendingFeedbackSummaryDataTable(PendingFeedbackSummaryDataTable $dataTable)
    {
        try {
            return $dataTable->ajax();
        } catch (\Exception $e) {
            \Log::error('Summary DataTable Error: ' . $e->getMessage());
            return response()->json([
                'error' => true,
                'message' => 'Error loading data: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Export Summary to Excel
     */
    public function exportPendingSummaryExcel(Request $request)
    {
        try {
            $query = $this->buildSummaryExportQuery();
            $this->applySummaryExportFilters($query, $request);

            $students = $query->orderBy('pending_count', 'desc')->get();

            if ($students->isEmpty()) {
                return back()->with('error', 'No pending feedback records found.');
            }

            return Excel::download(
                new PendingFeedbackSummaryExport($students, $request->all()),
                'pending_feedback_summary_' . now()->format('Y-m-d_H-i') . '.xlsx'
            );
        } catch (\Exception $e) {
            \Log::error('Summary Excel Export Error: ' . $e->getMessage());
            return back()->with('error', 'Failed to export Excel: ' . $e->getMessage());
        }
    }

    /**
     * Export summary to Excel with one row per session (pending breakdown).
     */
    public function exportPendingSummaryExcelDetailed(Request $request)
    {
        try {
            $query = $this->buildSummaryDetailExportQuery();
            $this->applySummaryExportFilters($query, $request);

            $students = $query
                ->orderBy('sm.first_name')
                ->orderBy('sm.last_name')
                ->orderBy('c.course_name')
                ->orderBy('t.START_DATE')
                ->orderBy('t.pk')
                ->get();

            if ($students->isEmpty()) {
                return back()->with('error', 'No pending feedback records found.');
            }

            return Excel::download(
                new PendingFeedbackSummaryExport($students, $request->all(), true),
                'pending_feedback_summary_with_details_' . now()->format('Y-m-d_H-i') . '.xlsx'
            );
        } catch (\Exception $e) {
            \Log::error('Summary Excel Detailed Export Error: ' . $e->getMessage());
            return back()->with('error', 'Failed to export Excel: ' . $e->getMessage());
        }
    }

    /**
     * Export Summary to PDF
     */
    /**
     * Export Summary to PDF
     */
    public function exportPendingSummaryPDF(Request $request)
    {
        try {
            set_time_limit(300);
            ini_set('memory_limit', '1024M');

            $query = $this->buildSummaryExportQuery();
            $this->applySummaryExportFilters($query, $request);

            $students = $query->orderBy('pending_count', 'desc')->get();

            if ($students->isEmpty()) {
                return back()->with('error', 'No pending feedback records found.');
            }

            // Get course name if course filter is applied
            $courseName = null;
            if ($request->filled('filter_course_pk')) {
                $course = DB::table('course_master')
                    ->where('pk', $request->filter_course_pk)
                    ->first();
                $courseName = $course ? $course->course_name : null;
            }

            // Get session name if session filter is applied
            $sessionName = null;
            if ($request->filled('filter_session_id')) {
                $session = DB::table('timetable')
                    ->where('pk', $request->filter_session_id)
                    ->first();
                if ($session) {
                    $sessionName = $session->subject_topic;
                    if ($session->START_DATE) {
                        $sessionName .= ' (' . date('d-m-Y', strtotime($session->START_DATE)) . ')';
                    }
                }
            }

            $pdf = Pdf::loadView('admin.feedback.pending_feedback_summary_pdf', [
                'students' => $students,
                'export_date' => now()->format('d-m-Y H:i:s'),
                'total_count' => $students->count(),
                'filters' => $request->all(),
                'courseName' => $courseName,
                'sessionName' => $sessionName  // Pass session name to view
            ])->setPaper('A4', 'landscape');

            return $pdf->download('pending_feedback_summary_' . now()->format('Ymd_His') . '.pdf');
        } catch (\Exception $e) {
            \Log::error('Summary PDF Export Error: ' . $e->getMessage());
            return back()->with('error', 'Failed to export PDF: ' . $e->getMessage());
        }
    }

    private function buildSummaryExportQuery()
    {
        //  Pre-aggregated feedback subquery
        $feedbackSub = DB::raw("
        (
            SELECT 
                timetable_pk,
                student_master_pk,
                COUNT(*) as submitted_count
            FROM topic_feedback
            WHERE is_submitted = 1
            GROUP BY timetable_pk, student_master_pk
        ) as tf
    ");

        return DB::table('timetable as t')

            ->join('course_master as c', 't.course_master_pk', '=', 'c.pk')

            ->join('student_master_course__map as smcm', function ($join) {
                $join->on('smcm.course_master_pk', '=', 't.course_master_pk')
                    ->where('smcm.active_inactive', 1);
            })

            ->join('student_master as sm', 'sm.pk', '=', 'smcm.student_master_pk')

            ->join('course_student_attendance as csa', function ($join) {
                $join->on('csa.timetable_pk', '=', 't.pk')
                    ->on('csa.Student_master_pk', '=', 'sm.pk')
                    ->where('csa.status', '1');
            })

            //  FAST feedback join
            ->leftJoin($feedbackSub, function ($join) {
                $join->on('tf.timetable_pk', '=', 't.pk')
                    ->on('tf.student_master_pk', '=', 'sm.pk');
            })

            ->select([
                DB::raw("CONCAT(
                COALESCE(sm.first_name, ''),
                ' ',
                COALESCE(sm.middle_name, ''),
                ' ',
                COALESCE(sm.last_name, '')
            ) as user_name"),

                'sm.generated_OT_code as ot_code',
                'sm.email',
                'sm.contact_no',
                'c.course_name',

                DB::raw("'Multiple Sessions' as session_info"),

                DB::raw("CONCAT(
                DATE_FORMAT(MIN(t.START_DATE), '%d-%m-%Y'),
                ' to ',
                DATE_FORMAT(MAX(t.START_DATE), '%d-%m-%Y')
            ) as date_range"),

                //  FINAL CORRECT + FAST pending count
                DB::raw("
                SUM(
                    (
                        " . expected_feedback_count_sql('t') . "
                    )
                    -
                    COALESCE(tf.submitted_count, 0)
                ) as pending_count
            ")
            ])

            ->where('t.feedback_checkbox', 1)

            //  TIME FILTER (correct version)
            ->whereRaw("
            TIMESTAMP(
                t.END_DATE,
                STR_TO_DATE(
                    TRIM(SUBSTRING_INDEX(t.class_session, '-', -1)),
                    '%h:%i %p'
                )
            ) <= NOW()
        ")

            ->groupBy(
                // Group on the determining keys only. The name parts, email and contact number
                // all hang off sm.pk, so listing them cannot split a group — it only widens the
                // sort key. c.course_name stays: nothing in this key determines it.
                // Verified equivalent on live data (985 groups either way).
                'sm.pk',
                'c.course_name'
            )

            //  only export users with pending
            ->havingRaw('pending_count > 0');
    }

    /**
     * Per-session rows for detailed Excel export (same filters as summary, no student+course aggregation).
     */
    private function buildSummaryDetailExportQuery()
    {
        $feedbackSub = DB::raw("
        (
            SELECT 
                timetable_pk,
                student_master_pk,
                COUNT(*) as submitted_count
            FROM topic_feedback
            WHERE is_submitted = 1
            GROUP BY timetable_pk, student_master_pk
        ) as tf
    ");

        return DB::table('timetable as t')

            ->join('course_master as c', 't.course_master_pk', '=', 'c.pk')

            ->join('student_master_course__map as smcm', function ($join) {
                $join->on('smcm.course_master_pk', '=', 't.course_master_pk')
                    ->where('smcm.active_inactive', 1);
            })

            ->join('student_master as sm', 'sm.pk', '=', 'smcm.student_master_pk')

            ->join('course_student_attendance as csa', function ($join) {
                $join->on('csa.timetable_pk', '=', 't.pk')
                    ->on('csa.Student_master_pk', '=', 'sm.pk')
                    ->where('csa.status', '1');
            })

            ->leftJoin($feedbackSub, function ($join) {
                $join->on('tf.timetable_pk', '=', 't.pk')
                    ->on('tf.student_master_pk', '=', 'sm.pk');
            })

            ->select([
                DB::raw("CONCAT(
                COALESCE(sm.first_name, ''),
                ' ',
                COALESCE(sm.middle_name, ''),
                ' ',
                COALESCE(sm.last_name, '')
            ) as user_name"),

                'sm.generated_OT_code as ot_code',
                'sm.email',
                'sm.contact_no',
                'c.course_name',

                DB::raw("
                CONCAT(
                    COALESCE(t.subject_topic, 'Session'),
                    ' (',
                    DATE_FORMAT(t.START_DATE, '%d-%m-%Y'),
                    ')'
                ) as session_info
            "),

                DB::raw("DATE_FORMAT(t.START_DATE, '%d-%m-%Y') as date_range"),

                DB::raw("
                (
                    " . expected_feedback_count_sql('t') . "
                )
                -
                COALESCE(tf.submitted_count, 0)
                as pending_count
            "),

                't.class_session',
                't.pk as timetable_pk',
            ])

            ->where('t.feedback_checkbox', 1)

            ->whereRaw("
            TIMESTAMP(
                t.END_DATE,
                STR_TO_DATE(
                    TRIM(SUBSTRING_INDEX(t.class_session, '-', -1)),
                    '%h:%i %p'
                )
            ) <= NOW()
        ")

            ->whereRaw("
            (
                (
                    " . expected_feedback_count_sql('t') . "
                )
                - COALESCE(tf.submitted_count, 0)
            ) > 0
        ");
    }

    /**
     * Restrict summary data to active (current/ongoing) or archive programs when no specific course is chosen.
     */
    private function applySummaryProgramScopeToQuery($query, Request $request): void
    {
        $scope = $request->input('filter_course_scope', 'active');
        $currentDate = Carbon::now()->format('Y-m-d');

        if ($scope === 'archive') {
            $query->whereNotNull('c.end_date')
                ->where('c.end_date', '<', $currentDate);
        } else {
            $query->where(function ($q) use ($currentDate) {
                $q->whereNull('c.end_date')
                    ->orWhere('c.end_date', '>=', $currentDate);
            });
        }
    }

    /**
     * Apply filters to summary export query
     */
    /**
     * Apply filters to summary export query
     */
    private function applySummaryExportFilters($query, Request $request)
    {
        // Apply course filter
        if ($request->filled('filter_course_pk')) {
            $query->where('t.course_master_pk', $request->filter_course_pk);
        } elseif (!$request->filled('filter_session_id')) {
            $this->applySummaryProgramScopeToQuery($query, $request);
        }

        // Apply session filter
        if ($request->filled('filter_session_id')) {
            $query->where('t.pk', $request->filter_session_id);
        }

        // Apply user name filter
        if ($request->filled('filter_user_name')) {
            $query->where(function ($q) use ($request) {
                $q->where('sm.display_name', 'LIKE', '%' . $request->filter_user_name . '%')
                    ->orWhere('sm.first_name', 'LIKE', '%' . $request->filter_user_name . '%')
                    ->orWhere('sm.last_name', 'LIKE', '%' . $request->filter_user_name . '%');
            });
        }

        // Apply email filter
        if ($request->filled('filter_email')) {
            $query->where('sm.email', 'LIKE', '%' . $request->filter_email . '%');
        }

        // Apply date filters
        if ($request->filled('filter_from_date')) {
            $query->whereDate('t.START_DATE', '>=', $request->filter_from_date);
        }

        if ($request->filled('filter_to_date')) {
            $query->whereDate('t.START_DATE', '<=', $request->filter_to_date);
        }

        // Apply global search (ot_name is the DataTable search input)
        if ($request->filled('ot_name')) {
            $searchTerm = $request->ot_name;
            $query->where(function ($q) use ($searchTerm) {
                $q->where(DB::raw("CONCAT(
                COALESCE(sm.first_name, ''),
                ' ',
                COALESCE(sm.middle_name, ''),
                ' ',
                COALESCE(sm.last_name, '')
            )"), 'LIKE', '%' . $searchTerm . '%')
                    ->orWhere('sm.generated_OT_code', 'LIKE', '%' . $searchTerm . '%')
                    ->orWhere('sm.email', 'LIKE', '%' . $searchTerm . '%')
                    ->orWhere('c.course_name', 'LIKE', '%' . $searchTerm . '%')
                    ->orWhere('sm.first_name', 'LIKE', '%' . $searchTerm . '%')
                    ->orWhere('sm.last_name', 'LIKE', '%' . $searchTerm . '%');
            });
        }
    }


    /**
     * Get pending students optimized for export
     */
    private function getPendingStudentsOptimized($course_pk = null)
    {
        // Step 1: Get filtered timetable IDs
        $timetableQuery = DB::table('timetable as t')
            ->select('t.pk')
            ->where('t.feedback_checkbox', 1)
            ->whereRaw("
                TIMESTAMP(
                    t.END_DATE,
                    STR_TO_DATE(
                        TRIM(SUBSTRING_INDEX(t.class_session, '-', -1)),
                        '%h:%i %p'
                    )
                ) <= CONVERT_TZ(NOW(), '+00:00', '+05:30')
            ");

        if ($course_pk) {
            $timetableQuery->where('t.course_master_pk', $course_pk);
        }

        $timetableIds = $timetableQuery->pluck('pk')->toArray();

        if (empty($timetableIds)) {
            return collect();
        }

        // Step 2: Process in chunks for memory efficiency
        $chunkSize = 1000;
        $results = collect();

        foreach (array_chunk($timetableIds, $chunkSize) as $chunk) {
            $query = DB::table('timetable as t')
                ->select([
                    't.pk as timetable_pk',
                    't.subject_topic',
                    'c.course_name',
                    'v.venue_name',
                    'f.full_name as faculty_name',
                    DB::raw("TRIM(CONCAT(sm.first_name,' ',IFNULL(sm.middle_name,''),' ',IFNULL(sm.last_name,''))) as student_name"),
                    'sm.email',
                    'sm.contact_no',
                    'sm.generated_OT_code',
                    't.START_DATE as from_date',
                    DB::raw("DATE_FORMAT(t.START_DATE, '%d-%m-%Y') as formatted_date"),
                    't.class_session'
                ])
                ->join('course_master as c', 't.course_master_pk', '=', 'c.pk')
                ->join('venue_master as v', 't.venue_id', '=', 'v.venue_id')
                ->leftJoin('faculty_master as f', function ($join) {
                    $join->whereRaw("
                        f.pk = (
                            CASE 
                                WHEN JSON_VALID(t.faculty_master) 
                                THEN CAST(JSON_UNQUOTE(JSON_EXTRACT(t.faculty_master, '$[0]')) AS UNSIGNED)
                                ELSE CAST(t.faculty_master AS UNSIGNED)
                            END
                        )
                    ");
                })
                ->join('student_master_course__map as smcm', function ($join) {
                    $join->on('smcm.course_master_pk', '=', 't.course_master_pk')
                        ->where('smcm.active_inactive', 1);
                })
                ->join('student_master as sm', 'sm.pk', '=', 'smcm.student_master_pk')
                ->join('course_student_attendance as csa', function ($join) {
                    $join->on('csa.timetable_pk', '=', 't.pk')
                        ->on('csa.Student_master_pk', '=', 'sm.pk')
                        ->where('csa.status', '1');
                })
                ->leftJoin('topic_feedback as tf', function ($join) {
                    $join->on('tf.timetable_pk', '=', 't.pk')
                        ->on('tf.student_master_pk', '=', 'sm.pk')
                        ->where('tf.is_submitted', 1);
                })
                ->whereIn('t.pk', $chunk)
                ->whereNull('tf.pk')
                ->orderBy('t.START_DATE', 'asc');

            $chunkResults = $query->get();

            // FIXED: Ensure we merge properly
            if ($chunkResults && count($chunkResults) > 0) {
                $results = $results->merge($chunkResults);
            }

            // Clear memory
            unset($chunkResults);
            if (function_exists('gc_collect_cycles')) {
                gc_collect_cycles();
            }
        }

        return $results;
    }

    /**
     * Generate PDF
     */
    private function generatePDF($students, $course_name)
    {
        // FIXED: Ensure $students is a collection, not a string
        if (!($students instanceof Collection)) {
            if (is_array($students)) {
                $students = collect($students);
            } elseif (is_string($students)) {
                $students = collect();
            } else {
                $students = collect();
            }
        }

        $data = [
            'students' => $students,
            'course_name' => $course_name,
            'export_date' => now()->format('d-m-Y H:i:s'),
            'total_count' => $students->count()
        ];

        return PDF::loadView('admin.feedback.pending_students_pdf', $data)
            ->setPaper('A4', 'landscape')
            ->setOption('defaultFont', 'sans-serif')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false);
    }

    /**
     * Get course name helper
     */
    /**
     * Get course name helper - SIMPLIFIED VERSION
     */
    // private function getCourseName($course_pk)
    // {
    //     if (!$course_pk) {
    //         return 'All Courses';
    //     }

    //     try {
    //         // Direct query without caching to avoid issues
    //         $result = DB::table('course_master')
    //             ->where('pk', $course_pk)
    //             ->value('course_name'); // Use value() to get just the course_name

    //         return $result ?: 'All Courses';
    //     } catch (\Exception $e) {
    //         \Log::error('Error getting course name for pk ' . $course_pk . ': ' . $e->getMessage());
    //         return 'All Courses';
    //     }
    // }

    /**
     * Simple slug creation function (alternative to Str::slug)
     */
    private function createSlug($text)
    {
        // Replace spaces and special characters with underscores
        $text = preg_replace('/[^a-zA-Z0-9]+/', '_', $text);

        // Convert to lowercase
        $text = strtolower($text);

        // Trim underscores from start and end
        $text = trim($text, '_');

        // Replace multiple underscores with single
        $text = preg_replace('/_+/', '_', $text);

        return $text;
    }

    /**
     * Get statistics for dashboard
     */
    public function getPendingStats(Request $request)
    {
        $cacheKey = 'pending_stats:' . ($request->course_pk ?? 'all');

        $stats = FeedbackReportCache::remember($cacheKey, FeedbackReportCache::TTL_STATS, function () use ($request) {
            $query = DB::table('timetable as t')
                ->select([
                    DB::raw('COUNT(DISTINCT t.pk) as total_sessions'),
                    DB::raw('COUNT(DISTINCT sm.pk) as total_students'),
                    DB::raw('COUNT(DISTINCT c.pk) as total_courses')
                ])
                ->join('course_master as c', 't.course_master_pk', '=', 'c.pk')
                ->join('student_master_course__map as smcm', 'smcm.course_master_pk', '=', 'c.pk')
                ->join('student_master as sm', 'sm.pk', '=', 'smcm.student_master_pk')
                ->join('course_student_attendance as csa', function ($join) {
                    $join->on('csa.timetable_pk', '=', 't.pk')
                        ->on('csa.Student_master_pk', '=', 'sm.pk')
                        ->where('csa.status', '1');
                })
                ->leftJoin('topic_feedback as tf', function ($join) {
                    $join->on('tf.timetable_pk', '=', 't.pk')
                        ->on('tf.student_master_pk', '=', 'sm.pk')
                        ->where('tf.is_submitted', 1);
                })
                ->where('t.feedback_checkbox', 1)
                ->whereRaw("
                    TIMESTAMP(
                        t.END_DATE,
                        STR_TO_DATE(
                            TRIM(SUBSTRING_INDEX(t.class_session, '-', -1)),
                            '%h:%i %p'
                        )
                    ) <= CONVERT_TZ(NOW(), '+00:00', '+05:30')
                ")
                ->whereNull('tf.pk');

            if ($request->filled('course_pk')) {
                $query->where('t.course_master_pk', $request->course_pk);
            }

            $result = $query->first();

            // FIXED: Ensure we return an object, not a string
            return $result ?: (object) [
                'total_sessions' => 0,
                'total_students' => 0,
                'total_courses' => 0
            ];
        });

        return response()->json($stats);
    }

    /**
     * Pick a default course pk for Feedback Details when "Current courses" is selected and no program filter is set.
     * Matches dashboard "active course" idea (active, end_date not past) and role-scoped list when possible.
     *
     * @param  \Illuminate\Support\Collection<string|int, mixed>  $programs
     */
    private function defaultProgramIdForCurrentCourseFeedbackList($programs, array $roleCourseIds): string
    {
        $keys = $programs->keys()->map(static fn ($k) => (string) $k)->values()->all();

        if ($keys === []) {
            return '';
        }

        if (count($roleCourseIds) === 1) {
            $only = (string) $roleCourseIds[0];
            if (in_array($only, $keys, true)) {
                return $only;
            }
        }

        if (count($keys) === 1) {
            return $keys[0];
        }

        $preferred = DB::table('course_master')
            ->whereIn('pk', $keys)
            ->where('active_inactive', 1)
            ->where('start_year', '<=', now()->toDateString())
            ->whereDate('end_date', '>=', Carbon::today())
            ->orderBy('course_name')
            ->value('pk');

        return $preferred !== null ? (string) $preferred : $keys[0];
    }
}
