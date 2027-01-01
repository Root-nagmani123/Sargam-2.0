<?php

namespace Modules\OtsMessMenu\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsBrandedGrid;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\OtsMessMenu\DataTables\MessMenuFeedbackDataTable;
use Modules\OtsMessMenu\Http\Requests\ReportFilterRequest;
use Modules\OtsMessMenu\Http\Requests\StoreFeedbackRequest;
use Modules\OtsMessMenu\Support\ActiveCourses;
use Modules\OtsMessMenu\Support\DailyMenus;
use Modules\OtsMessMenu\Support\MealSlots;

class FeedbackController extends Controller
{
    use ExportsBrandedGrid;

    /** An export builds every row in memory; 24,000 rows took 202 MB and 35 seconds. */
    protected int $exportRowLimit = 10000;

    public function today()
    {
        $studentPk = $this->requireStudentPk();
        $today = now()->toDateString();
        $submittedFeedbacks = DB::table('mess_menu_feedback as f')
            ->join('mess_daily_menus as m', 'm.pk', '=', 'f.mess_daily_menu_pk')
            ->where('f.user_id', auth()->id())->whereDate('m.menu_date', $today)
            ->get(['f.mess_daily_menu_pk as menu_id', 'f.meal_slot', 'f.rating', 'f.feedback', 'f.created_at'])
            ->keyBy(fn ($feedback) => $feedback->menu_id . '|' . $feedback->meal_slot);
        $coursePks = DB::table('student_master_course__map')->where('student_master_pk', $studentPk)
            ->where('active_inactive', 1)->pluck('course_master_pk');
        $menus = DailyMenus::forDate($today, $coursePks);

        return view('otsmessmenu::today', compact('menus', 'today', 'submittedFeedbacks'));
    }

    public function storeFeedback(StoreFeedbackRequest $request)
    {
        $studentPk = $this->requireStudentPk();
        $data = $request->validated();
        $userId = auth()->id();

        DB::transaction(function () use ($data, $userId, $studentPk) {
            // Lock the menu: serialises with edit/delete and with duplicate submissions.
            $menu = DB::table('mess_daily_menus')->where('pk', $data['menu_id'])->lockForUpdate()->first();
            abort_if(! $menu, 404);
            abort_unless(DB::table('student_master_course__map')->where('student_master_pk', $studentPk)
                ->where('course_master_pk', $menu->course_master_pk)->where('active_inactive', 1)->exists(), 403);

            $alreadySubmitted = DB::table('mess_menu_feedback')->where('user_id', $userId)
                ->where('mess_daily_menu_pk', $data['menu_id'])->where('meal_slot', $data['meal_slot'])->exists();
            if ($alreadySubmitted) {
                throw ValidationException::withMessages([
                    'feedback' => 'You have already submitted feedback for this meal. Submitted feedback cannot be changed or removed.',
                ]);
            }
            DB::table('mess_menu_feedback')->insert([
                'mess_daily_menu_pk' => $data['menu_id'],
                'meal_slot' => $data['meal_slot'],
                'user_id' => $userId,
                'rating' => $data['rating'],
                'feedback' => trim($data['feedback'] ?? ''),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return redirect()->route('mess-menu.today')->with('success', 'Thank you. Your ' . $data['meal_slot'] . ' feedback has been submitted.');
    }

    public function feedbackListing(MessMenuFeedbackDataTable $dataTable)
    {
        $courses = ActiveCourses::grouped();
        return $dataTable->render('otsmessmenu::feedback-listing', compact('courses'));
    }

    public function feedbackExport(ReportFilterRequest $request, MessMenuFeedbackDataTable $dataTable, string $format)
    {
        $filters = $request->validated();
        $rows = $dataTable->exportQuery($filters)->orderByDesc('f.created_at')->limit($this->exportRowLimit + 1)->get();
        if ($rows->count() > $this->exportRowLimit) {
            throw ValidationException::withMessages([
                'date_from' => 'This download has more than ' . number_format($this->exportRowLimit) . ' feedback entries. Choose a course or a shorter date range.',
            ])->redirectTo(route('mess-menu.feedback.listing'));
        }
        $columns = [
            // Keys match the grid's columns, which ?cols= names
            'menu_date' => ['heading' => 'Menu Date', 'class' => 'col-date', 'value' => fn ($row) => date('d-m-Y', strtotime($row->menu_date))],
            'course_name' => ['heading' => 'Course', 'class' => 'col-course', 'value' => fn ($row) => (string) $row->course_name],
            'meal_slot' => ['heading' => 'Meal', 'class' => 'col-meal', 'value' => fn ($row) => (string) $row->meal_slot],
            'rating' => ['heading' => 'Rating', 'class' => 'col-rating', 'value' => fn ($row) => (int) $row->rating . '/5'],
            'feedback' => ['heading' => 'Feedback', 'class' => 'col-feedback', 'value' => fn ($row) => $format === 'excel' ? $this->excelSafe((string) $row->feedback) : (string) $row->feedback],
            'submitted_at' => ['heading' => 'Submitted At', 'class' => 'col-submitted', 'value' => fn ($row) => date('d-m-Y h:i A', strtotime($row->submitted_at))],
        ];
        $parts = [];
        if (! empty($filters['course'])) {
            $parts[] = 'Course: ' . DB::table('course_master')->where('pk', $filters['course'])->value('course_name');
        }
        if (! empty($filters['date_from']) || ! empty($filters['date_to'])) {
            $parts[] = 'Menu Date: ' . ($filters['date_from'] ?? 'Any') . ' to ' . ($filters['date_to'] ?? 'Any');
        }
        if (! empty($filters['search'])) {
            $parts[] = 'Search: ' . $filters['search'];
        }
        return $this->brandedGridResponse(
            $format, 'Mess Menu Feedback Report', 'MessMenuFeedback', $rows, $this->resolveExportColumns($columns, $request),
            $parts ? implode('  |  ', $parts) : null,
            ['emptyText' => 'No feedback found for the selected filters', 'pdfEngine' => 'mpdf', 'columnStyles' => '.col-date { width: 10%; } .col-course { width: 20%; } .col-meal { width: 10%; } .col-rating { width: 9%; } .col-feedback { width: 32%; } .col-submitted { width: 19%; }']
        );
    }

    public function feedbackAverageReport(ReportFilterRequest $request)
    {
        $filters = $request->validated();
        $courses = ActiveCourses::grouped();
        $averages = collect();
        $overall = null;
        $courseName = null;

        if ($filters) {
            $courseName = DB::table('course_master')->where('pk', $filters['course'])->value('course_name');
            $averages = $this->feedbackAverageData($filters);
            $responses = (int) $averages->sum('responses');
            $overall = $responses > 0
                ? (float) $averages->sum(fn ($row) => (float) $row->average_rating * (int) $row->responses) / $responses
                : null;
        }

        return view('otsmessmenu::feedback-average', compact('courses', 'filters', 'averages', 'overall', 'courseName'));
    }

    public function feedbackAverageExport(ReportFilterRequest $request, string $format)
    {
        $filters = $request->validated();
        $averages = $this->feedbackAverageData($filters);
        $courseName = DB::table('course_master')->where('pk', $filters['course'])->value('course_name');
        $rows = collect();
        foreach ($averages as $average) {
            $rows->push((object) [
                'section' => 'Average rating', 'meal_slot' => $average->meal_slot,
                'rating' => $this->formatAverageRating((float) $average->average_rating) . '/5',
                'responses' => (int) $average->responses,
            ]);
        }
        $responses = (int) $averages->sum('responses');
        if ($responses > 0) {
            $rows->push((object) [
                'section' => 'Overall average', 'meal_slot' => 'All meals',
                'rating' => $this->formatAverageRating((float) $averages->sum(fn ($row) => (float) $row->average_rating * (int) $row->responses) / $responses) . '/5',
                'responses' => $responses,
            ]);
        }
        $columns = [
            'section' => ['heading' => 'Report', 'class' => 'col-section', 'value' => fn ($row) => $row->section],
            'meal_slot' => ['heading' => 'Meal', 'class' => 'col-meal', 'value' => fn ($row) => $row->meal_slot],
            'rating' => ['heading' => 'Rating', 'class' => 'col-rating', 'value' => fn ($row) => $row->rating],
            'responses' => ['heading' => 'Responses', 'class' => 'col-responses', 'value' => fn ($row) => $row->responses],
        ];
        return $this->brandedGridResponse(
            $format, 'Mess Menu Average Ratings and Feedback', 'MessMenuAverageFeedback', $rows, $columns,
            'Course: ' . $courseName . '  |  Menu Date: ' . $filters['date_from'] . ' to ' . $filters['date_to'],
            ['emptyText' => 'No ratings found for the selected course and dates', 'pdfEngine' => 'mpdf', 'columnStyles' => '.col-section { width: 30%; } .col-meal { width: 30%; } .col-rating { width: 20%; } .col-responses { width: 20%; }']
        );
    }

    private function feedbackAverageData(array $filters)
    {
        return DB::table('mess_menu_feedback as f')
            ->join('mess_daily_menus as m', 'm.pk', '=', 'f.mess_daily_menu_pk')
            ->where('m.course_master_pk', $filters['course'])
            ->whereDate('m.menu_date', '>=', $filters['date_from'])
            ->whereDate('m.menu_date', '<=', $filters['date_to'])
            ->whereNotNull('f.rating')
            ->selectRaw('f.meal_slot, AVG(f.rating) as average_rating, COUNT(f.rating) as responses')
            ->groupBy('f.meal_slot')->get()
            ->sortBy(function ($row) {
                $position = array_search($row->meal_slot, MealSlots::ALL, true);

                return $position === false ? count(MealSlots::ALL) : $position;
            })->values();
    }

    private function formatAverageRating(float $rating): string
    {
        return rtrim(rtrim(number_format($rating, 2, '.', ''), '0'), '.');
    }

    private function requireStudentPk(): int
    {
        $studentPk = auth_student_master_pk();
        abort_unless($studentPk !== null && ctype_digit((string) $studentPk), 403, 'This page is available to students only.');
        return (int) $studentPk;
    }

    /** Stops student text from being run as a spreadsheet formula. */
    private function excelSafe(string $value): string
    {
        return preg_match('/^\s*[=+\-@]/', $value) ? "'" . $value : $value;
    }
}
