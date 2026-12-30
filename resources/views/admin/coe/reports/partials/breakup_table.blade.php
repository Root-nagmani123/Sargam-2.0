{{-- Subject-wise Breakup of Marks, on screen, in print and in the PDF: CoeReportData::breakup(). --}}
@php
    $max = fn (?float $v) => $v === null ? '' : '/ '.\App\Services\COE\CoeReportData::number($v);
    $mark = fn ($v) => is_float($v) ? number_format($v, 2, '.', '') : ($v ?? '—');
@endphp
<table class="rep-grid-table rep-merit">
    <thead>
        <tr>
            <th>#</th><th>Roll No.</th><th>OT Code</th><th>Officer Trainee</th><th>Service</th>
            @foreach ($subjects as $s)
                <th>{{ $s['name'] }}<br>{{ $max($s['max']) }}</th>
            @endforeach
            <th>Total (A)<br>{{ $max($maxA) }}</th>
            <th>Director Assessment<br>{{ $max($maxB) }}</th>
            <th>Grand Total (A+B)<br>{{ $max($max_total) }}</th>
            @foreach ($qualifying as $paper => $m)
                <th>{{ $paper }}<br>{{ $max($m) }}</th>
            @endforeach
            <th>Pass</th>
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
                @foreach ($subjects as $key => $s)
                    <td>{{ $mark($r['subjects'][$key] ?? null) }}</td>
                @endforeach
                <td>{{ $mark($r['total_a']) }}</td>
                <td>{{ $mark($r['director']) }}</td>
                <td>
                    @if ($r['grand'] === null)
                        —
                    @else
                        <b>{{ $mark($r['grand']) }}</b><br><small>{{ $max($max_total) }}</small>
                    @endif
                </td>
                @foreach ($qualifying as $paper => $m)
                    <td>{{ $mark($r['qualifying'][$paper]) }}</td>
                @endforeach
                <td>
                    @if ($r['result'] === null)
                        —
                    @else
                        <span class="rep-result rep-result--{{ strtolower($r['result']) }}">{{ strtoupper($r['result']) }}</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="{{ 9 + count($subjects) + count($qualifying) }}" class="text-center">No Officer Trainees to show.</td></tr>
        @endforelse
    </tbody>
</table>
