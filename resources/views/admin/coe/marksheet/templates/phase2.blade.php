{{-- IAS Phase-II template (final, cumulative, as "Final Marks sheet Ph.-II"): Foundation Course and Phase-I
     from the OT's published FC / Phase-I marksheets, Phase-II from this marksheet, U.P.S.C. marks (not held
     in Sargam). A part not available prints blank, to be filled by hand; the Grand Total prints only when
     every part is there. --}}
@php
    $sum = $m['summary'];
    $earlier = $m['earlier'] ?? [];
    $max = fn ($v) => $v === null ? '' : (fmod((float) $v, 1.0) == 0.0 ? number_format((float) $v, 0) : number_format((float) $v, 2));
    $got = fn ($v) => $v === null ? '' : number_format((float) $v, 2);
    // failed: "*" beside the marks (a subject of that part, or its Academy Assessment, not qualified).
    $part = fn (?array $p, $failed = false) => ['max' => $p['max'] ?? null, 'obtained' => $p['obtained'] ?? null, 'failed' => $p !== null && $failed];
    $parts = [
        ['I.', 'आधारिक पाठ्यक्रम', 'Foundation Course', [
            ['(i)', 'अंतिम परीक्षा', 'Final Examination', $part($earlier['fc']['final'] ?? null, $earlier['fc']['failed']['final'] ?? false)],
            ['(ii)', 'अकादमी मूल्यांकन', 'Academy Assessment', $part($earlier['fc']['assessment'] ?? null, $earlier['fc']['failed']['assessment'] ?? false)],
        ]],
        ['II.', 'फेज़- I', 'Phase-I', [
            ['(i)', 'अंतिम परीक्षा', 'Final Examination', $part($earlier['phase1']['final'] ?? null, $earlier['phase1']['failed']['final'] ?? false)],
            ['(ii)', 'अकादमी मूल्यांकन', 'Academy Assessment', $part($earlier['phase1']['assessment'] ?? null, $earlier['phase1']['failed']['assessment'] ?? false)],
        ]],
        ['III.', 'फेज़- II', 'Phase-II', [
            ['(i)', 'जिला प्रशिक्षण', 'District Training', $part($sum['total'], ($m['failed']['subjects'] ?? []) !== [])],
            ['(ii)', 'अकादमी मूल्यांकन', 'Academy Assessment', $part($sum['director'], $m['failed']['director'] ?? false)],
        ]],
        ['IV.', 'यू.पी.एस.सी. अंक', 'U.P.S.C. Marks', [
            ['', '', '', ['max' => null, 'obtained' => null, 'failed' => false]],
        ]],
    ];
    $cells = collect($parts)->flatMap(fn ($p) => array_column($p[3], 3));
    $complete = $cells->every(fn ($c) => $c['max'] !== null && $c['obtained'] !== null);
@endphp
<div class="mt-sheet mt-phase2">
    <div class="ms-head">
        <img src="{{ $logoSrc ?? asset('images/lbsnaa_logo.jpg') }}" alt="LBSNAA emblem">
        <div class="ms-hi">लाल बहादुर शास्त्री राष्ट्रीय प्रशासन अकादमी<br>(भारत सरकार)<br>मसूरी-248 179</div>
        <div class="ms-en">Lal Bahadur Shastri National Academy of Administration<br>(Government of India)<br>Mussoorie-248 179</div>
        <div class="ms-sub">Performance during the period of Training (Institutional as well as practical)</div>
        <div class="fw-bold">IAS Probationer {{ ($m['batch'] ?? '-') !== '-' ? $m['batch'] : $m['course'] }}</div>
        <div class="fw-bold mt-1">अंक तालिका/MARKS-SHEET</div>
    </div>

    <div class="ms-who">
        <div>नाम/Name: <span>{{ $m['name'] }}</span></div>
        <div>संवर्ग/Cadre: <span>{{ $m['cadre'] ?? '-' }}</span></div>
    </div>

    <table class="ms-table">
        <thead>
            <tr>
                <th>पाठ्यक्रम/Course</th>
                <th>गतिविधि/Activity</th>
                <th style="width: 15%;">कुल अंक/<br>Total Marks</th>
                <th style="width: 16%;">प्राप्तांक/<br>Marks obtained</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($parts as [$no, $hi, $en, $rows])
                @foreach ($rows as [$sub, $actHi, $actEn, $cell])
                    <tr>
                        @if ($loop->first)
                            <td rowspan="{{ count($rows) }}">{{ $no }} {{ $hi }}<br>{{ $en }}</td>
                        @endif
                        <td>@if ($actEn !== ''){{ $sub }} {{ $actHi }}<br>{{ $actEn }}@endif</td>
                        <td class="ms-num">{{ $max($cell['max']) }}</td>
                        <td class="ms-num{{ $cell['failed'] ? ' ms-fail' : '' }}">{{ $got($cell['obtained']) }}{{ $cell['failed'] ? ' *' : '' }}</td>
                    </tr>
                @endforeach
            @endforeach
            <tr class="ms-total">
                <td colspan="2" class="text-center">कुल योग / Grand Total</td>
                <td class="ms-num">{{ $complete ? $max($cells->sum('max')) : '' }}</td>
                <td class="ms-num">{{ $complete ? $got($cells->sum('obtained')) : '' }}</td>
            </tr>
        </tbody>
    </table>
    @if ($cells->contains('failed', true))
        <div class="mt-2 fw-bold">* Did not qualify</div>
    @endif
    @if (! $complete)
        {{-- On screen only: why some cells are blank (they are filled by hand on the print). --}}
        <div class="mt-screen-note">
            Blank cells are not held in Sargam (U.P.S.C. marks, or a Foundation Course / Phase-I marksheet not
            published with this layout); fill them by hand. The Grand Total prints once every part is there.
        </div>
    @endif

    @include('admin.coe.marksheet.templates._signatures')
</div>
