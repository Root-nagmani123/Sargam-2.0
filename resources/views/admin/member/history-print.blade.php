{{-- Employee Change History report — A4 portrait. Same layout as the Faculty Change History
     report (admin/faculty/history-print.blade.php). One template for both outputs:
       Print History  (MemberController::historyPrint, $forPdf = false): opens in its own tab and
                      starts the browser's print dialog, which also offers "Save as PDF";
       Download PDF   (MemberController::historyPdf,   $forPdf = true):  rendered by DomPDF.
     So the CSS stays inside what DomPDF supports: tables for layout, no flex, no grid,
     images as base64 data. Standalone page — no sidebar, navigation or other Member sections.

     $member, $entries (memberHistoryEntries()), $generatedAt, $forPdf --}}
@php
    $logoFor = function (string $relative): ?string {
        $path = public_path($relative);
        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }
        $mime = str_ends_with(strtolower($relative), '.png') ? 'image/png' : 'image/jpeg';

        return 'data:'.$mime.';base64,'.base64_encode(file_get_contents($path));
    };

    $emblem = $logoFor('images/ashoka.png') ?? $logoFor('admin_assets/images/logos/ashoka.png');
    $logo = $logoFor('images/lbsnaa_logo.jpg') ?? $logoFor('images/lbsnaa_logo.png');

    $fullName = trim(collect([
        optional($member->appellationMaster)->appettation_name,
        $member->first_name, $member->middle_name, $member->last_name,
    ])->map(fn ($part) => trim((string) $part))->filter()->implode(' '));
    $designation = optional($member->designation)->designation_name;
    $department = optional($member->department)->department_name;
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Employee Change History — {{ $fullName }}</title>
    <style>
        @page { size: A4 portrait; margin: 14mm 12mm 16mm 12mm; }
        * { font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif; box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body { color: #1f2937; font-size: {{ $forPdf ? '9px' : '11px' }}; line-height: 1.4; background: #fff; }

        .sheet { max-width: 186mm; margin: 0 auto; }

        table.hdr { width: 100%; border-collapse: collapse; }
        table.hdr td { vertical-align: middle; padding: 0; }
        table.hdr .mark { width: 60px; }
        table.hdr .mark img { height: 48px; }
        table.hdr .mark-r { text-align: right; }
        table.hdr .centre { text-align: center; }
        .gov  { font-size: 0.8em; color: #4b5563; }
        .inst { font-size: 1.15em; font-weight: bold; color: #003366; }
        .sub  { font-size: 0.8em; color: #4b5563; }
        .rule { border-bottom: 2px solid #003366; margin: 6px 0 8px; }
        .title { text-align: center; font-size: 1.25em; font-weight: bold; color: #003366; margin: 0 0 8px; }

        table.info { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.info td { border: 0.8px solid #cfd6e0; padding: 4px 6px; vertical-align: top; }
        table.info td.k { width: 18%; background: #eef2f8; font-weight: bold; color: #003366; }
        table.info td.v { width: 32%; word-wrap: break-word; }

        .entry { margin-bottom: 10px; page-break-inside: avoid; break-inside: avoid; }
        table.diff { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.diff thead { display: table-header-group; }
        table.diff tr { page-break-inside: avoid; break-inside: avoid; }
        table.diff th, table.diff td {
            border: 0.8px solid #cfd6e0; padding: 4px 6px; vertical-align: top; text-align: left;
            word-wrap: break-word; overflow-wrap: break-word; white-space: normal;
        }
        table.diff th.meta { background: #003366; color: #fff; font-weight: normal; }
        table.diff th.meta b { font-weight: bold; }
        table.diff th.col { background: #e3e9f3; color: #003366; font-weight: bold; }
        table.diff td.field { font-weight: bold; background: #f7f9fc; }
        table.diff td.old { background: #fdf3f2; }
        table.diff td.new { background: #eef8f1; font-weight: bold; }
        .muted { color: #6b7280; font-weight: normal; }
        .foot { margin-top: 10px; text-align: center; font-size: 0.8em; color: #6b7280; }
        .empty { text-align: center; padding: 16px; color: #6b7280; border: 0.8px solid #cfd6e0; }

        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }

        /* Screen only (Print History tab): a toolbar above the sheet. */
        .toolbar { max-width: 186mm; margin: 12px auto; text-align: right; }
        .toolbar button, .toolbar a {
            display: inline-block; margin-left: 6px; padding: 6px 14px; font-size: 13px;
            border: 1px solid #003366; border-radius: 4px; background: #fff; color: #003366;
            text-decoration: none; cursor: pointer;
        }
        .toolbar .primary { background: #003366; color: #fff; }
        @media screen { body { background: #f1f3f6; } .sheet { background: #fff; padding: 12mm; margin-bottom: 16px; } }
        @media print { .toolbar { display: none !important; } .sheet { padding: 0; max-width: none; } }
    </style>
</head>
<body>
@unless($forPdf)
    <div class="toolbar">
        <a href="{{ route('member.history.pdf', ['id' => encrypt($member->pk)]) }}">Download PDF</a>
        <button type="button" class="primary" onclick="window.print()">Print</button>
    </div>
@endunless

<div class="sheet">
    <table class="hdr">
        <tr>
            <td class="mark">@if($emblem)<img src="{{ $emblem }}" alt="">@endif</td>
            <td class="centre">
                <div class="gov">Government of India</div>
                <div class="inst">LAL BAHADUR SHASTRI NATIONAL ACADEMY OF ADMINISTRATION</div>
                <div class="sub">Mussoorie, Uttarakhand &nbsp;|&nbsp; Sargam 2.0</div>
            </td>
            <td class="mark mark-r">@if($logo)<img src="{{ $logo }}" alt="">@endif</td>
        </tr>
    </table>
    <div class="rule"></div>
    <div class="title">Employee Change History</div>

    <table class="info">
        <tr>
            <td class="k">Employee Name</td>
            <td class="v">{{ $fullName !== '' ? $fullName : '-' }}</td>
            <td class="k">Employee ID</td>
            <td class="v">{{ $member->emp_id ?: '-' }}</td>
        </tr>
        <tr>
            <td class="k">Designation</td>
            <td class="v">{{ $designation ?: '-' }}</td>
            <td class="k">Department</td>
            <td class="v">{{ $department ?: '-' }}</td>
        </tr>
        <tr>
            <td class="k">Report Generated</td>
            <td class="v">{{ $generatedAt->format('d-m-Y | h:i A') }}</td>
            <td class="k">Changes Recorded</td>
            <td class="v">{{ $entries->count() }}</td>
        </tr>
    </table>

    @forelse($entries as $entry)
        <div class="entry">
            <table class="diff">
                <thead>
                    <tr>
                        <th class="meta" colspan="3">
                            <b>Changed On:</b>
                            {{ $entry['changed_at'] ? $entry['changed_at']->format('d-m-Y | h:i A') : 'Not recorded' }}
                            &nbsp;&nbsp;&nbsp;
                            <b>Changed By:</b> {{ $entry['changed_by'] ?? 'Not recorded' }}
                            &nbsp;&nbsp;&nbsp;
                            <b>Fields Changed:</b> {{ count($entry['fields']) }}
                        </th>
                    </tr>
                    <tr>
                        <th class="col" style="width: 26%;">Field Name</th>
                        <th class="col" style="width: 37%;">Previous Value</th>
                        <th class="col" style="width: 37%;">Updated Value</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($entry['fields'] as $field)
                        <tr>
                            <td class="field">{{ $field['label'] }}</td>
                            <td class="old">
                                @if($field['old_unknown'])
                                    <span class="muted"><i>Not recorded</i></span>
                                @else
                                    {{ filled($field['old']) ? $field['old'] : '-' }}
                                @endif
                            </td>
                            <td class="new">{{ filled($field['new']) ? $field['new'] : '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="muted">No field details were recorded for this change.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @empty
        <div class="empty">No changes recorded for this employee.</div>
    @endforelse

    <div class="foot">Generated by Sargam 2.0 on {{ $generatedAt->format('d-m-Y h:i A') }}</div>
</div>

@unless($forPdf)
    <script>
        window.addEventListener('load', function () { window.print(); });
    </script>
@endunless
</body>
</html>
