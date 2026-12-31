@extends('admin.coe.duty_pay.layout')

{{-- Honorarium (Figma "COE Duty Pay › Honorarium Report"): per person, invigilation sessions on the course's
     frozen seating plans (role-wise rate) and the answer sheets they evaluated (DutyPayService::honorarium). --}}
@php
    use App\Services\COE\DutyPayService as DP;
    use App\Http\Controllers\Admin\COE\CoeDutyPayController as C;
    $rs = fn ($n) => number_format((float) $n);
    $query = array_filter(['course' => $course, 'drive' => $drive, 'type' => $type]);
    $lines = fn ($items) => collect($items)->map(fn ($l) => e($l))->implode('<br>');
@endphp

@section('page')
    <div class="rep-card rep-toolbar programme-dt-toolbar coe-toolbar">
        <form method="GET" action="{{ route('admin.coe.duty-pay.honorarium') }}">
            <span class="programme-dt-filters-label">Filter</span>
            <div class="programme-dt-filter-select coe-filter-wide">
                    <select data-placeholder="Course" name="course" class="form-select" data-dp-auto aria-label="Course">
                    @forelse ($courses as $pk => $name)
                        <option value="{{ $pk }}" @selected($course === (int) $pk)>{{ $name }}</option>
                    @empty
                        <option value="">No duties yet</option>
                    @endforelse
                </select>
</div>
            <div class="programme-dt-filter-select coe-filter-wide">
                    <select data-placeholder="Examination" name="drive" class="form-select" data-dp-auto aria-label="Examination">
                    <option value="">All</option>
                    @foreach ($drives as $id => $name)
                        <option value="{{ $id }}" @selected($drive === (int) $id)>{{ $name }}</option>
                    @endforeach
                </select>
</div>
            @if (C::dutyTypes())
            <div class="programme-dt-filter-select">
                    <select data-placeholder="Duty type" name="type" class="form-select" data-dp-auto aria-label="Duty type">
                    @foreach (C::dutyTypes() as $value => $name)
                        <option value="{{ $value }}" @selected($type === $value)>{{ $name }}</option>
                    @endforeach
                </select>
</div>
            @endif
        </form>
        <div class="rep-actions">
            <a class="rep-btn text-decoration-none" href="{{ route('admin.coe.duty-pay.export', ['honorarium', 'pdf'] + $query) }}"><i class="bi bi-download" aria-hidden="true"></i>PDF</a>
            <a class="rep-btn text-decoration-none" href="{{ route('admin.coe.duty-pay.export', ['honorarium', 'excel'] + $query) }}"><i class="bi bi-table" aria-hidden="true"></i>Excel</a>
            <button type="button" class="rep-btn rep-btn--primary" data-rep-print><i class="bi bi-printer" aria-hidden="true"></i>Print</button>
        </div>
    </div>

    <section class="rep-card">
        @include('admin.coe.reports.partials.preview_head', ['chips' => [
            [DP::WITH_EVALUATION ? 'Source: Venue Allocation · Result Entry' : 'Source: Venue Allocation', ''], [count($data['people']).' persons · Rs. '.$rs($data['total']), 'green'],
        ]])
        <div class="rep-stage">
            <div class="rep-sheet rep-print">
                @include('admin.coe.reports.partials.letterhead', [
                    'ref' => '', 'date' => now()->format('d M Y'),
                    'heading' => 'HONORARIUM – EXAMINATION DUTIES',
                    'sub' => ($course ? $courses[$course] : '—').' · '.($drive ? $drives[$drive] : 'All examinations').($type ? ' · '.(C::dutyTypes()[$type] ?? '') : ''),
                ])
                @if ($data['groups'])
                    <div class="rep-pills">
                        @foreach ($data['groups'] as $g)
                            <span class="rep-chip">{{ $g['label'] }}: {{ $g['n'] }} {{ $g['unit'] }} · Rs. {{ $rs($g['amount']) }}</span>
                        @endforeach
                        <span class="rep-chip rep-chip--green">Total payable: Rs. {{ $rs($data['total']) }}</span>
                    </div>
                @endif
                <table class="rep-table">
                    <thead>
                        <tr><th class="ctr">#</th><th>Name &amp; Designation</th><th>Details of duty</th><th class="num">No.</th><th class="num">Rate (Rs.)</th><th class="num">Amount (Rs.)</th><th class="num">Total (Rs.)</th><th>Category</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($data['people'] as $p)
                            <tr>
                                <td class="ctr">{{ $loop->iteration }}</td>
                                <td><span class="strong">{{ $p['name'] }}</span><span class="sub">{{ $p['designation'] }}</span></td>
                                <td>{!! $lines(array_column($p['duties'], 'duty')) !!}</td>
                                <td class="num">{!! $lines(array_column($p['duties'], 'n')) !!}</td>
                                <td class="num">{!! $lines(array_map(fn ($d) => '@ '.$rs($d['rate']), $p['duties'])) !!}</td>
                                <td class="num">{!! $lines(array_map(fn ($d) => $rs($d['amount']), $p['duties'])) !!}</td>
                                <td class="num strong">{{ $rs($p['total']) }}</td>
                                <td>{{ $p['category'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="dp-empty">No paid duties for this course yet: invigilation on frozen seating plans whose exam is over{{ DP::WITH_EVALUATION ? ', or approved answer sheets,' : '' }} with a rate in Duty Pay Settings.</td></tr>
                        @endforelse
                        @if ($data['people'])
                            <tr class="rep-total">
                                <td></td><td>Grand Total</td><td></td><td></td><td></td><td></td><td class="num">{{ $rs($data['total']) }}</td><td></td>
                            </tr>
                        @endif
                    </tbody>
                </table>
                <div class="rep-words">Amount in words: {{ DP::amountInWords($data['total']) }}</div>
                @if (DP::WITH_EVALUATION)
                <div class="rep-note">Rates as per Duty Pay Settings on the date of each duty (invigilation: the role's rate when the duty was notified; evaluation: per approved answer sheet, every subject). Duties are pulled from Venue Allocation (frozen seating plans whose exam is over) and from Result Entry (marks approved by the evaluating faculty).</div>
                @else
                <div class="rep-note">Rates as per Duty Pay Settings: each role's rate on the day the duty was notified. Duties are pulled from Venue Allocation (frozen seating plans whose exam is over).</div>
                @endif
                @include('admin.coe.reports.partials.signatures', ['section' => 'Duty Pay', 'signs' => array_map(fn ($s) => [$s[0], $s[1], null, $s[2] ?? null], $signers)])
            </div>
        </div>
    </section>
@endsection
