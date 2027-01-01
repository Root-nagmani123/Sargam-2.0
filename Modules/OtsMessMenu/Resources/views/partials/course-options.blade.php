@foreach($courses as $group => $groupCourses)
    <optgroup label="{{ $group }}">
        @foreach($groupCourses as $course)<option value="{{ $course->pk }}" @selected(($selected ?? '') == $course->pk)>{{ $course->course_name }}</option>@endforeach
    </optgroup>
@endforeach
