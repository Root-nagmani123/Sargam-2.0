{{-- $ref (null: no reference number), $date, $heading, $sub: the sheet's top. --}}
<div class="rep-letterhead">
    <img src="{{ asset('images/ashoka.png') }}" alt="National Emblem of India">
    <div>
        <b>LAL BAHADUR SHASTRI NATIONAL ACADEMY OF ADMINISTRATION</b>
        <small>Mussoorie, Uttarakhand</small>
        <em>Office of the Controller of Examinations</em>
    </div>
    <div class="rep-letterhead-ref">@if ($ref){{ $ref }}<br>@endif Dated: {{ $date }}</div>
</div>
<div class="rep-rule"></div>
<h3>{{ $heading }}</h3>
<div class="rep-sheet-sub">{{ $sub }}</div>
