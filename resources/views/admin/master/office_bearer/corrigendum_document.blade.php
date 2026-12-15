{{--
    Revised appointment order (corrigendum), BRD B-20 and B-21: the changes since the
    original order (or the last corrigendum), one row per change. mPDF only.
--}}
@php
    $date = \Illuminate\Support\Carbon::parse($order->order_date)->format('d/m/Y');
    $who = fn ($p) => ($p && ! $p->vacant) ? $p->name . ($p->code ? " ({$p->code})" : '') : 'Vacant';
@endphp
<style>
    .ao-doc { font-family: dejavusans, "DejaVu Sans", Arial, sans-serif; font-size: 9.5pt; color: #111; line-height: 1.35; }
    .ao-doc .ao-center { text-align: center; }
    .ao-doc .ao-head { font-weight: bold; }
    .ao-doc .ao-meta { width: 100%; margin: 6pt 0 10pt; }
    .ao-doc .ao-meta td { font-size: 9.5pt; padding: 0; border: 0; }
    .ao-doc table.ao-body { width: 100%; border-collapse: collapse; margin: 6pt 0; }
    .ao-doc table.ao-body th, .ao-doc table.ao-body td { border: 0.6pt solid #555; padding: 3pt 4pt; vertical-align: top; font-size: 9pt; }
    .ao-doc table.ao-body th { background: #eee; text-align: left; }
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

    <div class="ao-center ao-head" style="font-size:11pt; margin-bottom:6pt;">CORRIGENDUM</div>
    <div class="ao-center ao-head">Office bearers of Houses, Clubs and Societies – {{ $course->name }}</div>

    <p>{{ $order->intro }}</p>

    <table class="ao-body">
        <thead>
            <tr>
                <th style="width:6%;">Sl. No.</th>
                <th style="width:16%;">Body</th>
                <th style="width:16%;">Responsibility</th>
                <th style="width:20%;">Existing</th>
                <th style="width:20%;">Revised</th>
                <th style="width:10%;">With effect from</th>
                <th style="width:12%;">Reason</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($changes as $c)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $c->body }}</td>
                    <td>{{ $c->oldResp }}</td>
                    <td>{{ $who($c->old) }}</td>
                    <td>{{ $c->type === 'ROLE_CHANGE' ? $who($c->old) . ' as ' . $c->newResp : $who($c->new) }}</td>
                    <td>{{ \Illuminate\Support\Carbon::parse($c->effective)->format('d/m/Y') }}</td>
                    <td>{{ $c->reason }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="ao-sign">
        <div>({{ $signer->name }})</div>
        <div>{{ $signer->designation }}</div>
    </div>

    <p style="margin-top:14pt;"><strong>Distribution:</strong></p>
    <ol>
        <li>All OTs through Sargam</li>
        <li>All LBSNAA through Sargam</li>
    </ol>
</div>
