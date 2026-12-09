{{-- FC / Phase-I header (as the printed LBSNAA marksheets): emblem, Academy, course, its dates, MARKS-SHEET. --}}
@php
    $from = !empty($m['course_from']) ? \Carbon\Carbon::parse($m['course_from']) : null;
    $to = !empty($m['course_to']) ? \Carbon\Carbon::parse($m['course_to']) : null;
    $day = fn ($d) => e($d->format('d')).'<sup>'.e($d->format('S')).'</sup> '.e($d->format('F'));
@endphp
<div class="ms-head">
    <img src="{{ $logoSrc ?? asset('images/lbsnaa_logo.jpg') }}" alt="LBSNAA emblem">
    <div class="mt-name">Lal Bahadur Shastri<br>National Academy of Administration<br>Mussoorie-248179</div>
    <div class="mt-course">{{ $m['course'] }}</div>
    @if ($from && $to)
        <div class="mt-dates">
            {!! $day($from) !!}{{ $from->year !== $to->year ? ', '.$from->year : '' }} to {!! $day($to) !!}, {{ $to->year }}
        </div>
    @endif
    <div class="mt-title">MARKS-SHEET</div>
</div>
