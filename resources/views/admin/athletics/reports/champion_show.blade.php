@php
    use App\Models\Athletics\AthleticsDrive;
    use App\Http\Controllers\Admin\Athletics\AthleticsController;
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $units = ['time' => ' s', 'distance' => ' m', 'height' => ' m'];
    $perf = fn ($r) => filled($r->performance) ? $r->performance.($units[$r->result_recorded_as] ?? '') : '—';
@endphp
@extends('admin.layouts.master')

@section('title', 'Champion report — '.$ot->display_name)

@include('admin.athletics.partials.assets')

@section('setup_content')
<div class="container-fluid am-page">
    <x-breadcrum title="Overall Champion" :showBack="true" />

    <div class="d-flex justify-content-end mb-3 d-print-none">
        <button type="button" class="btn programme-dt-btn-columns border-0 text-primary" onclick="window.print()">
            <span class="material-icons material-symbols-rounded" aria-hidden="true">print</span><span>Print</span>
        </button>
    </div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <a href="{{ route('admin.athletics.reports.champion.index') }}" class="am-count-link d-print-none">Back to champion reports</a>

            <h2 class="h5 mt-3 mb-1">Champion report</h2>
            <p class="am-fact__label mb-4">{{ $ot->display_name }} • {{ $course }}</p>

            <div class="am-panel mb-4">
                <div class="am-report-band">Officer Trainee Details</div>
                <div class="am-panel__section row g-3">
                    <div class="col-6 col-md"><div class="am-fact__label">Officer trainee</div><div class="am-fact__value fs-6 fw-medium">{{ $ot->display_name }}</div></div>
                    <div class="col-6 col-md"><div class="am-fact__label">OT Code</div><div class="am-fact__value fw-medium">{{ $ot->generated_OT_code ?: '—' }}</div></div>
                    <div class="col-6 col-md"><div class="am-fact__label">Course</div><div class="am-fact__value fw-medium">{{ $course }}</div></div>
                    <div class="col-6 col-md"><div class="am-fact__label">House</div><div class="am-fact__value fw-medium">{{ $ot->house_name ?: '—' }}</div></div>
                    <div class="col-6 col-md"><div class="am-fact__label">Category</div><div class="am-fact__value fw-medium">{{ $category }}</div></div>
                </div>
            </div>

            <div class="am-panel mb-4">
                <div class="am-report-band">Event Performance</div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0 am-report-table">
                        <thead>
                            <tr>
                                <th scope="col">Event</th>
                                <th scope="col">Drive</th>
                                <th scope="col">Performance</th>
                                <th scope="col" class="text-center">Position</th>
                                <th scope="col">Medal</th>
                                <th scope="col" class="text-center">Points</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($mine as $r)
                                <tr>
                                    <td class="fw-medium">{{ $r->event_name }}</td>
                                    <td>{{ $r->form_title }}</td>
                                    <td>{{ $perf($r) }}</td>
                                    <td class="text-center">{{ $r->position }}</td>
                                    <td>{{ $r->medal_label }}</td>
                                    <td class="text-center">{{ $num($r->points) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            @foreach ($mine->unique(fn ($r) => $r->drive_id.'-'.$r->event_id) as $r)
                @php $top = $standings->get($r->drive_id.'-'.$r->event_id, collect()); @endphp
                <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-2">
                    <h3 class="h6 mb-0">Event standings — {{ $r->event_name }}</h3>
                    <span class="am-fact__label">Top 3 positions • {{ $r->year }}</span>
                </div>
                <div class="table-responsive mb-4">
                    <table class="table align-middle mb-0 am-report-table">
                        <thead>
                            <tr>
                                <th scope="col" class="text-center">Position</th>
                                <th scope="col">OT Code</th>
                                <th scope="col">Officer Trainee</th>
                                <th scope="col">House</th>
                                <th scope="col">{{ $r->result_recorded_as === 'rank' ? 'Result' : AthleticsDrive::RESULT_TYPES[$r->result_recorded_as] ?? 'Result' }}</th>
                                <th scope="col">Medal</th>
                                <th scope="col" class="text-center">Points</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($top as $s)
                                <tr @class(['am-row-highlight' => (int) $s->student_master_pk === (int) $ot->student_master_pk])>
                                    <td class="text-center">{{ $s->position }}</td>
                                    <td>{{ $s->generated_OT_code ?: '—' }}</td>
                                    <td>{{ $s->display_name ?: '—' }}</td>
                                    <td>{{ $s->house_name ?: '—' }}</td>
                                    <td>{{ $perf($s) }}</td>
                                    <td>{{ $s->medal_label }}</td>
                                    <td class="text-center">{{ $num($s->points) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center am-fact__label">No medal positions recorded for this event.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endforeach

            @if ($medals->isNotEmpty())
                <p class="am-fact__label mb-0">
                    Scoring: {{ $medals->map(fn ($m) => $m->name.' = '.(int) $m->marks.' '.\Illuminate\Support\Str::plural('point', (int) $m->marks))->implode('  •  ') }}
                </p>
            @endif
        </div>
    </div>
</div>
@endsection
