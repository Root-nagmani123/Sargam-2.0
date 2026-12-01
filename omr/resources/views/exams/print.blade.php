<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $mode === 'key' ? 'Answer key' : 'OMR sheets' }} · {{ $exam->name }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@500;600;700&display=swap" rel="stylesheet">
    <style>
        @page { size: A4; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; background: #E9EDF3; font-family: 'Montserrat', Arial, sans-serif; }
        .bar { position: sticky; top: 0; background: #1B3260; color: #fff; padding: 12px 20px; display: flex; gap: 16px; align-items: center; z-index: 5; font-size: 14px; }
        .bar button { font: inherit; font-weight: 600; background: #fff; color: #1B3260; border: 0; border-radius: 8px; padding: 8px 14px; cursor: pointer; }
        .page { width: 210mm; height: 297mm; margin: 16px auto; position: relative; background: #fff; box-shadow: 0 2px 10px rgba(20, 30, 60, .15); overflow: hidden; }
        .page img, .page svg { position: absolute; inset: 0; width: 100%; height: 100%; }
        .t { font-family: 'Montserrat', Arial, sans-serif; font-weight: 600; font-size: 9.3px; letter-spacing: .5px; fill: #1E3A6E; }
        .c { font-family: 'Montserrat', Arial, sans-serif; font-weight: 600; font-size: 8.3px; fill: #1E3A6E; }
        .k { fill: #111; }
        @media print {
            html, body { background: #fff; }
            .bar { display: none; }
            .page { margin: 0; box-shadow: none; page-break-after: always; break-after: page; }
            .page:last-child { page-break-after: auto; break-after: auto; }
        }
    </style>
</head>
<body>
@php
    $p = $layout['page'];
    [$sx, $sy, $sw, $sh] = $p['subtitle'];
    [$cx, $cy, $cw, $ch] = $p['course'];
    $line = $title;
    if ($mode === 'key') {
        $line = 'ANSWER KEY'.($series !== 'default' ? ' — SERIES '.$series : '').($title ? ' · '.$title : '');
    }
@endphp
<div class="bar">
    <strong>{{ $mode === 'key' ? 'Answer key sheet' : $copies.' blank '.\Illuminate\Support\Str::plural('sheet', $copies) }}</strong>
    <span>Print on A4 · margins None · scale 100%</span>
    <button onclick="window.print()">Print</button>
</div>
@for ($i = 0; $i < $copies; $i++)
    <div class="page">
        <img src="{{ route('admin.coe.omr.asset', 'omr/sheet-print.jpg') }}" alt="">
        <svg viewBox="0 0 {{ $p['w'] }} {{ $p['h'] }}" xmlns="http://www.w3.org/2000/svg">
            @if ($line !== '')
                <rect x="{{ $sx }}" y="{{ $sy }}" width="{{ $sw }}" height="{{ $sh }}" fill="#fff"/>
                <text class="t" x="{{ $sx + $sw / 2 }}" y="{{ $sy + 10.4 }}" text-anchor="middle">{{ mb_strtoupper($line) }}</text>
            @endif
            @if ($course !== '')
                <rect x="{{ $cx + 0.8 }}" y="{{ $cy + 1.2 }}" width="{{ $cw - 1.6 }}" height="{{ $ch - 2 }}" fill="#fff"/>
                <text class="c" x="{{ $cx + 4 }}" y="{{ $cy + 12 }}">Batch / Course: {{ $course }}</text>
            @endif
            @foreach ($key as $q => $a)
                @if ($a !== '' && isset($layout['questions'][$q][$a]))
                    @php [$x, $y] = $layout['questions'][$q][$a]; @endphp
                    <circle class="k" cx="{{ $x }}" cy="{{ $y }}" r="{{ $p['answer_r'] - 0.6 }}"/>
                @endif
            @endforeach
        </svg>
    </div>
@endfor
</body>
</html>
