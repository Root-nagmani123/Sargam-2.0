{{-- Change History export (BRD B-23), A4 landscape through mPDF. --}}
@php
    $who = fn ($p) => $p ? ($p->vacant ? 'Vacant' : $p->name . ($p->code ? " ({$p->code})" : '')) : '';
    $at  = fn ($v) => \App\Services\ClubSociety\NominationService::at($v)->format('d/m/Y, h:i A');
@endphp
<style>
    body { font-family: dejavusans, "DejaVu Sans", Arial, sans-serif; font-size: 8.5pt; color: #111; }
    h1 { font-size: 12pt; margin: 0 0 2pt; }
    .sub { color: #555; margin-bottom: 8pt; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 0.6pt solid #666; padding: 3pt 4pt; vertical-align: top; }
    th { background: #004384; color: #fff; text-align: left; }
</style>

<h1>Office Bearers – Change History · {{ $course->name }}</h1>
<div class="sub">Exported {{ $exportDate }} · {{ $history->count() }} entries · entries cannot be edited or deleted</div>

<table>
    <thead>
        <tr>
            <th>S No.</th><th>Date and time</th><th>Change</th><th>Body</th><th>Responsibility</th>
            <th>Old</th><th>New</th><th>Effective</th><th>Reason</th><th>Changed by</th><th>Order status</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($history as $h)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $at($h->changedAt) }}</td>
                <td>{{ $h->typeLabel }}</td>
                <td>{{ $h->type === 'PUBLISH' ? 'All bodies' : $h->body }}</td>
                <td>{{ $h->oldResp }}@if ($h->newResp && $h->newResp !== $h->oldResp) → {{ $h->newResp }}@endif</td>
                <td>{{ $h->type === 'PUBLISH' ? '' : $who($h->old) }}</td>
                <td>{{ $h->type === 'PUBLISH' ? '' : ($h->type === 'ROLE_CHANGE' ? $h->newResp : $who($h->new)) }}</td>
                <td>{{ \Illuminate\Support\Carbon::parse($h->effective)->format('d/m/Y') }}</td>
                <td>{{ $h->reason }}@if ($h->remarks) – {{ $h->remarks }}@endif</td>
                <td>{{ $h->changedBy }}</td>
                <td>{{ $h->status }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
