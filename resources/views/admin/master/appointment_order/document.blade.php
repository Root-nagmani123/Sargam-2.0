{{--
    The appointment order (BRD A-01 to A-06). One template for the on-screen preview
    ($pdf = false, photos by URL) and the mPDF document ($pdf = true, photos by file).
--}}
@php
    $date = \Illuminate\Support\Carbon::parse($order->order_date)->format('d/m/Y');
    $n = 0;
@endphp
<style>
    .ao-doc { font-family: dejavusans, "DejaVu Sans", Arial, sans-serif; font-size: 9.5pt; color: #111; line-height: 1.35; }
    .ao-doc .ao-center { text-align: center; }
    .ao-doc .ao-head { font-weight: bold; }
    .ao-doc .ao-meta { width: 100%; margin: 6pt 0 10pt; }
    .ao-doc .ao-meta td { font-size: 9.5pt; padding: 0; border: 0; }
    .ao-doc h3 { font-size: 10.5pt; margin: 12pt 0 4pt; }
    .ao-doc table.ao-body { width: 100%; border-collapse: collapse; margin-bottom: 6pt; page-break-inside: auto; }
    .ao-doc table.ao-body th, .ao-doc table.ao-body td { border: 0.6pt solid #555; padding: 3pt 4pt; vertical-align: middle; font-size: 9.5pt; }
    .ao-doc table.ao-body th { background: #eee; text-align: left; }
    .ao-doc .ao-photo { width: 11mm; height: 13.75mm; }
    .ao-doc .ao-noimg { width: 11mm; height: 13.75mm; border: 0.6pt solid #999; background: #f2f2f2; color: #777; font-size: 6pt; text-align: center; }
    .ao-doc .ao-vacant { color: #777; font-style: italic; }
    .ao-doc .ao-missing { color: #b00020; }
    .ao-doc .ao-sign { margin-top: 24pt; text-align: right; }
</style>

<div class="ao-doc">
    @if ($pdf)
        <htmlpageheader name="aoRunning">
            <div style="font-size:8pt; color:#555; border-bottom:0.5pt solid #999; padding-bottom:2pt;">
                Order No. {{ $order->order_no }} · {{ $course->name }}
            </div>
        </htmlpageheader>
        <sethtmlpageheader name="aoRunning" value="on" show-this-page="0" />
    @endif

    <div class="ao-center ao-head">भारत सरकार / Government of India</div>
    <div class="ao-center ao-head">Lal Bahadur Shastri National Academy of Administration, Mussoorie</div>
    <div class="ao-center">Establishment Section</div>

    <table class="ao-meta">
        <tr>
            <td>Order No. {{ $order->order_no }}</td>
            <td style="text-align:right;">Dated: {{ $date }}</td>
        </tr>
    </table>

    <div class="ao-center ao-head" style="font-size:11pt; margin-bottom:6pt;">ORDER</div>
    <div class="ao-center ao-head">Office bearers of Houses, Clubs and Societies – {{ $course->name }}@if ($course->dates) ({{ $course->dates }})@endif</div>

    <p>{{ $order->intro }}</p>

    @foreach ($built->bodies as $body)
        <h3>{{ $loop->iteration }}. {{ $body->name }}</h3>
        <table class="ao-body">
            <thead>
                <tr>
                    <th style="width:7%;">Sl. No.</th>
                    <th style="width:17%;">Responsibility</th>
                    <th style="width:10%;">Photo</th>
                    <th style="width:22%;">Name of the Officer (Staff &amp; OT)</th>
                    <th style="width:9%;">OT Code</th>
                    <th style="width:22%;">Email</th>
                    <th style="width:13%;">Mobile</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($body->rows as $row)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td>{{ $row->responsibility }}</td>
                        <td>
                            @php $src = $pdf ? $row->photoFile : $row->photoUrl; @endphp
                            @if ($src && ! $row->vacant)
                                <img src="{{ $src }}" alt="" class="ao-photo">
                            @else
                                <div class="ao-noimg">@if (! $row->vacant && ! $row->missing) No photo @endif</div>
                            @endif
                        </td>
                        <td>
                            @if ($row->vacant)<span class="ao-vacant">Vacant</span>
                            @elseif ($row->missing)<span class="ao-missing">Not set in Election Rules</span>
                            @else{{ $row->name }}
                            @endif
                        </td>
                        <td>{{ $row->type === 'STAFF' ? '–' : ($row->code ?: '–') }}</td>
                        <td>{{ $row->email ?: '–' }}</td>
                        <td>{{ $row->mobile ?: '–' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    <div class="ao-sign">
        <div>({{ $signer->name }})</div>
        <div>{{ $signer->designation }}</div>
    </div>

    <p style="margin-top:14pt;">Distribution:</p>
    <ol style="margin-top:0;">
        <li>All OTs through Sargam</li>
        <li>All LBSNAA through Sargam</li>
    </ol>
</div>
