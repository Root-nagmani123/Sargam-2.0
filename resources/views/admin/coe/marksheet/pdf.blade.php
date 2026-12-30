{{-- One marksheet as a PDF (MarksheetDocument, mPDF): the same template the screen shows, with CSS mPDF can
     lay out (floats for the screen's flex / grid rows). $logoSrc / $sigSrc are local file paths. --}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Marksheet</title>
<style>
body { font-family: dejavusans; font-size: 12px; color: #000; }
.ms-head { text-align: center; line-height: 1.35; }
.ms-hi { font-size: 15px; font-weight: bold; }
.ms-en { font-size: 14px; font-weight: bold; margin-top: 6px; }
.ms-sub { font-style: italic; font-weight: bold; margin-top: 10px; }
.fw-bold { font-weight: bold; }
.mt-1 { margin-top: 4px; }
.mt-2 { margin-top: 8px; }
.text-start { text-align: left; }
.text-end { text-align: right; }
.text-center { text-align: center; }
/* Name / Roll No. / Service on one line. */
.ms-who { margin: 14px 0 8px; font-weight: bold; }
.ms-who div { float: left; width: 33%; }
.ms-who span { font-weight: normal; }
.ms-table { clear: both; width: 100%; border-collapse: collapse; }
.ms-table th, .ms-table td { border: 1px solid #555; padding: 5px 7px; vertical-align: middle; }
.ms-table th { font-weight: normal; text-align: center; }
.ms-table td.ms-num { text-align: center; white-space: nowrap; }
.ms-table tr.ms-total td { font-weight: bold; }
.ms-table td.ms-fail { color: #c00000; }
/* Remarks / Note on the left, Result on the right. */
.d-flex, .mt-note { margin-top: 10px; }
.d-flex div, .mt-note div { float: left; width: 64%; }
.d-flex div.ms-right, .mt-note div.ms-right { float: right; width: 34%; text-align: right; }
/* Prepared By / Compared By / Controller of Examinations side by side. */
.ms-signs, .mt-signs { clear: both; margin-top: 30px; text-align: center; }
.ms-sign, .mt-sign { float: left; width: 33%; text-align: center; }
.ms-sign-cap, .mt-sign-cap { text-align: left; margin-bottom: 6px; }
.ms-sign-empty { height: 44px; color: #b54708; font-size: 11px; }
/* FC / Phase-I / Phase-II. */
.mt-sheet { font-size: 12.5px; }
.mt-name { font-size: 18px; line-height: 1.3; }
.mt-course { font-size: 14px; font-weight: bold; margin-top: 8px; }
.mt-dates { font-weight: bold; }
.mt-title { font-size: 15px; font-weight: bold; margin: 12px 0 4px; }
.mt-who { margin: 8px 0 12px; border-collapse: collapse; }
.mt-who th { font-weight: bold; text-align: left; padding: 2px 28px 2px 0; white-space: nowrap; }
.mt-who td { font-weight: bold; padding: 2px 0; }
.mt-table th, .mt-table tr.mt-band td { font-weight: bold; }
.mt-fc .mt-table th, .mt-fc .mt-table tr.mt-band td { background-color: #c4bd97; }
.mt-phase1 .mt-table th, .mt-phase1 .mt-table tr.mt-band td { background-color: #d9d9d9; }
.mt-table td { padding: 7px; }
.mt-note { font-weight: bold; }
.mt-signs { margin-top: 38px; font-weight: bold; }
/* Screen-only hint of Phase-II (why cells are blank). */
.mt-screen-note { display: none; }
</style>
</head>
<body>
@include(\App\Services\COE\MarksheetService::templateView($m))
</body>
</html>
