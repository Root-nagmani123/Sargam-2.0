@extends('admin.layouts.master')

@section('title', 'Mess Menu Recipe Report')
@push('styles')
@include('otsmessmenu::partials.styles')
@endpush
@section('content')
<div class="container-fluid mess-menu-page">
    <x-breadcrum title="Mess Menu Recipe Report" :showBack="false" />
    @if($errors->any())
        <div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        @include('otsmessmenu::partials.tabs')
        @if($report)
            @include('otsmessmenu::partials.download', ['pdf' => route('mess-menu.recipe-report.export', ['format' => 'pdf'] + $filters), 'excel' => route('mess-menu.recipe-report.export', ['format' => 'excel'] + $filters)])
        @endif
    </div>
    <div class="card rounded-3">
        <div class="card-body p-3 p-md-4">
            <form method="GET" action="{{ route('mess-menu.recipe-report') }}" class="d-flex flex-wrap align-items-center gap-3 programme-dt-toolbar">
                <span class="programme-dt-filters-label">Filters</span>
                <div class="programme-dt-filter-select mm-filter-course">
                    <select id="recipeReportCourse" name="course" class="form-select" data-searchable="true" data-placeholder="Select course" aria-label="Course" required>
                        <option value="">Select course</option>
                        @include('otsmessmenu::partials.course-options', ['selected' => $filters['course'] ?? ''])
                    </select>
                </div>
                <div class="programme-dt-filter-select">
                    <select id="recipeReportMeal" name="meal" class="form-select" data-searchable="true" data-placeholder="All meals" aria-label="Meal type">
                        <option value="">All meals</option>
                        @foreach($meals as $meal)<option value="{{ $meal }}" @selected(($filters['meal'] ?? '') === $meal)>{{ $meal }}</option>@endforeach
                    </select>
                </div>
                <button type="submit" class="btn ds-btn-submit">View</button>
                <a href="{{ route('mess-menu.recipe-report') }}" class="btn programme-dt-btn-reset d-inline-flex align-items-center">Reset Filters</a>
            </form>
            @if($report)
                <div class="text-center my-4">
                    <img src="{{ asset('images/lbsnaa_logo.jpg') }}" alt="LBSNAA" style="height:56px" class="mb-2">
                    <div class="fw-bold text-primary">Lal Bahadur Shastri National Academy of Administration</div>
                    <h2 class="h5 fw-bold mt-3 mb-2">{{ $report['courseName'] }}</h2>
                    <div>Number of menu days: <strong>{{ $report['days'] }}</strong> <span class="text-secondary mx-1">|</span> Meal type: <strong>{{ $report['meal'] }}</strong></div>
                    <div class="small text-secondary mt-1">Counts menus up to today.</div>
                </div>
                <div class="programme-dt-panel"><div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                    <thead><tr><th>S. No.</th><th>Recipe</th><th>Times cooked</th></tr></thead>
                    @forelse($report['rows']->groupBy('meal_slot') as $meal => $recipes)
                        <tbody>
                            <tr class="table-light"><th colspan="3" scope="rowgroup">{{ $meal }}</th></tr>
                            @foreach($recipes as $row)
                                <tr><td>{{ $loop->iteration }}</td><td>{{ $row->recipe }}</td><td>{{ $row->times }}</td></tr>
                            @endforeach
                        </tbody>
                    @empty
                        <tbody><tr><td colspan="3" class="text-center text-secondary py-4">No recipes found for this course and meal type.</td></tr></tbody>
                    @endforelse
                </table>
                </div></div>
            @endif
        </div>
    </div>
</div>
@endsection
