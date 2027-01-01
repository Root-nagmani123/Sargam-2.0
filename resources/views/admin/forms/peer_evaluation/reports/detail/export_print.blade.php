<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $reportTitle }} — LBSNAA</title>
    {{-- The branded print chrome is shared, not re-implemented: these two partials
         are pure presentation (title / date / filter line / total) and already
         serve every branded LBSNAA print sheet. --}}
    @include('admin.issue_management.partials.export_print_styles')
    <style>
        /* Column widths are the only per-report part of the table. */
        .col-sno     { width: 5%;  text-align: center; }
        .col-name    { width: 14%; }
        .col-code    { width: 8%;  text-align: center; }
        .col-group   { width: 10%; }
        .col-num     { width: 8%;  text-align: center; }
        .col-remarks { width: 22%; }
        .ic-print-total-row { background: #eef2f8; font-weight: bold; }

        /* Reflection answers under the grid. white-space keeps the OT's own line
           breaks; page-break-inside stops one answer being split across sheets. */
        .ic-print-subhead { font-size: 12px; margin: 14px 0 6px; }
        .ic-print-reflection { margin-bottom: 8px; page-break-inside: avoid; }
        .ic-print-reflection-label { font-weight: bold; font-size: 10px; }
        .ic-print-reflection-answer { font-size: 10px; white-space: pre-wrap; }
        .col-course  { width: 14%; }
        
        
        .col-status  { width: 9%;  text-align: center; }
        
    </style>
</head>
<body onload="window.print();">

    @include('admin.issue_management.partials.export_print_header', [
        'title'      => $reportTitle,
        'exportDate' => $exportDate,
        'filterLine' => filled($filterText) ? e($filterText) : null,
        'total'      => $rows->count(),
    ])

    {{-- Columns come from PeerEventController::exportColumnDefs(), already filtered
         to whatever is still ticked in the grid's Columns modal, so the printout
         matches the screen and can't drift from the CSV. Cells are keyed by column
         key — never by position. --}}
    <table class="ic-print-table">
        <thead>
            <tr>
                @foreach ($columns as $col)
                    <th class="{{ $col['class'] }}">{{ $col['heading'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $index => $row)
                <tr>
                    @foreach ($columns as $col)
                        <td class="{{ $col['class'] }}">{{ $col['value']($row, $index) }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($columns) }}" class="ic-print-empty">No evaluators to print</td>
                </tr>
            @endforelse

            @if ($rows->count())
                {{-- Average across evaluators, per criterion - the same row the
                     on-screen report ends with. --}}
                <tr class="ic-print-total-row">
                    <td class="col-sno"></td>
                    <td class="col-name"><strong>Average</strong></td>
                    @foreach ($criteria as $criterion)
                        <td class="col-num">
                            {{ $averages[$criterion->id] === null ? '-' : number_format($averages[$criterion->id], 2) }}
                        </td>
                    @endforeach
                    <td class="col-num"></td>
                    <td class="col-remarks"></td>
                    @foreach ($questions as $question)
                        <td class="col-remarks"></td>
                    @endforeach
                </tr>
            @endif
        </tbody>
    </table>

    {{-- The OT's own answers to the reflection questions. Printed under the grid
         the same way the screen shows them, so a printed report is the whole
         submission rather than only the half the OT received. --}}
    @if (count($reflections ?? []))
        <h2 class="ic-print-subhead">Reflection &amp; Feedback</h2>
        @foreach ($reflections as $reflection)
            <div class="ic-print-reflection">
                <div class="ic-print-reflection-label">{{ $reflection['label'] }}</div>
                <div class="ic-print-reflection-answer">{{ $reflection['answer'] ?: 'Not answered' }}</div>
            </div>
        @endforeach
    @endif

    <div class="ic-print-foot">Sargam 2.0 · Peer Evaluation · Lal Bahadur Shastri National Academy of Administration</div>
</body>
</html>
