@extends('omr::layout')
@section('title', 'Sheet designer · '.$exam->name)
@section('omr_content')
@php $d = array_merge(\Omr\Services\SheetDesign::defaults(), (array) $design); /* a design saved before newer options existed still opens */ @endphp
<div class="head">
    <div><h1>OMR sheet designer</h1>
        <p class="muted">{{ $exam->course ? $exam->course.' · ' : '' }}{{ $exam->name }} — switch boxes on or off, change the text and the number of questions, then click the correct answers on the sheet.</p></div>
    <div class="actions">
        <a class="btn ghost" href="{{ route('admin.coe.omr.exams.show', $exam) }}">Results</a>
        <a class="btn ghost" href="{{ route('admin.coe.omr.exams.upload', $exam) }}">Upload scans</a>
    </div>
</div>

@unless ($exam->hasCustomSheet())
    <div class="flash err">This exam still uses the standard LBSNAA sheet. Saving here switches it to your own design — only sheets printed from the new design can be read after that.</div>
@endunless
@if ($exam->hasCustomSheet() && $exam->sheets()->exists())
    <div class="flash err">Sheets have already been scanned for this exam. Changing the layout now means sheets printed from the old layout can no longer be read; text changes alone are safe.</div>
@endif

<div class="designer">
    <div class="sheet-wrap">
        <div class="sheet-status small"><span id="qinfo">{{ $built['questions'] }} questions · room for {{ $built['capacity'] }}</span>
            <span id="warn" class="warn-text">{{ implode(' ', $built['warnings']) }}</span>
            <span class="muted">Click a bubble to set the answer; click again to clear.</span></div>
        <div class="gsheet" id="preview">{!! $built['svg'] !!}</div>
    </div>

    <aside class="designer-side">
        <form method="post" action="{{ route('admin.coe.omr.exams.designer.logo', $exam) }}" enctype="multipart/form-data" class="panel logo-panel">
            @csrf
            <h3 style="margin-bottom:6px">Logo (top-left box)</h3>
            <p class="small muted" style="margin:0 0 8px">{{ $hasLogo ? 'A logo is uploaded and printed on every custom sheet.' : 'Upload the official logo file you are authorised to use (PNG or JPG, up to 1 MB). Until then the box shows the text lines.' }}</p>
            <div class="actions">
                <input type="file" name="logo" accept=".png,.jpg,.jpeg" style="max-width:210px">
                <button class="btn ghost sm" type="submit">Upload</button>
                @if ($hasLogo)<button class="btn danger sm" type="submit" name="remove" value="1" formnovalidate>Remove</button>@endif
            </div>
        </form>
        <form method="post" action="{{ route('admin.coe.omr.exams.designer.save', $exam) }}" id="designForm" class="panel">
            @csrf
            <div class="tabs" role="tablist">
                <button type="button" class="tab on" data-tab="design" role="tab">Design</button>
                <button type="button" class="tab" data-tab="key" role="tab">Answer key</button>
                <button type="button" class="tab" data-tab="print" role="tab">Print</button>
            </div>

            {{-- ============ DESIGN ============ --}}
            <div class="tabpane" data-pane="design">
                <details open><summary>Questions &amp; colour</summary>
                    <div class="row">
                        <div class="field"><label for="d_q">Number of questions</label>
                            <input id="d_q" type="number" min="1" max="200" name="design[questions]" value="{{ $d['questions'] }}"></div>
                        <div class="field"><label for="d_accent">Print colour</label>
                            <input id="d_accent" type="color" name="design[accent]" value="{{ $d['accent'] }}" style="height:42px;padding:4px"></div>
                    </div>
                </details>

                <details open><summary>Header</summary>
                    <label class="check"><input type="checkbox" name="design[logo]" value="1" @checked($d['logo'])> Logo box</label>
                    <div class="row">
                        <div class="field"><label for="d_l1">Logo line 1</label><input id="d_l1" type="text" name="design[logo_line1]" value="{{ $d['logo_line1'] }}"></div>
                        <div class="field"><label for="d_l2">Logo line 2</label><input id="d_l2" type="text" name="design[logo_line2]" value="{{ $d['logo_line2'] }}"></div>
                    </div>
                    <div class="field"><label for="d_hi">Hindi line</label><input id="d_hi" type="text" name="design[header_hindi]" value="{{ $d['header_hindi'] }}"></div>
                    <div class="field"><label for="d_h1">Heading line 1</label><input id="d_h1" type="text" name="design[header_line1]" value="{{ $d['header_line1'] }}"></div>
                    <div class="field"><label for="d_h2">Heading line 2</label><input id="d_h2" type="text" name="design[header_line2]" value="{{ $d['header_line2'] }}"></div>
                    <div class="field"><label for="d_t">Title band</label><input id="d_t" type="text" name="design[title]" value="{{ $d['title'] }}"></div>
                    <div class="field"><label for="d_st">Line under the title</label><input id="d_st" type="text" name="design[subtitle]" value="{{ $d['subtitle'] }}" placeholder="Empty = “150 QUESTIONS · FOUR OPTIONS”"></div>
                </details>

                <details open><summary>Roll number &amp; OT code</summary>
                    <div class="row">
                        <div class="field"><label for="d_rp">Course letters before the digits</label>
                            <input id="d_rp" type="text" name="design[roll_prefixes]" value="{{ $d['roll_prefixes'] ?? '' }}" placeholder="FC,PH">
                            <div class="hint">Comma-separated, e.g. <strong>FC,PH</strong>. One code (e.g. FC) is printed; two or more get a bubble each. Empty = digits only.</div></div>
                        <div class="field"><label for="d_roll">Digits</label>
                            <input id="d_roll" type="number" min="0" max="12" name="design[roll_digits]" value="{{ $d['roll_digits'] }}">
                            <div class="hint">6 for FC101001.</div></div>
                    </div>
                    <label class="check"><input type="checkbox" name="design[ot]" value="1" @checked($d['ot'] ?? false)> OT code (e.g. A01, B02)</label>
                    <div class="row">
                        <div class="field"><label for="d_otl">OT letters</label>
                            <input id="d_otl" type="text" name="design[ot_letters]" value="{{ $d['ot_letters'] ?? implode(',', range('A','Z')) }}">
                            <div class="hint">Letters candidates can choose — all of A–Z is fine (more than 13 are printed in two columns).</div>
                            <button type="button" class="btn ghost sm" style="margin-top:6px" onclick="const f=document.getElementById('d_otl'); f.value='{{ implode(',', range('A','Z')) }}'; f.dispatchEvent(new Event('input',{bubbles:true}))">Use A–Z</button></div>
                        <div class="field"><label for="d_otd">OT digits</label>
                            <input id="d_otd" type="number" min="1" max="4" name="design[ot_digits]" value="{{ $d['ot_digits'] ?? 2 }}"></div>
                    </div>
                </details>

                <details open><summary>Candidate boxes</summary>
                    <label class="check"><input type="checkbox" name="design[name]" value="1" @checked($d['name'])> Candidate name boxes</label>
                    <div class="field"><label for="d_nb">Name boxes</label><input id="d_nb" type="number" min="8" max="26" name="design[name_boxes]" value="{{ $d['name_boxes'] }}"></div>
                    <label class="check"><input type="checkbox" name="design[name_bubbles]" value="1" @checked($d['name_bubbles'] ?? false)> Name in bubbles A–Z (read automatically — takes about a third of the page)</label>
                    <div class="field"><label for="d_nl">Letters in the name grid</label><input id="d_nl" type="number" min="8" max="26" name="design[name_letters]" value="{{ $d['name_letters'] ?? 20 }}"></div>
                    <label class="check"><input type="checkbox" name="design[date]" value="1" @checked($d['date'])> Date of exam
                        <span class="muted small">— printed from the exam’s date{{ $exam->exam_date ? ' ('.$exam->exam_date->format('d/m/Y').')' : ' (set it in Exam settings)' }}</span></label>
                    <label class="check"><input type="checkbox" name="design[series]" value="1" @checked($d['series'])> Booklet series (read by the scanner)</label>
                    <div class="field"><label for="d_sl">Booklet series letters</label>
                        <input id="d_sl" type="text" name="design[series_labels]" value="{{ $d['series_labels'] ?? 'A,B,C,D' }}" placeholder="A,B,C,D,E,F">
                        <div class="hint">Add as many as you use (up to 12), e.g. <strong>A,B,C,D,E,F</strong>. Each gets its own answer key. Save to update the key and upload lists.</div></div>
                    <label class="check"><input type="checkbox" name="design[sheet_no]" value="1" @checked($d['sheet_no'])> Sheet number box</label>
                    <label class="check"><input type="checkbox" name="design[centre]" value="1" @checked($d['centre'])> Test centre code</label>
                    <label class="check"><input type="checkbox" name="design[community]" value="1" @checked($d['community'])> Community box (printed only — not read or stored)</label>
                    <input type="hidden" name="design[sheet_no_boxes]" value="{{ $d['sheet_no_boxes'] }}">
                    <input type="hidden" name="design[course_text]" value="{{ $d['course_text'] }}">
                    <input type="hidden" name="design[centre_boxes]" value="{{ $d['centre_boxes'] }}">
                </details>

                <details><summary>Extra write-in boxes</summary>
                    <p class="hint" style="margin-top:0">Add up to four boxes such as Mobile no. or Batch. Leave the label empty to remove one.</p>
                    @foreach ($d['custom'] as $i => $c)
                        <div class="row">
                            <div class="field"><label for="d_c{{ $i }}">Label {{ $i + 1 }}</label><input id="d_c{{ $i }}" type="text" name="design[custom][{{ $i }}][label]" value="{{ $c['label'] }}"></div>
                            <div class="field"><label for="d_cn{{ $i }}">Boxes</label><input id="d_cn{{ $i }}" type="number" min="1" max="14" name="design[custom][{{ $i }}][boxes]" value="{{ $c['boxes'] }}"></div>
                        </div>
                    @endforeach
                </details>

                <details><summary>Instructions &amp; marking method</summary>
                    <label class="check"><input type="checkbox" name="design[instructions]" value="1" @checked($d['instructions'])> Instructions box</label>
                    <div class="field"><label for="d_it">Instructions (one per line, up to 7)</label>
                        <textarea id="d_it" name="design[instructions_text]" style="letter-spacing:0;min-height:120px">{{ $d['instructions_text'] }}</textarea></div>
                    <label class="check"><input type="checkbox" name="design[marking]" value="1" @checked($d['marking'])> Marking method example</label>
                </details>

                <details><summary>Footer</summary>
                    <label class="check"><input type="checkbox" name="design[sig_candidate]" value="1" @checked($d['sig_candidate'])> Candidate’s signature</label>
                    <label class="check"><input type="checkbox" name="design[score_table]" value="1" @checked($d['score_table'])> Score evaluation table</label>
                    <label class="check"><input type="checkbox" name="design[sig_invigilator]" value="1" @checked($d['sig_invigilator'])> Invigilator’s signature</label>
                    <div class="field"><label for="d_f">Footer note</label><input id="d_f" type="text" name="design[footer]" value="{{ $d['footer'] }}"></div>
                </details>
            </div>

            {{-- ============ ANSWER KEY ============ --}}
            <div class="tabpane" data-pane="key" hidden>
                <div class="field"><label for="kseries">Key for</label>
                    <select id="kseries">
                        <option value="default">Main key (all sheets)</option>
                        @foreach (explode(',', $d['series_labels'] ?? 'A,B,C,D') as $s)<option value="{{ $s }}">Booklet series {{ $s }}</option>@endforeach
                    </select></div>
                <p style="margin:0 0 6px"><strong id="kcount">0</strong> of <span id="ktotal">0</span> marked</p>
                <div class="bar" style="margin-bottom:8px"><i id="kbar"></i></div>
                <p class="small muted" style="margin:0 0 14px">Unmarked: <span id="kmissing">—</span></p>
                <div class="field"><label for="kpaste">Paste answers</label>
                    <textarea id="kpaste" placeholder="ABCDA BCDAB …  or lines like 1,A"></textarea>
                    <div class="hint">Letters in order (use - for none), or “question,answer” lines. Pasting fills the key from question 1.</div></div>
                <div class="actions">
                    <button class="btn ghost sm" type="button" id="kapply">Apply pasted answers</button>
                    <button class="btn ghost sm" type="button" id="kclear">Clear this key</button>
                </div>
                @foreach (array_merge(['default'], explode(',', $d['series_labels'] ?? 'A,B,C,D')) as $s)
                    <input type="hidden" name="keys[{{ $s }}]" id="k_{{ $s }}">
                @endforeach
            </div>

            {{-- ============ PRINT ============ --}}
            <div class="tabpane" data-pane="print" hidden>
                <p class="small muted" style="margin-top:0">Printing uses the <strong>saved</strong> design and key — save first.</p>
                <div class="row">
                    <div class="field"><label for="copies">Copies of the blank sheet</label>
                        <input id="copies" type="number" min="1" max="200" value="1"></div>
                    <div class="field"><label for="pseries">Booklet series on blank sheets</label>
                        <select id="pseries">
                            <option value="">Candidate fills it in</option>
                            @foreach (explode(',', $d['series_labels'] ?? 'A,B,C,D') as $s)<option value="{{ $s }}">Series {{ $s }} (pre-filled)</option>@endforeach
                        </select></div>
                </div>
                <div class="actions">
                    <a class="btn" target="_blank" rel="noopener" id="printBlank" href="#">Print blank sheets</a>
                    <a class="btn ghost" target="_blank" rel="noopener" id="printKey" href="#">Print answer key sheet</a>
                </div>
                <p class="hint" style="margin-top:12px">In the print dialog: paper <strong>A4</strong>, margins <strong>None</strong>, scale <strong>100% / Actual size</strong>, “Fit to page” <strong>off</strong>, headers &amp; footers <strong>off</strong>, background graphics <strong>on</strong>. Scan filled sheets at 200–300 dpi.</p>
            </div>

            <div class="savebar">
                <button class="btn" type="submit">Save design &amp; key</button>
                <span class="small muted" id="dirty" style="visibility:hidden">Unsaved changes</span>
            </div>
        </form>

        @if ($exam->hasCustomSheet())
            <form method="post" action="{{ route('admin.coe.omr.exams.designer.standard', $exam) }}" onsubmit="return confirm('Switch this exam back to the standard LBSNAA sheet? The custom design will be removed.')">
                @csrf<button class="btn ghost sm" type="submit">Use the standard LBSNAA sheet instead</button>
            </form>
        @endif
    </aside>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const form = document.getElementById('designForm');
    const preview = document.getElementById('preview');
    const previewUrl = @json(route('admin.coe.omr.exams.designer.preview', $exam));
    const printUrl = @json(route('admin.coe.omr.exams.designer.print', $exam));
    const csrf = document.querySelector('meta[name=csrf-token]').content;
    const keys = {};
    const initial = @json($keys);
    const seriesAll = Object.keys(initial);
    seriesAll.forEach(s => { keys[s] = {}; (initial[s] || []).forEach((a, i) => { if (a) keys[s][i + 1] = a; }); });
    let series = 'default';
    let total = {{ (int) $built['questions'] }};
    let dirty = false;

    const $ = id => document.getElementById(id);
    const markDirty = () => { dirty = true; $('dirty').style.visibility = 'visible'; };

    // ---- tabs
    document.querySelectorAll('.tab').forEach(t => t.addEventListener('click', () => {
        document.querySelectorAll('.tab').forEach(x => x.classList.toggle('on', x === t));
        document.querySelectorAll('.tabpane').forEach(p => p.hidden = p.dataset.pane !== t.dataset.tab);
    }));

    // ---- key state
    function paint() {
        preview.querySelectorAll('.kb').forEach(g => {
            const on = keys[series][g.dataset.q] === g.dataset.o;
            g.classList.toggle('on', on);
            g.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        let n = 0, miss = [];
        for (let q = 1; q <= total; q++) { if (keys[series][q]) n++; else miss.push(q); }
        $('kcount').textContent = n; $('ktotal').textContent = total;
        $('kbar').style.width = (total ? n / total * 100 : 0) + '%';
        $('kmissing').textContent = miss.length ? (miss.length > 30 ? miss.slice(0, 30).join(', ') + ' …' : miss.join(', ')) : 'none';
        seriesAll.forEach(s => {
            if (!$('k_' + s)) return;
            let str = '';
            for (let q = 1; q <= total; q++) str += keys[s][q] || '-';
            $('k_' + s).value = Object.keys(keys[s]).length ? str : '';
        });
    }
    function toggle(g) {
        const q = g.dataset.q, o = g.dataset.o;
        if (keys[series][q] === o) delete keys[series][q]; else keys[series][q] = o;
        markDirty(); paint();
    }
    preview.addEventListener('click', e => { const g = e.target.closest('.kb'); if (g) toggle(g); });
    preview.addEventListener('keydown', e => {
        const g = e.target.closest('.kb');
        if (g && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); toggle(g); }
    });
    $('kseries').addEventListener('change', e => { series = e.target.value; paint(); });
    $('kclear').addEventListener('click', () => { if (confirm('Clear every answer in this key?')) { keys[series] = {}; markDirty(); paint(); } });
    $('kapply').addEventListener('click', () => {
        const text = $('kpaste').value.trim();
        if (!text) return;
        const map = {};
        const lines = text.split(/\r?\n/).filter(l => /^\s*\d+\s*[,;:\t ]\s*[A-Da-d]?\b/.test(l));
        if (lines.length >= 2) {
            lines.forEach(l => { const m = l.match(/^\s*(\d+)\s*[,;:\t ]\s*([A-Da-d]?)/); if (m && m[2]) map[+m[1]] = m[2].toUpperCase(); });
        } else {
            text.replace(/[^A-Da-d\-?.*]/g, '').split('').forEach((c, i) => { if (/[A-Da-d]/.test(c)) map[i + 1] = c.toUpperCase(); });
        }
        keys[series] = {};
        Object.entries(map).forEach(([q, a]) => { if (q <= total) keys[series][q] = a; });
        markDirty(); paint();
    });

    // ---- live preview of the design
    let timer = null, seq = 0;
    async function refresh() {
        const my = ++seq;
        const fd = new FormData(form);
        [...fd.keys()].filter(k => k.startsWith('keys[')).forEach(k => fd.delete(k));
        try {
            const res = await fetch(previewUrl, { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, credentials: 'same-origin' });
            if (!res.ok || my !== seq) return;
            const data = await res.json();
            preview.innerHTML = data.svg;
            total = data.questions;
            $('qinfo').textContent = data.questions + ' questions · room for ' + data.capacity;
            $('warn').textContent = (data.warnings || []).join(' ');
            paint();
        } catch (e) { /* keep last preview */ }
    }
    form.addEventListener('input', e => {
        if (!e.target.name || !e.target.name.startsWith('design[')) return;
        markDirty();
        clearTimeout(timer); timer = setTimeout(refresh, 350);
    });

    // ---- print links (saved design)
    function printLinks() {
        const c = Math.max(1, Math.min(200, parseInt($('copies').value || '1', 10)));
        $('printBlank').href = printUrl + '?mode=blank&copies=' + c + ($('pseries').value ? '&fill_series=' + $('pseries').value : '');
        $('printKey').href = printUrl + '?mode=key&series=' + encodeURIComponent(series);
    }
    $('copies').addEventListener('input', printLinks);
    $('pseries').addEventListener('change', printLinks);
    $('kseries').addEventListener('change', printLinks);
    [$('printBlank'), $('printKey')].forEach(a => a.addEventListener('click', e => {
        if (dirty && !confirm('You have unsaved changes. Printing uses the last saved design and key. Continue?')) e.preventDefault();
    }));

    form.addEventListener('submit', () => { paint(); dirty = false; });
    window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
    paint(); printLinks();
})();
</script>
@endpush
