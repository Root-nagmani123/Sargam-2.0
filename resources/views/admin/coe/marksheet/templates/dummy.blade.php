{{-- Dummy (general) template: every course that is not FC / Phase-I / Phase-II, and every marksheet
     published before the templates (2026-12-08). Subject / component wise, bilingual. --}}
@php
    $num = fn ($v) => number_format($v, 2);
    $roman = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X'];
    $grandMax = 0;
    // The OT's service percentage; a marksheet published without it takes the service's.
    $percent = rtrim(rtrim(number_format((float) ($m['pass_percent'] ?? \App\Services\COE\ResultMarksService::passingPercent($m['service'] ?? null)), 2, '.', ''), '0'), '.');
    // "*" beside the marks of each component the OT did not qualify in.
    $failed = $m['failed']['components'] ?? [];
@endphp
<div class="ms-head">
    <img src="{{ $logoSrc ?? asset('images/lbsnaa_logo.jpg') }}" alt="LBSNAA emblem">
    <div class="ms-hi">लाल बहादुर शास्त्री राष्ट्रीय प्रशासन अकादमी<br>(भारत सरकार)<br>मसूरी- 248179</div>
    <div class="ms-en">Lal Bahadur Shastri National Academy of Administration<br>(Government of India)<br>Mussoorie-248 179</div>
    <div class="ms-sub">Performance during the period of Training (Institutional as well as practical)<br>({{ $m['course'] }})</div>
    <div class="fw-bold mt-1">अंक तालिका/MARKS-SHEET</div>
</div>

<div class="ms-who">
    <div>नाम/Name: <span>{{ $m['name'] }}</span></div>
    <div>अनुक्रमांक/Roll No.: <span>{{ $m['roll'] }}</span></div>
    <div>सेवा/Service: <span>{{ $m['service'] }}</span></div>
</div>

<table class="ms-table">
    <thead>
        <tr>
            <th colspan="2">पाठ्यक्रम/Course</th>
            <th>गतिविधि/Activity</th>
            <th>कुल अंक/<br>Total Marks</th>
            <th>प्राप्तांक/<br>Marks obtained</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($subjects as $name => $s)
            @foreach ($s['components'] as $component => $max)
                @php $grandMax += $max; @endphp
                <tr>
                    @if ($loop->first)
                        <td rowspan="{{ count($s['components']) }}" class="ms-num">{{ $roman[$loop->parent->index] ?? $loop->parent->iteration }}.</td>
                        <td rowspan="{{ count($s['components']) }}">{{ $name }}</td>
                    @endif
                    <td>{{ $component }}</td>
                    <td class="ms-num">{{ $num($max) }}</td>
                    <td class="ms-num{{ in_array($component, $failed[$name] ?? []) ? ' ms-fail' : '' }}">{{ $num($m['marks'][$name][$component]) }}{{ in_array($component, $failed[$name] ?? []) ? ' *' : '' }}</td>
                </tr>
            @endforeach
        @endforeach
        <tr class="ms-total">
            <td colspan="3" class="text-center">कुल योग / Grand Total</td>
            <td class="ms-num">{{ $num($grandMax) }}</td>
            <td class="ms-num">{{ $num($m['grand']) }}</td>
        </tr>
    </tbody>
</table>

@if ($failed)
    <div class="mt-2 fw-bold">* Did not qualify</div>
@endif

{{-- A Director Assessment drive's own marksheet: no Pass / Fail, so no qualifying marks either (2027-01-01). --}}
<div class="d-flex justify-content-between mt-2">
    <div class="flex-grow-1 me-4">@if ($m['result'] !== \App\Services\COE\ResultMarksService::NO_RESULT)Note: Qualifying marks is {{ $percent }}% in each subject.@endif</div>
    <div class="ms-right">Result: <strong>{{ $m['result'] }}</strong></div>
</div>

<div class="ms-signs">
    @foreach ($signatories as $designation => $caption)
        @php $sig = $signatures->get($designation); @endphp
        <div class="ms-sign">
            <div class="ms-sign-cap">{{ $caption === 'Controller of Examination' ? '' : $caption.':' }}&nbsp;</div>
            @if ($sig)
                <img src="{{ isset($sigSrc) ? $sigSrc($sig) : route('admin.coe.signature-master.file', ['signature' => $sig->pk]) }}" alt="Signature of {{ $sig->person_name }}">
                <div>({{ $sig->person_name }})</div>
            @elseif (! $m['published'])
                {{-- Blank until the UDC / AAO / COE verifies (MarksheetService::verify()). --}}
                <div class="ms-sign-empty"></div>
            @else
                <div class="ms-sign-empty">No active {{ $designation }} signature in Signature Master</div>
            @endif
            <div>{{ $caption === 'Controller of Examination' ? $caption : $designation }}</div>
        </div>
    @endforeach
</div>
