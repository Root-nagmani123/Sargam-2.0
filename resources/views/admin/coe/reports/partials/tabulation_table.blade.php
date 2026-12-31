{{-- Final Marks Tabulation, on screen, in print and in the PDF: CoeReportData::tabulation(). --}}
@php $columns = array_merge([], ...array_column($groups, 'columns')); @endphp
<table class="rep-grid-table rep-merit">
    <thead>
        <tr>
            <th colspan="5"></th>
            @foreach ($groups as $group)
                <th colspan="{{ count($group['columns']) }}">{{ $group['name'] }}</th>
            @endforeach
        </tr>
        <tr>
            <th>#</th><th>Roll No.</th><th>OT Code</th><th>Officer Trainee</th><th>Service</th>
            @foreach ($columns as $col)
                <th>{{ $col }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $r)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $r['roll'] ?: '—' }}</td>
                <td>{{ $r['code'] ?: '—' }}</td>
                <td>{{ $r['name'] }}</td>
                <td>{{ $r['service'] ?: '—' }}</td>
                @foreach ($columns as $key => $col)
                    @php $mark = $r['marks'][$key] ?? null; @endphp
                    <td>{{ is_float($mark) ? \App\Services\COE\CoeReportData::number($mark) : ($mark ?? '—') }}</td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ 5 + count($columns) }}" class="text-center">No Officer Trainees to show.</td></tr>
        @endforelse
    </tbody>
</table>
