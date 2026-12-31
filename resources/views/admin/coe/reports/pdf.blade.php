{{-- PDF of a live COE report (mPDF): the screen's table under the academy's heading. --}}
<style>
    body { font-size: 9pt; color: #1b1f29; }
    h3 { text-align: center; font-size: 12pt; margin: 8px 0 2px; }
    .sheet-sub { text-align: center; color: #6b7280; margin-bottom: 8px; }
    .rep-merit { width: 100%; border-collapse: collapse; }
    .rep-merit th, .rep-merit td { border: 0.2mm solid #a6a6a6; padding: 4px; font-size: 8pt; text-align: left; vertical-align: middle; }
    .rep-merit th { background: #e8e8e8; font-weight: normal; color: #323232; }
    small { font-size: 7pt; color: #7c7c7c; }
    .rep-result { font-weight: bold; }
    .rep-result--pass { color: #2a7a2a; }
    .rep-result--fail { color: #b25e00; }
</style>
<table width="100%" style="border-bottom: 0.5mm solid #1b1f29;"><tr>
    <td width="14mm"><img src="{{ public_path('images/ashoka.png') }}" alt="" style="height: 13mm;"></td>
    <td><b>LAL BAHADUR SHASTRI NATIONAL ACADEMY OF ADMINISTRATION</b><br>Mussoorie, Uttarakhand<br>Office of the Controller of Examinations</td>
    <td align="right" style="font-size: 8pt;">Dated: {{ now()->format('d M Y') }}</td>
</tr></table>
<h3>{{ $title }}</h3>
<div class="sheet-sub">{{ $sub }}{{ ($service ?? null) ? ' · '.$service : '' }}</div>
@include('admin.coe.reports.partials.'.($report === 'subject-breakup' ? 'breakup_table' : 'tabulation_table'))
