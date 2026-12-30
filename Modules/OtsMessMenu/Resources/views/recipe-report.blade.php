@extends('admin.layouts.master')

@section('title', 'Mess Menu Recipe Report')
@section('content')
<div class="container-fluid">
    <x-breadcrum title="Mess Menu Recipe Report" :showBack="false" />
    @if($errors->any())
        <div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif
    <div class="card rounded-3 mb-3">
        <div class="card-body p-3">
            <form method="GET" action="{{ route('mess-menu.recipe-report') }}" class="row g-3 align-items-end">
                <div class="col-md-6">
                    <label for="recipeReportCourse" class="form-label fw-semibold small mb-1">Course <span class="text-danger">*</span></label>
                    <select id="recipeReportCourse" name="course" class="form-select" required>
                        <option value="">Select course</option>
                        @foreach($courses as $group => $groupCourses)<optgroup label="{{ $group }}">@foreach($groupCourses as $course)<option value="{{ $course->pk }}" @selected(($filters['course'] ?? '') == $course->pk)>{{ $course->course_name }}</option>@endforeach</optgroup>@endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="recipeReportMeal" class="form-label fw-semibold small mb-1">Meal type</label>
                    <select id="recipeReportMeal" name="meal" class="form-select">
                        <option value="">All</option>
                        @foreach($meals as $meal)<option value="{{ $meal }}" @selected(($filters['meal'] ?? '') === $meal)>{{ $meal }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">View</button>
                    <a href="{{ route('mess-menu.recipe-report') }}" class="btn btn-outline-secondary" title="Reset filters"><i class="bi bi-arrow-counterclockwise"></i></a>
                </div>
            </form>
        </div>
    </div>

    @if($report)
        <div class="d-flex justify-content-end flex-wrap gap-2 mb-3">
            <a class="btn btn-outline-danger" href="{{ route('mess-menu.recipe-report.export', ['format' => 'pdf'] + $filters) }}"><i class="bi bi-filetype-pdf me-1"></i>Download PDF</a>
            <a class="btn btn-outline-success" href="{{ route('mess-menu.recipe-report.export', ['format' => 'excel'] + $filters) }}"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Download Excel</a>
        </div>
        <div class="card rounded-3 mb-3">
            <div class="card-body text-center border-bottom p-3 p-md-4">
                <img src="{{ asset('images/lbsnaa_logo.jpg') }}" alt="LBSNAA" style="height:56px" class="mb-2">
                <div class="fw-bold text-primary">Lal Bahadur Shastri National Academy of Administration</div>
                <h2 class="h5 fw-bold mt-3 mb-2">{{ $report['courseName'] }}</h2>
                <div>Number of menu days: <strong>{{ $report['days'] }}</strong> <span class="text-secondary mx-1">|</span> Meal type: <strong>{{ $report['meal'] }}</strong></div>
                <div class="small text-secondary mt-1">Counts menus up to today.</div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th style="width:90px">S. No.</th><th>Recipe</th><th class="text-center" style="width:160px">Times cooked</th></tr></thead>
                    @forelse($report['rows']->groupBy('meal_slot') as $meal => $recipes)
                        <tbody>
                            <tr class="table-light"><th colspan="3" scope="rowgroup">{{ $meal }}</th></tr>
                            @foreach($recipes as $row)
                                <tr><td>{{ $loop->iteration }}</td><td>{{ $row->recipe }}</td><td class="text-center">{{ $row->times }}</td></tr>
                            @endforeach
                        </tbody>
                    @empty
                        <tbody><tr><td colspan="3" class="text-center text-secondary py-4">No recipes found for this course and meal type.</td></tr></tbody>
                    @endforelse
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
