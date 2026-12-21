{{-- Remark cell: first 20 words; "Read more" opens #discRemarkModal (partials/remark_modal) with the full text. --}}
@php
    $remark = trim((string) $text);
    $short = \Illuminate\Support\Str::words($remark, 20, '…');
@endphp
@if ($remark === '')
—
@else
{{ $short }}
@if ($short !== $remark)
<button type="button" class="btn btn-link link-primary small fw-medium text-nowrap p-0 align-baseline"
    data-bs-toggle="modal" data-bs-target="#discRemarkModal"
    data-title="{{ $title }}" data-remark="{{ $remark }}">Read more</button>
@endif
@endif
