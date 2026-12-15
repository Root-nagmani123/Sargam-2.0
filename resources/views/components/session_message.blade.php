@if (session('success'))
    <div class="alert customize-alert rounded-pill alert-success alert-dismissible bg-success text-white border-0 fade show" role="alert">
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
        <strong>Success - </strong> {{ session('success') }}
    </div>
@endif
@if (session('error'))
    <div class="alert customize-alert rounded-pill alert-danger alert-dismissible bg-danger text-white border-0 fade show" role="alert">
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
        <strong>Error - </strong> {{ session('error') }}
    </div>
@endif
@if (session('errors'))
    @foreach (session('errors')->all() as $error)
        <div class="alert customize-alert rounded-pill alert-danger alert-dismissible bg-danger text-white border-0 fade show" role="alert">
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
            <strong>Error - </strong> {{ $error }}
        </div>
    @endforeach
@endif
{{-- Validation errors are shown only below each field (no duplicate list at top) --}}
<div id="status-msg"></div>

{{-- WCAG 2.2.1: flash messages stay until the user closes them (each has a Close button).
     They used to close themselves after 2 seconds, before a screen reader or a slow reader could take them in. --}}
