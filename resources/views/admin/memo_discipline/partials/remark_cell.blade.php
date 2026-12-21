{{-- Remark cell: first 5 words; "Read more" opens #discRemarkModal (partials/remark_modal)
     with the whole memo: $details is a list of [label, value] pairs built by the page. --}}
@php
    $remark = trim((string) $text);
    $cut = \Illuminate\Support\Str::words($remark, 5, '');
    $truncated = $cut !== $remark;
    // Drop sentence punctuation before the ellipsis, so "activity." reads "activity…" not "activity.…".
    $short = $truncated ? preg_replace('/[.,;:!?।…]+$/u', '', $cut) . '…' : $remark;
@endphp
@if ($remark === '')
—
@else
{{ $short }}
@if ($truncated)
<button type="button" class="btn btn-link link-primary small fw-medium text-nowrap p-0 align-baseline"
    data-bs-toggle="modal" data-bs-target="#discRemarkModal"
    data-details="{{ json_encode($details) }}">Read more</button>
@endif
@endif
