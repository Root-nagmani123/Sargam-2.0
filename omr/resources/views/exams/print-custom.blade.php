<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $mode === 'key' ? 'Answer key' : 'OMR sheets' }} · {{ $exam->name }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@500;600;700&family=Noto+Sans+Devanagari:wght@600&display=swap" rel="stylesheet">
    <style>
        @page { size: A4; margin: 0; }
        html, body { margin: 0; background: #E9EDF3; font-family: 'Montserrat', Arial, sans-serif; }
        .bar { position: sticky; top: 0; background: #1B3260; color: #fff; padding: 12px 20px; display: flex; gap: 16px; align-items: center; z-index: 5; font-size: 14px; }
        .bar button { font: inherit; font-weight: 600; background: #fff; color: #1B3260; border: 0; border-radius: 8px; padding: 8px 14px; cursor: pointer; }
        .page { width: 210mm; height: 297mm; margin: 16px auto; background: #fff; box-shadow: 0 2px 10px rgba(20, 30, 60, .15); overflow: hidden; }
        .page svg { display: block; width: 100%; height: 100%; }
        @media print {
            html, body { background: #fff; }
            .bar { display: none; }
            .page { margin: 0; box-shadow: none; break-after: page; }
            .page:last-child { break-after: auto; }
        }
    </style>
</head>
<body>
<div class="bar">
    <strong>{{ $mode === 'key' ? 'Answer key sheet' : $copies.' blank '.\Illuminate\Support\Str::plural('sheet', $copies) }}</strong>
    <span>Print dialog: A4 · Margins <b>None</b> · Scale <b>100% / Actual size</b> · Fit to page <b>off</b> · Headers &amp; footers <b>off</b> · Background graphics <b>on</b></span>
    <button onclick="window.print()">Print</button>
</div>
@for ($i = 0; $i < $copies; $i++)
    <div class="page">{!! $svg !!}</div>
@endfor
</body>
</html>
