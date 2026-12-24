@php($fmt = \Modules\GuestTaClaim\Support\Format::class)
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Guest Faculty TA Bill</title>
    <style>
        @page{size:A4 portrait;margin:8mm}
        *{box-sizing:border-box}
        body{font-family:"DejaVu Sans",Arial,sans-serif;font-size:7pt;color:#000;margin:0}
        .heading{text-align:center;font-size:12pt;font-weight:bold;line-height:1.3;margin-bottom:4mm}
        .course{text-align:center;font-size:10pt;font-weight:bold;margin:0 0 4mm}
        table{width:100%;border-collapse:collapse;table-layout:fixed}
        th,td{border:1px solid #333;padding:1mm;vertical-align:top}
        th{text-align:left;background:#f1f1f1}
        .claims{font-size:6pt;margin-bottom:2mm;page-break-inside:avoid}
        .claims tr{page-break-inside:avoid}
        .claims th:nth-child(1){width:11%}
        .claims th:nth-child(2){width:11%}
        .claims th:nth-child(3){width:9%}
        .claims th:nth-child(4){width:10%}
        .claims th:nth-child(5){width:14%}
        .claims th:nth-child(6){width:18%}
        .claims th:nth-child(7){width:8%}
        .claims th:nth-child(8){width:9%}
        .claims th:nth-child(9){width:10%}
        .claim-number{white-space:nowrap}
        .topics{word-wrap:break-word}
        .amount{text-align:right;white-space:nowrap}
        .approval{width:42%;margin:12mm 0 0 auto;text-align:right}
        .signature-line{height:10mm;border-bottom:1px solid #000;margin-bottom:2mm}
    </style>
</head>
<body>
    <header class="heading">
        Lal Bahadur Shastri National Academy of Administration, Mussoorie<br>
        TA Bill
    </header>
    <p class="course">Course: {{ $courseName }}</p>

    @foreach ($claims as $claim)
        <table class="claims">
            <thead>
                <tr>
                    <th>Claim No.</th><th>Guest Faculty</th><th>Designation</th><th>Category</th><th>Topics</th>
                    <th>Session date/time</th><th>TA &amp; DA (Rs.)</th><th>Honorarium (Rs.)</th><th>Total claimed (Rs.)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="claim-number"><strong>{{ $claim->claim_no }}</strong></td>
                    <td>{{ $claim->faculty_name }}</td>
                    <td>{{ $claim->faculty_designation }}</td>
                    <td>{{ $claim->faculty_category === 'Other' && $claim->faculty_category_other ? 'Other - '.$claim->faculty_category_other : $claim->faculty_category }}</td>
                    <td class="topics">{{ $claim->sessions->pluck('topic')->filter()->join(' | ') ?: '-' }}</td>
                    <td>{{ $claim->sessions->map(fn ($session) => $fmt::date($session->session_date).' '.substr($session->start_time, 0, 5).'-'.substr($session->end_time, 0, 5))->join(' | ') ?: '-' }}</td>
                    <td class="amount">{{ $fmt::moneyWithPaise((float) $claim->travel_fare + (float) $claim->local_conveyance + (float) $claim->da_amount) }}</td>
                    <td class="amount">{{ $fmt::moneyWithPaise($claim->honorarium_amount) }}</td>
                    <td class="amount">{{ $fmt::moneyWithPaise($claim->total_amount) }}</td>
                </tr>
            </tbody>
        </table>
    @endforeach

<div class="approval">
    <div class="signature-line"></div>
    Approved by CC/ACC
</div>
</body>
</html>
