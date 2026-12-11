{{--
    The appointment order (BRD A-01 to A-06), laid out as the Establishment Section's
    printed order: bilingual letterhead, then one table per House, the Officers' Mess and
    each society (Sl. No. | House Name | Responsibility | Name of the Officer, Staff & O.T.s),
    with the body and each run of the same responsibility merged down the table.
    One template for the on-screen preview ($pdf = false) and the mPDF document ($pdf = true).
--}}
@php
    $dateHi = \App\Services\ClubSociety\AppointmentOrderService::hindiDate($order->order_date);
    $nameHi = $course->nameHi ?? $course->name;
    $datesHi = $course->datesHi ?? $course->dates;
@endphp
<style>
    .ao-doc { font-family: freeserif, "Times New Roman", "Nirmala UI", Mangal, serif; font-size: 12pt; color: #000; line-height: 1.3; }
    .ao-doc .ao-center { text-align: center; }
    .ao-doc .ao-lh { text-align: center; font-size: 13pt; }
    .ao-doc .ao-meta { width: 100%; margin: 10pt 0 2pt; border-collapse: collapse; }
    .ao-doc .ao-meta td { font-family: freeserif, "Times New Roman", serif; font-size: 12pt; padding: 0; border: 0; }
    .ao-doc .ao-section { text-align: center; font-weight: bold; text-decoration: underline; font-size: 13pt; margin-bottom: 8pt; }
    .ao-doc .ao-intro { text-align: justify; text-indent: 36pt; margin: 12pt 0 14pt; }
    .ao-doc table.ao-body { width: 100%; border-collapse: collapse; margin-bottom: 8pt; page-break-inside: avoid; }
    .ao-doc table.ao-body th, .ao-doc table.ao-body td { border: 0.8pt solid #000; padding: 1pt 5pt; font-family: freeserif, "Times New Roman", serif; font-size: 11.5pt; line-height: 1.2; }
    .ao-doc table.ao-body th { font-weight: bold; text-align: center; vertical-align: middle; padding: 3pt 5pt; }
    .ao-doc table.ao-body th.ao-tl { text-align: left; vertical-align: top; }
    .ao-doc table.ao-body td.ao-sl { font-weight: bold; text-align: center; vertical-align: middle; }
    .ao-doc table.ao-body td.ao-house { font-weight: bold; text-align: center; vertical-align: middle; }
    .ao-doc table.ao-body td.ao-resp { text-align: center; vertical-align: middle; }
    .ao-doc table.ao-body td.ao-name { text-align: left; vertical-align: top; }
    .ao-doc .ao-vacant { color: #666; font-style: italic; }
    .ao-doc .ao-missing { color: #b00020; }
    /* Signature and distribution: one table, so mPDF never splits them across pages. */
    .ao-doc table.ao-end { width: 100%; border-collapse: collapse; margin-top: 8pt; page-break-inside: avoid; }
    .ao-doc table.ao-end td { border: 0; padding: 0; font-family: freeserif, "Times New Roman", serif; font-size: 12pt; }
    .ao-doc table.ao-end td.ao-sign { text-align: right; padding-bottom: 6pt; }
</style>

<div class="ao-doc">
    <div class="ao-lh">भारत सरकार Government of India</div>
    <div class="ao-lh">लाल बहादुर शास्त्री राष्ट्रीय प्रशासन अकादमी, मसूरी</div>
    <div class="ao-lh">Lal Bahadur Shastri National Academy of Administration, Mussoorie</div>

    <table class="ao-meta">
        <tr>
            <td>संख्या/No. {{ $order->order_no }}</td>
            <td style="text-align:right;">दिनांक: {{ $dateHi }}</td>
        </tr>
    </table>

    <div class="ao-section">स्थापना अनुभाग</div>
    <div class="ao-center">{{ $nameHi }}</div>
    @if ($datesHi)
        <div class="ao-center">({{ $datesHi }})</div>
    @endif

    <p class="ao-intro">{{ $order->intro }}</p>

    @foreach ($built->bodies as $body)
        @php
            $rows = collect($body->rows)->values();
            // Runs of the same responsibility (e.g. nine Stewards) share one merged cell.
            $spans = [];
            foreach ($rows as $i => $row) {
                $prev = $i > 0 ? $rows[$i - 1]->responsibility : null;
                if ($i > 0 && $row->responsibility === $prev) {
                    $spans[$start]++;
                    $spans[$i] = 0;
                } else {
                    $start = $i;
                    $spans[$i] = 1;
                }
            }
        @endphp
        {{-- autosize="1": mPDF must not shrink a table to fit the page, so every table keeps the same type size. --}}
        <table class="ao-body" autosize="1">
            <thead>
                <tr>
                    <th class="ao-tl" style="width:7%;">Sl. No.</th>
                    <th class="ao-tl" style="width:18%;">House Name</th>
                    <th style="width:30%;">Responsibility</th>
                    <th style="width:45%;">Name of the Officer, Staff &amp; O.T.s</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $i => $row)
                    <tr>
                        @if ($i === 0)
                            <td class="ao-sl" rowspan="{{ max(1, $rows->count()) }}">{{ $loop->parent->iteration }}.</td>
                            <td class="ao-house" rowspan="{{ max(1, $rows->count()) }}">{{ $body->name }}</td>
                        @endif
                        @if ($spans[$i] > 0)
                            <td class="ao-resp" rowspan="{{ $spans[$i] }}">{{ $row->responsibility }}</td>
                        @endif
                        <td class="ao-name">
                            @if ($row->vacant)<span class="ao-vacant">Vacant</span>
                            @elseif ($row->missing)<span class="ao-missing">Not set in Election Rules</span>
                            @elseif ($row->type === 'STAFF'){{ $row->formal ?? $row->name }}
                            @else{{ trim($row->name . ' ' . ($row->code ?? '')) }}
                            @endif
                        </td>
                    </tr>
                @endforeach
                @if ($rows->isEmpty())
                    <tr>
                        <td class="ao-sl">{{ $loop->iteration }}.</td>
                        <td class="ao-house">{{ $body->name }}</td>
                        <td class="ao-resp">–</td>
                        <td class="ao-name">–</td>
                    </tr>
                @endif
            </tbody>
        </table>
    @endforeach

    <table class="ao-end" autosize="1">
        <tr><td class="ao-sign">({{ $signer->name }})<br>{{ $signer->designation }}</td></tr>
        <tr><td>All OTs through Sargam<br>All LBSNAA through Sargam</td></tr>
    </table>
</div>
