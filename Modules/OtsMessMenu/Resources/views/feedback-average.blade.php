@extends('admin.layouts.master')

@section('title', 'Mess Menu Average Ratings and Feedback')
@section('content')
<div class="container-fluid">
    <x-breadcrum title="Mess Menu Average Ratings and Feedback" :showBack="false">
        <a href="{{ route('mess-menu.feedback.listing') }}" class="btn btn-outline-secondary"><i class="bi bi-chat-square-text me-1"></i>Feedback</a>
    </x-breadcrum>
    @if($errors->any())
        <div class="alert alert-danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif
    <div class="card rounded-3 mb-3">
        <div class="card-body p-3">
            <form method="GET" action="{{ route('mess-menu.feedback.average') }}" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label for="averageCourse" class="form-label fw-semibold small mb-1">Course</label>
                    <select id="averageCourse" name="course" class="form-select" required>
                        <option value="">Select course</option>
                        @foreach($courses as $group => $groupCourses)<optgroup label="{{ $group }}">@foreach($groupCourses as $course)<option value="{{ $course->pk }}" @selected(($filters['course'] ?? '') == $course->pk)>{{ $course->course_name }}</option>@endforeach</optgroup>@endforeach
                    </select>
                </div>
                <div class="col-md-3"><label for="averageDateFrom" class="form-label fw-semibold small mb-1">From date</label><input type="date" id="averageDateFrom" name="date_from" class="form-control" value="{{ $filters['date_from'] ?? '' }}" required></div>
                <div class="col-md-3"><label for="averageDateTo" class="form-label fw-semibold small mb-1">To date</label><input type="date" id="averageDateTo" name="date_to" class="form-control" value="{{ $filters['date_to'] ?? '' }}" required></div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">View</button>
                    <a href="{{ route('mess-menu.feedback.average') }}" class="btn btn-outline-secondary" title="Reset filters"><i class="bi bi-arrow-counterclockwise"></i></a>
                </div>
            </form>
        </div>
    </div>

    @if($filters)
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div class="text-secondary">{{ $courses[$filters['course']] ?? '' }} · {{ $filters['date_from'] }} to {{ $filters['date_to'] }}</div>
            <div class="d-flex gap-2">
                <a class="btn btn-outline-danger" href="{{ route('mess-menu.feedback.average.export', ['format' => 'pdf'] + $filters) }}"><i class="bi bi-filetype-pdf me-1"></i>Download PDF</a>
                <a class="btn btn-outline-success" href="{{ route('mess-menu.feedback.average.export', ['format' => 'excel'] + $filters) }}"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Download Excel</a>
            </div>
        </div>
        <div class="card rounded-3 mb-3">
            <div class="card-header bg-white fw-semibold">Average ratings by meal</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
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
            </div>
        </div>
    @endif
</div>
@endsection
