<?php

namespace Omr\Http\Controllers;

use Illuminate\Routing\Controller;

use Omr\Models\Exam;
use Omr\Models\Sheet;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $exams = Exam::withCount([
            'sheets',
            'sheets as review_count' => fn ($q) => $q->where('status', 'review'),
            'sheets as failed_count' => fn ($q) => $q->where('status', 'failed'),
            'sheets as waiting_count' => fn ($q) => $q->whereIn('status', ['pending', 'processing']),
        ])->latest()->take(8)->get();

        $totals = [
            'exams' => Exam::count(),
            'sheets' => Sheet::count(),
            'review' => Sheet::where('status', 'review')->count(),
            'waiting' => Sheet::whereIn('status', ['pending', 'processing'])->count(),
        ];

        return view('omr::dashboard', compact('exams', 'totals'));
    }
}
