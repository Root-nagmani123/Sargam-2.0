@extends('admin.layouts.master')

@section('title', 'Mess Menu Average Ratings and Feedback')
@push('styles')
@include('otsmessmenu::partials.styles')
@endpush
@section('content')
<div class="container-fluid mess-menu-page">
    <x-breadcrum title="Mess Menu Average Ratings and Feedback" :showBack="false" />
    @if($errors->any())
        <div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        @include('otsmessmenu::partials.tabs')
        @if($filters)
            @include('otsmessmenu::partials.download', ['pdf' => route('mess-menu.feedback.average.export', ['format' => 'pdf'] + $filters), 'excel' => route('mess-menu.feedback.average.export', ['format' => 'excel'] + $filters)])
        @endif
    </div>
    <div class="card rounded-3">
        <div class="card-body p-3 p-md-4">
            <form method="GET" action="{{ route('mess-menu.feedback.average') }}" class="d-flex flex-wrap align-items-center gap-3 programme-dt-toolbar">
                <span class="programme-dt-filters-label">Filters</span>
                <div class="programme-dt-filter-select mm-filter-course">
                    <select id="averageCourse" name="course" class="form-select" data-searchable="true" data-placeholder="Select course" aria-label="Course" required>
                        <option value="">Select course</option>
                        @include('otsmessmenu::partials.course-options', ['selected' => $filters['course'] ?? ''])
                    </select>
                </div>
                <label class="mm-filter-date"><span>From</span><input type="date" id="averageDateFrom" name="date_from" class="form-control" value="{{ $filters['date_from'] ?? '' }}" aria-label="Menu date from" required></label>
                <label class="mm-filter-date"><span>To</span><input type="date" id="averageDateTo" name="date_to" class="form-control" value="{{ $filters['date_to'] ?? '' }}" aria-label="Menu date to" required></label>
                <button type="submit" class="btn ds-btn-submit">View</button>
                <a href="{{ route('mess-menu.feedback.average') }}" class="btn programme-dt-btn-reset d-inline-flex align-items-center">Reset Filters</a>
            </form>
            @if($filters)
                <h2 class="h6 fw-semibold mt-4 mb-1">Average ratings by meal</h2>
                <p class="text-body-secondary small mb-3">{{ $courseName }} · {{ $filters['date_from'] }} to {{ $filters['date_to'] }}</p>
                <div class="programme-dt-panel"><div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                    <thead><tr><th>Meal</th><th>Average rating</th><th>Responses</th></tr></thead>
                    <tbody>
                        @forelse($averages as $average)
                            <tr><td>{{ $average->meal_slot }}</td><td class="text-warning">{{ rtrim(rtrim(number_format((float) $average->average_rating, 2, '.', ''), '0'), '.') }} / 5</td><td>{{ $average->responses }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="text-center text-secondary py-4">No ratings found for this course and date range.</td></tr>
                        @endforelse
                    </tbody>
                    @if($overall !== null)<tfoot><tr class="fw-semibold"><td>Overall average</td><td class="text-warning">{{ rtrim(rtrim(number_format($overall, 2, '.', ''), '0'), '.') }} / 5</td><td>{{ $averages->sum('responses') }}</td></tr></tfoot>@endif
                </table>
                </div></div>
            @endif
        </div>
    </div>
</div>
@endsection
