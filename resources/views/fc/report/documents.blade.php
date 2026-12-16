@extends('admin.layouts.master')
@section('title','Document Checklist Report')
@section('setup_content')
<style>
.doc-num-th {
    width: 32px;
    min-width: 32px;
    max-width: 32px;
    text-align: center;
    padding: 4px 2px !important;
    font-size: 10px;
    font-weight: 700;
    vertical-align: middle;
}
.doc-num-td {
    width: 32px;
    min-width: 32px;
    max-width: 32px;
    text-align: center;
    padding: 5px 2px !important;
    vertical-align: middle;
}
.progress-bar-mini {
    height: 4px;
    border-radius: 2px;
    margin-top: 2px;
}
</style>

<div class="container-fluid px-3">

    {{-- Header --}}
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h4 class="fw-bold mb-0" style="color:#1a3c6e;">
            <i class="bi bi-file-earmark-check me-2"></i>Document Checklist Report
        </h4>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            @if(request('form_id'))
                <a href="{{ route('admin.reports.documents.export') }}?form_id={{ request('form_id') }}"
                   id="btnExportDocs"
                   data-parts-url="{{ route('admin.reports.documents.export.parts') }}?form_id={{ request('form_id') }}"
                   class="btn btn-sm btn-success"
                   title="Download all uploaded documents as a ZIP, organised by student">
                    <i class="bi bi-file-zip me-1"></i>Export Docs
                </a>
            @endif
            @include('fc.report.partials.scoped-form-back', ['scopedForm' => $scopedForm ?? null])
        </div>
    </div>

    {{-- Export Docs progress. The archive is fetched in parts (~200 MB each), each streamed
         as it is built, so no request runs long enough for the gateway to time it out; a part
         that arrives short is retried automatically. --}}
    <div id="docsProgress" class="alert alert-info d-none mb-3" role="status" aria-live="polite">
        <div class="d-flex justify-content-between align-items-center mb-2 gap-2">
            <span id="docsProgressText" class="fw-semibold">Preparing documents…</span>
            <button type="button" id="docsCancel" class="btn btn-sm btn-outline-secondary">Cancel</button>
        </div>
        <div class="progress" style="height: 10px;">
            <div id="docsProgressBar" class="progress-bar progress-bar-striped progress-bar-animated" style="width: 0%"></div>
        </div>
        <small class="text-muted d-block mt-2">
            Please keep this page open until every part has downloaded. If the browser asks to allow multiple downloads, choose Allow.
        </small>
    </div>

    {{-- Filters --}}
    <form method="GET" class="card border-0 shadow-sm mb-3 px-3 py-2">
        <div class="row g-2 align-items-end">
            @include('fc.report.partials.form-filter-select', ['forms' => $forms])
            <div class="col-md-3">
                <label class="form-label small mb-1">Doc Status</label>
                <select name="doc_status" class="form-select form-select-sm">
                    <option value="">All</option>
                    @php
                        $docStatusSel = request('doc_status') === 'incomplete' ? 'mandatory_pending' : request('doc_status');
                        $docStatusOptions = [
                            'complete'          => 'Complete (all uploaded)',
                            'optional_pending'  => 'Optional Pending',
                            'mandatory_pending' => 'Mandatory Pending',
                            'nothing'           => 'Nothing Uploaded',
                            'partial'           => 'Partially Uploaded',
                            'mandatory_done'    => 'Mandatory Done (any optional)',
                        ];
                    @endphp
                    @foreach($docStatusOptions as $value => $label)
                        <option value="{{ $value }}" {{ $docStatusSel === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-primary px-3">Filter</button>
            </div>
        </div>
    </form>

    {{-- Summary strip --}}
    @php
        $totalStudents  = $students->count();
        $mandatoryCount = $docMasters->filter(fn($dm) => $dm->is_mandatory)->count();
        $allUploadedCnt = $students->filter(fn($s) =>
            ($allUploaded[(string)$s->user_id] ?? collect())->count() >= $docMasters->count()
        )->count();
        $noneUploadedCnt = $students->filter(fn($s) =>
            ($allUploaded[(string)$s->user_id] ?? collect())->count() === 0
        )->count();
        $partialCnt = $totalStudents - $allUploadedCnt - $noneUploadedCnt;
    @endphp
    @if($totalStudents > 0)
    <div class="row g-2 mb-3">
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm text-center py-2 px-1" style="border-radius:8px; border-left:3px solid #1a3c6e !important;">
                <div class="fw-bold" style="font-size:1.4rem; color:#1a3c6e;">{{ $totalStudents }}</div>
                <div class="text-muted" style="font-size:11px;">Total Students</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm text-center py-2 px-1" style="border-radius:8px; border-left:3px solid #16a34a !important;">
                <div class="fw-bold" style="font-size:1.4rem; color:#16a34a;">{{ $allUploadedCnt }}</div>
                <div class="text-muted" style="font-size:11px;">All Docs Uploaded</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm text-center py-2 px-1" style="border-radius:8px; border-left:3px solid #d97706 !important;">
                <div class="fw-bold" style="font-size:1.4rem; color:#d97706;">{{ $partialCnt }}</div>
                <div class="text-muted" style="font-size:11px;">Partial Upload</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm text-center py-2 px-1" style="border-radius:8px; border-left:3px solid #dc2626 !important;">
                <div class="fw-bold" style="font-size:1.4rem; color:#dc2626;">{{ $noneUploadedCnt }}</div>
                <div class="text-muted" style="font-size:11px;">Not Started</div>
            </div>
        </div>
    </div>
    @endif

    {{-- Legend (above table so numbers are clear before reading the table) --}}
    <div class="card border-0 shadow-sm mb-3 px-3 py-3" style="border-radius:8px;">
        <div class="d-flex align-items-center gap-3 mb-2 flex-wrap">
            <span class="fw-semibold" style="font-size:13px;">Document Key</span>
            <span style="font-size:11px;color:#666;">
                <span class="badge text-bg-danger me-1" style="font-size:9px;">M</span>= Mandatory &nbsp;
                <span class="badge text-bg-secondary me-1" style="font-size:9px;">O</span>= Optional
            </span>
        </div>
        <div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(280px,1fr)); gap:5px 16px;">
            @foreach($docMasters as $i => $dm)
            <div style="display:flex; align-items:flex-start; gap:6px; font-size:11px; line-height:1.4;">
                <span style="
                    flex-shrink:0; min-width:22px; height:18px;
                    background:{{ $dm->is_mandatory ? '#dc2626' : '#6b7280' }};
                    color:#fff; border-radius:3px; font-size:10px; font-weight:700;
                    display:inline-flex; align-items:center; justify-content:center;
                ">{{ $i+1 }}</span>
                <span style="color:#374151;">{{ $dm->document_name }}</span>
            </div>
            @endforeach
        </div>
    </div>

    {{-- Main table --}}
    <div class="card border-0 shadow-sm" style="border-radius:8px; overflow:hidden;">
        <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0" style="font-size:11px; border-color:#e5e7eb;">
                <thead>
                    <tr style="background:#1e3a5f; color:#fff;">
                        <th style="padding:8px 10px; white-space:nowrap; vertical-align:middle; width:32px;">#</th>
                        <th style="padding:8px 10px; white-space:nowrap; vertical-align:middle; min-width:80px;">ID</th>
                        <th style="padding:8px 10px; white-space:nowrap; vertical-align:middle; min-width:60px;">OT Code</th>
                        <th style="padding:8px 10px; white-space:nowrap; vertical-align:middle; min-width:150px;">Full Name</th>
                        <th style="padding:8px 10px; white-space:nowrap; vertical-align:middle; min-width:70px;">Service</th>
                        {{-- Document number headers --}}
                        @foreach($docMasters as $i => $dm)
                        <th class="doc-num-th"
                            style="background:{{ $dm->is_mandatory ? '#991b1b' : '#1e3a5f' }}; color:#fff; border-color:#2d4a7a;"
                            title="{{ ($i+1) }}. {{ $dm->document_name }}{{ $dm->is_mandatory ? ' — MANDATORY' : '' }}">
                            {{ $i+1 }}
                        </th>
                        @endforeach
                        <th style="padding:8px 6px; white-space:nowrap; vertical-align:middle; min-width:80px; text-align:center;">
                            Done
                        </th>
                    </tr>
                </thead>
                <tbody>
                @forelse($students as $i => $s)
                    @php
                        $uploaded      = $allUploaded[(string) $s->user_id] ?? collect();
                        $uploadedIds   = $uploaded->pluck('document_master_id')
                                            ->filter()->map(fn ($id) => (int) $id)
                                            ->unique()->values()->all();
                        $totalUploaded = count($uploadedIds);
                        $totalDocs     = $docMasters->count();
                        $pct           = $totalDocs > 0 ? round($totalUploaded / $totalDocs * 100) : 0;
                        $barColor      = $pct >= 100 ? '#16a34a' : ($pct > 0 ? '#f59e0b' : '#e5e7eb');
                        $textColor     = $pct >= 100 ? '#16a34a' : ($pct > 0 ? '#b45309' : '#9ca3af');
                    @endphp
                    <tr style="{{ $i % 2 === 0 ? 'background:#f9fafb;' : 'background:#fff;' }}">
                        <td style="padding:6px 10px; color:#9ca3af; vertical-align:middle;">{{ $i+1 }}</td>
                        <td style="padding:6px 10px; vertical-align:middle;">
                            <a href="{{ route('admin.reports.student', $s->route_user_id ?? $s->user_id) }}"
                               style="color:#1a3c6e; font-family:monospace; font-size:11px; font-weight:600; text-decoration:none;"
                               title="User ID: {{ $s->user_id }}">
                                {{ $s->login_username ?? $s->user_id }}
                            </a>
                        </td>
                        <td style="padding:6px 10px; vertical-align:middle;">{{ $s->ot_code ?? '—' }}</td>
                        <td style="padding:6px 10px; vertical-align:middle; white-space:nowrap; font-weight:500; color:#111827;">
                            {{ $s->full_name ?: '—' }}
                        </td>
                        <td style="padding:6px 10px; vertical-align:middle;">
                            @if($s->service_code)
                                <span class="badge" style="background:#eff6ff; color:#1d4ed8; font-size:9px; font-weight:600;">
                                    {{ $s->service_code }}
                                </span>
                            @else
                                <span style="color:#9ca3af;">—</span>
                            @endif
                        </td>
                        @foreach($docMasters as $dm)
                        <td class="doc-num-td" style="border-color:#e5e7eb;">
                            @if(in_array((int) $dm->id, $uploadedIds, true))
                                <i class="bi bi-check-circle-fill" style="font-size:13px; color:#16a34a;"
                                   title="{{ $dm->document_name }}: Uploaded"></i>
                            @elseif($dm->is_mandatory)
                                <i class="bi bi-x-circle-fill" style="font-size:13px; color:#dc2626;"
                                   title="{{ $dm->document_name }}: Missing (Mandatory)"></i>
                            @else
                                <i class="bi bi-circle" style="font-size:12px; color:#d1d5db;"
                                   title="{{ $dm->document_name }}: Not uploaded"></i>
                            @endif
                        </td>
                        @endforeach
                        <td style="padding:6px 10px; vertical-align:middle; text-align:center; white-space:nowrap; min-width:80px;">
                            <div style="font-size:12px; font-weight:700; color:{{ $textColor }};">
                                {{ $totalUploaded }}/{{ $totalDocs }}
                            </div>
                            <div class="progress-bar-mini" style="background:#e5e7eb; width:52px; margin:2px auto 0;">
                                <div style="width:{{ $pct }}%; height:4px; background:{{ $barColor }}; border-radius:2px;"></div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ 6 + $docMasters->count() }}" class="text-center py-5 text-muted">
                            <i class="bi bi-inbox" style="font-size:2rem; display:block; margin-bottom:6px; opacity:.4;"></i>
                            No students found for the selected filters.
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        {{-- Table footer icon key --}}
        <div class="px-3 py-2" style="background:#f9fafb; border-top:1px solid #e5e7eb; font-size:11px; color:#6b7280;">
            <i class="bi bi-check-circle-fill text-success me-1"></i>Uploaded &nbsp;
            <i class="bi bi-x-circle-fill text-danger me-1 ms-2"></i>Missing (Mandatory) &nbsp;
            <i class="bi bi-circle me-1 ms-2" style="color:#d1d5db;"></i>Not uploaded (Optional)
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script>
(function () {
    var btn = document.getElementById('btnExportDocs');
    if (!btn || !window.fetch || !window.AbortController) { return; }   // plain link still works

    var box = document.getElementById('docsProgress');
    var text = document.getElementById('docsProgressText');
    var bar = document.getElementById('docsProgressBar');
    var cancelBtn = document.getElementById('docsCancel');
    var run = null;

    function mb(b) { return (b / 1048576).toFixed(1) + ' MB'; }
    function ui(msg, pct, state) {
        box.classList.remove('d-none', 'alert-info', 'alert-danger', 'alert-success', 'alert-warning');
        box.classList.add('alert-' + (state || 'info'));
        text.textContent = msg;
        bar.style.width = Math.max(0, Math.min(100, pct || 0)) + '%';
        bar.classList.toggle('progress-bar-animated', !state || state === 'info');
        cancelBtn.classList.toggle('d-none', !!state && state !== 'info');
    }
    function busy(on) { btn.classList.toggle('disabled', on); btn.setAttribute('aria-disabled', on ? 'true' : 'false'); }
    function saveBlob(blob, name) {
        var url = URL.createObjectURL(blob), a = document.createElement('a');
        a.href = url; a.download = name; a.style.display = 'none';
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(function () { URL.revokeObjectURL(url); }, 60000);
    }
    function fileName(disposition, fallback) {
        var m = /filename\*=UTF-8''([^;]+)/i.exec(disposition || '');
        if (m) { try { return decodeURIComponent(m[1]); } catch (e) {} }
        m = /filename="?([^";]+)"?/i.exec(disposition || '');
        return m ? m[1] : fallback;
    }
    function wait(ms, signal) {
        return new Promise(function (resolve, reject) {
            var t = setTimeout(resolve, ms);
            signal.addEventListener('abort', function () { clearTimeout(t); reject({ name: 'AbortError' }); }, { once: true });
        });
    }

    // One attempt at one part: {fatal:true} for a refusal the server meant, {fatal:false} for
    // a transfer problem worth retrying (dropped, short, gateway error).
    async function fetchPart(url, signal, onBytes) {
        var res;
        try {
            res = await fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: signal });
        } catch (e) {
            if (e && e.name === 'AbortError') { throw e; }
            throw { fatal: false, message: 'Connection lost.' };
        }
        if (!res.ok) {
            var msg = '';
            try { msg = (await res.json()).message || ''; } catch (e) {}
            if (res.status >= 500 || res.status === 408 || res.status === 429) {
                throw { fatal: false, message: msg || ('Server error ' + res.status + '.') };
            }
            throw { fatal: true, message: msg || ('The server refused the download (' + res.status + ').') };
        }
        if ((res.headers.get('Content-Type') || '').indexOf('zip') === -1) {
            throw { fatal: true, message: 'The server did not return a ZIP. Your session may have expired — reload the page and try again.' };
        }
        var expected = parseInt(res.headers.get('Content-Length') || '0', 10) || 0;
        var reader = res.body.getReader(), chunks = [], got = 0;
        try {
            for (;;) {
                var step = await reader.read();
                if (step.done) { break; }
                chunks.push(step.value); got += step.value.length; onBytes(got, expected);
            }
        } catch (e) {
            if (e && e.name === 'AbortError') { throw e; }
            throw { fatal: false, message: 'Connection lost after ' + mb(got) + '.' };
        }
        if (expected && got !== expected) {
            throw { fatal: false, message: 'Incomplete: ' + mb(got) + ' of ' + mb(expected) + ' received.' };
        }
        return { blob: new Blob(chunks, { type: 'application/zip' }), name: fileName(res.headers.get('Content-Disposition'), 'documents.zip') };
    }

    async function exportDocs() {
        if (run) { return; }
        var me = run = { ctrl: new AbortController() }, signal = me.ctrl.signal;
        busy(true);
        ui('Collecting documents…', 0);
        try {
            var planRes = await fetch(btn.dataset.partsUrl, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, signal: signal });
            var plan = await planRes.json().catch(function () { return {}; });
            if (!planRes.ok || !plan.parts) {
                ui(plan.message || 'Could not prepare the document download.', 0, planRes.status === 422 ? 'warning' : 'danger');
                return;
            }
            var parts = plan.parts, n = parts.length, total = plan.bytes || 1, done = 0, saved = 0;
            for (var i = 0; i < n; i++) {
                var part = parts[i], label = n > 1 ? ('Part ' + part.part + ' of ' + n + ' — ') : '';
                var url = new URL(btn.href, window.location.href);
                if (part.after !== null) { url.searchParams.set('after', part.after); }
                if (part.upto !== null) { url.searchParams.set('upto', part.upto); }
                if (n > 1) { url.searchParams.set('part', part.part); url.searchParams.set('parts', n); }
                var result = null, lastErr = null;
                for (var attempt = 1; attempt <= 3 && !result; attempt++) {
                    try {
                        ui(label + (attempt > 1 ? 'retrying (' + attempt + '/3)… ' : 'preparing… ') + mb(done) + ' of ' + mb(total), done * 100 / total);
                        result = await fetchPart(url.toString(), signal, function (got, expected) {
                            ui(label + 'downloading ' + mb(got) + (expected ? ' of ' + mb(expected) : '') + ' — ' + mb(done + got) + ' of ' + mb(total) + ' total',
                               (done + got) * 100 / total);
                        });
                    } catch (e) {
                        if (e && e.name === 'AbortError') { throw e; }
                        lastErr = e;
                        if (e.fatal) { break; }
                        if (attempt < 3) { await wait(3000, signal); }
                    }
                }
                if (!result) {
                    ui(label + 'failed: ' + ((lastErr && lastErr.message) || 'Download failed.') + ' '
                        + (saved ? saved + ' earlier part(s) were saved. ' : '') + 'Click Export Docs to try again.', done * 100 / total, 'danger');
                    return;
                }
                saveBlob(result.blob, result.name);
                saved++;
                done += part.bytes;
            }
            ui('Done — ' + saved + (saved === 1 ? ' ZIP' : ' ZIP files') + ' saved (' + plan.students + ' students, ' + plan.files + ' documents).', 100, 'success');
            setTimeout(function () { if (!run) { box.classList.add('d-none'); } }, 10000);
        } catch (e) {
            if (e && e.name === 'AbortError') { box.classList.add('d-none'); }
            else { ui((e && e.message) || 'Could not prepare the document download.', 0, 'danger'); }
        } finally {
            run = null;
            busy(false);
        }
    }

    btn.addEventListener('click', function (e) {
        e.preventDefault();
        if (btn.classList.contains('disabled')) { return; }
        exportDocs();
    });
    cancelBtn.addEventListener('click', function () {
        if (run) { run.ctrl.abort(); }
        box.classList.add('d-none');
    });
})();
</script>
@endpush
