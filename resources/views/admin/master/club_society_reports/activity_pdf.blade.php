{{-- Reports → Activity Participation as PDF (BRD v1.2 M-06, M-15), A4 landscape through mPDF. --}}
<style>
    body { font-family: dejavusans, "DejaVu Sans", Arial, sans-serif; font-size: 8.5pt; color: #111; }
    h1 { font-size: 12pt; margin: 0 0 2pt; }
    .sub { color: #555; margin-bottom: 8pt; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 0.6pt solid #666; padding: 3pt 4pt; vertical-align: top; }
    th { background: #004384; color: #fff; text-align: left; }
</style>

<h1>{{ $title }} · {{ $course->name }}</h1>
<div class="sub">
    Exported {{ $exportDate }} · {{ $sub }}@if ($filters) · {{ $filters }}@endif
</div>
<table>
    <thead>
        <tr>@foreach ($headings as $h)<th>{{ $h }}</th>@endforeach</tr>
    </thead>
    <tbody>
        @forelse ($rows as $r)
            <tr>@foreach ($r as $v)<td>{{ $v }}</td>@endforeach</tr>
        @empty
            <tr><td colspan="{{ count($headings) }}">Nothing to show.</td></tr>
        @endforelse
    </tbody>
</table>
