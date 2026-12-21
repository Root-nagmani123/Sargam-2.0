{{-- Remark cell: first 5 words; "Read more" opens #discRemarkModal (partials/remark_modal) with the full text. --}}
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
    data-title="{{ $title }}" data-remark="{{ $remark }}">Read more</button>
@endif
@endif
