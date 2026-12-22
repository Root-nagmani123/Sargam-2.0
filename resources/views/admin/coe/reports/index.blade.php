@extends('admin.coe.reports.layout', [
    'title' => 'COE Reports',
    'crumb' => 'Overview',
    'subtitle' => 'Printable, signed reports generated from locked COE results – FC-101 Foundation Course, Final Examination 2026',
])

@section('report')
    @include('admin.coe.reports.partials.toolbar', [
        'filters' => [['Course', 'FC-101 · Foundation Course', 240], ['Examination', 'Final Examination · 2026', 220], ['Batch', '2026', 120]],
        'actions' => ['zip'],
    ])

    <div class="rep-kpis">
        @foreach ([
            ['Officer Trainees', '12', 'FC-101 · 2026 Batch'],
            ['Results locked', '12 / 12', 'Result Compilation'],
            ['Re-examination cases', '2', 'Law · Basic Economics'],
            ['Active signatories', '3', 'UDC · AAO · COE'],
        ] as [$label, $value, $sub])
            <div class="rep-kpi">
                <div class="rep-kpi-label">{{ $label }}</div>
                <div class="rep-kpi-value">{{ $value }}</div>
                <div class="rep-kpi-sub">{{ $sub }}</div>
            </div>
        @endforeach
    </div>

    <div class="rep-grid">
        @foreach ($reports as $slug => [$name, , $signedBy, $text, $source])
            @continue($signedBy === null)
            <a class="rep-tile" href="{{ route('admin.coe.reports.show', $slug) }}">
                <div class="rep-tile-top">
                    <span class="rep-tile-no">{{ $loop->iteration }}</span>
                    <span class="rep-chip rep-chip--green">Signed: {{ $signedBy }}</span>
                </div>
                <h3>{{ $name }}</h3>
                <p>{{ $text }}</p>
                <p class="rep-tile-source">Data source: {{ $source }}</p>
                <span class="rep-tile-open">Open report&nbsp; →</span>
            </a>
        @endforeach
    </div>
@endsection
