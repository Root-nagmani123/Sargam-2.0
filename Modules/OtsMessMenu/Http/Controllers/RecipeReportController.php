<?php

namespace Modules\OtsMessMenu\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsBrandedGrid;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Modules\OtsMessMenu\Exports\RecipeReportExport;
use Modules\OtsMessMenu\Http\Requests\RecipeReportRequest;
use Modules\OtsMessMenu\Support\ActiveCourses;
use Modules\OtsMessMenu\Support\MealSlots;
use Modules\OtsMessMenu\Support\RecipeCounts;

class RecipeReportController extends Controller
{
    use ExportsBrandedGrid;

    public function index(RecipeReportRequest $request)
    {
        $filters = $request->validated();

        return view('otsmessmenu::recipe-report', [
            'courses' => ActiveCourses::grouped(),
            'meals' => MealSlots::ALL,
            'filters' => $filters,
            'report' => $filters ? RecipeCounts::forCourse((int) $filters['course'], $filters['meal'] ?? null) : null,
        ]);
    }

    public function export(RecipeReportRequest $request, string $format)
    {
        $filters = $request->validated();
        $report = RecipeCounts::forCourse((int) $filters['course'], $filters['meal'] ?? null);
        $title = 'Mess Menu Recipe Report';
        $fileBase = 'MessMenuRecipeReport_' . Str::slug($report['courseName']);
        $summary = 'Course: ' . $report['courseName'] . '  |  Meal Type: ' . $report['meal'] . '  |  Number of Menu Days: ' . $report['days'];
        $columns = [
            'sno' => ['heading' => 'S. No.', 'class' => 'col-sno', 'value' => fn ($row, $index) => $index + 1],
            'meal' => ['heading' => 'Meal Type', 'class' => 'col-meal', 'value' => fn ($row) => $row->meal_slot],
            'recipe' => ['heading' => 'Recipe', 'class' => 'col-recipe', 'value' => fn ($row) => $row->recipe],
            'times' => ['heading' => 'Times Cooked', 'class' => 'col-times', 'value' => fn ($row) => $row->times],
        ];

        if ($format === 'excel') {
            return Excel::download(
                new RecipeReportExport($title, $report['rows'], $columns, now()->format('d-m-Y h:i A'), $summary, ['sno', 'times']),
                $fileBase . '_' . now()->format('YmdHis') . '.xlsx'
            );
        }

        return $this->brandedGridResponse($format, $title, $fileBase, $report['rows'], $columns, $summary, [
            'emptyText' => 'No recipes found for the selected course and meal type',
            'pdfEngine' => 'mpdf',
            'columnStyles' => '.meta { font-size: 10px; color: #1f2937; } .col-sno { width: 10%; } .col-meal { width: 20%; } .col-recipe { width: 52%; } .col-times { width: 18%; }',
        ]);
    }
}
