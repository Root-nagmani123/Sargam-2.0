@extends('admin.layouts.master')

@section('title', 'Office Bearers')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" />
<style>
    .oto-page .oto-card { border: 1px solid var(--bs-border-color); border-radius: .75rem; background: #fff; }
    .oto-page .oto-sub { color: var(--bs-secondary-color); font-size: .875rem; }
    .oto-page .oto-chip { display: inline-flex; align-items: center; gap: .25rem; padding: .125rem .5rem; border-radius: 999px; font-size: .75rem; background: var(--bs-light); border: 1px solid var(--bs-border-color); }
    .oto-page .oto-photo { width: 32px; height: 40px; object-fit: cover; border-radius: .25rem; }
    .oto-page .oto-nophoto { width: 32px; height: 40px; border-radius: .25rem; background: var(--bs-light); border: 1px solid var(--bs-border-color); display: inline-flex; align-items: center; justify-content: center; color: var(--bs-secondary-color); }
    .oto-page .oto-vacant { color: var(--bs-secondary-color); font-style: italic; }
    .oto-page .oto-segment { display: inline-flex; flex-wrap: wrap; gap: .25rem; padding: .25rem; border-radius: .5rem; background: var(--bs-secondary-bg); }
    .oto-page .oto-segment a { padding: .5rem 1rem; border-radius: .375rem; background: #fff; color: var(--bs-body-color); text-decoration: none; }
    .oto-page .oto-segment a.active { background: var(--bs-primary); color: #fff; }
    .oto-page .oto-segment a:focus-visible { outline: 2px solid var(--bs-primary); outline-offset: 2px; }
</style>
@endpush

@php
    $d = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d/m/Y') : '—';
@endphp

@section('setup_content')
<div class="container-fluid oto-page">
    <x-breadcrum title="Office Bearers" />
    @include('club_society._your_house', ['yourHouseCourse' => $coursePk ?? null])

    @if ($coursePk === null)
        <div class="oto-card p-4 text-center">
            <h2 class="h5 fw-bold">Office Bearers</h2>
            <p class="oto-sub mb-0">The office bearers of your course are not published yet.</p>
        </div>
    @else
        <div class="oto-card p-3 p-md-4 mb-3 d-flex flex-wrap justify-content-between gap-3 align-items-center">
            <div>
                <h2 class="h5 fw-bold mb-1">Office Bearers – {{ $course->short }}</h2>
                <div class="oto-sub">
                    @if ($original)
                        <a href="{{ route('club.society.office.bearers.order.pdf', ['course' => $coursePk, 'order' => $original->pk]) }}">Order No. {{ $original->order_no }}</a> dated {{ $d($original->order_date) }}
                        @foreach ($corrigenda as $c) · <a href="{{ route('club.society.office.bearers.order.pdf', ['course' => $coursePk, 'order' => $c->pk]) }}">Corr. {{ $c->corr_no }}</a> @endforeach
                    @elseif ($base && $base->source)
                        Copied from {{ $base->source->short }} on {{ $d($base->copy->effective_date) }}
                    @endif
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                @if ($courses->count() > 1)
                    <label for="otoCourse" class="visually-hidden">Course</label>
                    <span id="otoCourseHint" class="visually-hidden">Choosing a course opens its page.</span>
                    <select id="otoCourse" aria-describedby="otoCourseHint" class="form-select w-auto" onchange="window.location = this.value">
                        @foreach ($courses as $c)
                            <option value="{{ route('club.society.office.bearers.index', ['course' => $c->pk]) }}" @selected($c->pk === $coursePk)>{{ $c->label }}</option>
                        @endforeach
                    </select>
                @endif
                <span class="oto-chip"><i class="bi bi-eye" aria-hidden="true"></i> View only</span>
                @include('admin.master.partials.download_menu', [
                    'excelHref'   => route('club.society.office.bearers.download', ['course' => $coursePk, 'format' => 'xlsx']),
                    'pdfHref'     => route('club.society.office.bearers.download', ['course' => $coursePk, 'format' => 'pdf']),
                    'buttonClass' => 'btn btn-outline-primary',
                ])
                <a class="btn btn-outline-primary" href="{{ route('club.society.office.bearers.print', ['course' => $coursePk]) }}" target="_blank" rel="noopener"><i class="bi bi-printer" aria-hidden="true"></i> Print</a>
            </div>
        </div>

        <div class="oto-segment mb-3" role="group" aria-label="Bodies">
            @foreach ($bodies as $b)
                <a class="{{ $body && $b->pk === $body->pk ? 'active' : '' }}" @if ($body && $b->pk === $body->pk) aria-current="page" @endif href="{{ route('club.society.office.bearers.index', ['course' => $coursePk, 'body' => $b->pk]) }}">{{ $b->name }}</a>
            @endforeach
        </div>

        @if ($body)
            <div class="oto-card p-3 p-md-4 mb-3">
                <h3 class="h6 fw-bold">{{ $body->name }}</h3>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <caption class="visually-hidden">Office bearers of {{ $body->name }}</caption>
                        <thead class="table-light">
                            <tr><th scope="col">S No.</th><th scope="col">Responsibility</th><th scope="col">Office Bearer</th><th scope="col">Email</th><th scope="col">Mobile</th><th scope="col">Since</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($body->rows as $row)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>{{ $row->responsibility }}</td>
                                    <td>
                                        @if ($row->vacant)
                                            <span class="oto-vacant">Seat vacant</span>
                                        @else
                                            <span class="d-inline-flex align-items-center">
                                                @if ($row->photoUrl)
                                                    <img src="{{ $row->photoUrl }}" alt="" class="oto-photo me-2" loading="lazy" width="32" height="40">
                                                @else
                                                    <span class="oto-nophoto me-2" aria-hidden="true"><i class="bi bi-person"></i></span>
                                                @endif
                                                <span>{{ $row->name }}<span class="d-block oto-sub">{{ $row->type === 'OT' ? ($row->code ?: 'OT') : 'Faculty / Staff' }}</span></span>
                                            </span>
                                        @endif
                                    </td>
                                    <td>@if (! $row->vacant && $row->email)<a href="mailto:{{ $row->email }}">{{ $row->email }}</a>@else — @endif</td>
                                    <td>@if (! $row->vacant && $row->mobile)<a href="tel:{{ $row->mobile }}">{{ $row->mobile }}</a>@else — @endif</td>
                                    <td>{{ $d($row->since) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="oto-sub">No office bearers in this body.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @endif
</div>
@endsection
