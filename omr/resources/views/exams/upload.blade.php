@extends('omr::layout')
@section('title', 'Upload · '.$exam->name)
@section('omr_content')
<div class="head">
    <div><h1>Upload scans</h1><p class="muted">{{ $exam->name }} — JPG, PNG or PDF, up to {{ $maxMb }} MB each. Files are sent in {{ round($chunkSize / 1048576, 1) }} MB chunks.</p></div>
    <div class="actions"><a class="btn ghost" href="{{ route('admin.coe.omr.exams.show', $exam) }}">Go to results</a></div>
</div>

<div class="panel" style="margin-bottom:16px;display:flex;gap:18px;align-items:end;flex-wrap:wrap">
    <div class="field" style="margin:0;min-width:280px">
        <label for="series">Booklet series of these scans</label>
        <select id="series">
            <option value="">Read from the sheet (or no series)</option>
            @foreach ($seriesList as $s)<option value="{{ $s }}">Series {{ $s }}{{ $keyedSeries->contains($s) ? '' : ' — no key yet' }}</option>@endforeach
        </select>
    </div>
    <p class="small muted" style="margin:0;max-width:520px">Upload each series as its own batch: choose the series, add that series’ scans, start. Each sheet is then marked with that series’ answer key.
        @if ($seriesCounts->filter()->isNotEmpty()) Uploaded so far: @foreach ($seriesCounts as $k => $c){{ $k ?: 'no series' }} {{ $c }}@if (! $loop->last) · @endif @endforeach @endif</p>
</div>

<div class="drop" id="drop" tabindex="0" role="button" aria-label="Choose scanned sheets to upload">
    <b>Drop scanned sheets here</b>
    <span class="muted">or click to choose files — you can select a whole folder's worth at once</span>
    <input id="picker" type="file" multiple accept=".jpg,.jpeg,.png,.pdf" hidden>
</div>

<div class="panel" style="margin-top:18px;display:flex;gap:20px;align-items:center;flex-wrap:wrap">
    <div><strong id="summary">No files selected.</strong><div class="small muted" id="live">Reading status will appear here.</div></div>
    <div class="actions" style="margin-left:auto">
        <button class="btn" id="start" disabled>Start upload</button>
        <button class="btn ghost" id="clear" disabled>Clear list</button>
    </div>
</div>

<div class="files" id="files"></div>

<div class="panel" style="margin-top:18px">
    <h3 style="margin-bottom:8px">Scanning tips</h3>
    <ul class="steps small">
        <li>Scan at 150–300 dpi, grayscale or colour, full A4 page with all four black corner squares visible.</li>
        <li>Keep the sheet straight on the glass; small tilts are corrected automatically.</li>
        <li>Name files by candidate or code (e.g. <code>Sheet01_page-0001.jpg</code>) — the part before “_page” becomes the candidate name, which you can edit later.</li>
        <li>Multi-page PDFs are split into one sheet per page (needs the Imagick PHP extension on the server).</li>
    </ul>
</div>
@endsection

@push('scripts')
<script>
window.OMR_UPLOAD = {
    chunkUrl: @json(route('admin.coe.omr.exams.upload.chunk', $exam)),
    statusUrl: @json(route('admin.coe.omr.exams.status', $exam)),
    resultsUrl: @json(route('admin.coe.omr.exams.show', $exam)),
    chunkSize: {{ (int) $chunkSize }},
    maxBytes: {{ (int) $maxMb * 1048576 }},
    extensions: @json($extensions),
    csrf: document.querySelector('meta[name=csrf-token]').content
};
</script>
<script src="{{ route('admin.coe.omr.asset', 'js/uploader.js') }}?v=1"></script>
@endpush
