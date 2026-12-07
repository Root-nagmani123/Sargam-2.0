{{-- BRD B-05: the current office bearers of a course, with photos (print resolution) and contact details. A4 portrait through mPDF. --}}
@php
    $d = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d/m/Y') : '';
@endphp
<style>
    body { font-family: dejavusans, "DejaVu Sans", Arial, sans-serif; font-size: 8.5pt; color: #111; }
    h1 { font-size: 12pt; margin: 0 0 2pt; }
    h2 { font-size: 10pt; margin: 10pt 0 4pt; }
    .sub { color: #555; margin-bottom: 6pt; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 0.6pt solid #666; padding: 3pt 4pt; vertical-align: middle; }
    th { background: #004384; color: #fff; text-align: left; }
    .photo { width: 24pt; height: 30pt; }
    .vacant { color: #8a4b00; font-style: italic; }
</style>

<h1>Office Bearers · {{ $course->name }}</h1>
<div class="sub">
    @if ($order) Order No. {{ $order->order_no }} dated {{ $d($order->order_date) }} · @endif
    As on {{ $exportDate }}
</div>

@foreach ($bodies as $b)
    <h2>{{ $b->name }}</h2>
    <table>
        <thead>
            <tr><th style="width: 5%;">S No.</th><th style="width: 22%;">Responsibility</th><th style="width: 7%;">Photo</th><th>Office Bearer</th><th style="width: 22%;">Email</th><th style="width: 12%;">Mobile</th><th style="width: 10%;">Since</th></tr>
        </thead>
        <tbody>
            @forelse ($b->rows as $r)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $r->responsibility }}</td>
                    <td>@if (! $r->vacant && $r->photoFile)<img class="photo" src="{{ $r->photoFile }}" alt="">@endif</td>
                    <td>@if ($r->vacant)<span class="vacant">Vacant</span>@else{{ $r->name }}<br><span class="sub">{{ $r->type === 'OT' ? ($r->code ?: 'OT') : 'Faculty / Staff' }}</span>@endif</td>
                    <td>{{ $r->vacant ? '' : $r->email }}</td>
                    <td>{{ $r->vacant ? '' : $r->mobile }}</td>
                    <td>{{ $d($r->since) }}</td>
                </tr>
            @empty
                <tr><td colspan="7">No office bearers.</td></tr>
            @endforelse
        </tbody>
    </table>
@endforeach
