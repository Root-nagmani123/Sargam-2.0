@extends('omr::layout')
@section('title', 'OMR sheet · '.$exam->name)
@section('omr_content')
@php
    $p = $layout['page'];
    [$sx, $sy, $sw, $sh] = $p['subtitle'];
    [$cx, $cy, $cw, $ch] = $p['course'];
@endphp
<div class="head">
    <div><h1>Standard OMR sheet &amp; answer key</h1>
        <p class="muted">{{ $exam->course ? $exam->course.' · ' : '' }}{{ $exam->name }} — click the correct bubble for each question. Optional: you can also type or upload the key on the exam page.</p></div>
    <div class="actions">
        <a class="btn" href="{{ route('admin.coe.omr.exams.designer', [$exam, 'sheet' => 'custom']) }}">Design your own sheet</a>
        <a class="btn ghost" href="{{ route('admin.coe.omr.exams.edit', $exam) }}">Exam settings</a>
        <a class="btn ghost" href="{{ route('admin.coe.omr.exams.show', $exam) }}">Results</a>
        <a class="btn" href="{{ route('admin.coe.omr.exams.upload', $exam) }}">Upload scans</a>
    </div>
</div>

<div class="designer">
    <div class="sheet-wrap">
        <div class="sheet">
            <img src="{{ route('admin.coe.omr.asset', 'omr/sheet-screen.jpg') }}" alt="LBSNAA OMR answer sheet" draggable="false">
            <svg viewBox="0 0 {{ $p['w'] }} {{ $p['h'] }}" xmlns="http://www.w3.org/2000/svg" id="sheet-svg" aria-label="Answer key bubbles">
                <g id="hdr" style="display:none">
                    <rect x="{{ $sx }}" y="{{ $sy }}" width="{{ $sw }}" height="{{ $sh }}" fill="#fff"/>
                    <text id="hdr-title" x="{{ $sx + $sw / 2 }}" y="{{ $sy + 10.4 }}" text-anchor="middle" class="svg-title"></text>
                </g>
                <g id="crs" style="display:none">
                    <rect x="{{ $cx + 0.8 }}" y="{{ $cy + 1.2 }}" width="{{ $cw - 1.6 }}" height="{{ $ch - 2 }}" fill="#fff"/>
                    <text id="crs-text" x="{{ $cx + 4 }}" y="{{ $cy + 12 }}" class="svg-course"></text>
                </g>
                @foreach ($layout['questions'] as $q => $opts)
                    @continue($q > $exam->total_questions)
                    @foreach ($opts as $o => [$x, $y])
                        <circle class="kb {{ ($key[$q] ?? '') === $o ? 'on' : '' }}" cx="{{ $x }}" cy="{{ $y }}" r="{{ $p['answer_r'] }}"
                                data-q="{{ $q }}" data-o="{{ $o }}" tabindex="0" role="button"
                                aria-label="Question {{ $q }} option {{ strtolower($o) }}" aria-pressed="{{ ($key[$q] ?? '') === $o ? 'true' : 'false' }}"/>
                    @endforeach
                @endforeach
            </svg>
        </div>
    </div>

    <aside class="designer-side">
        <div class="panel">
            <h2 style="margin-bottom:10px">Answer key</h2>
            <form method="get" class="field">
                <label for="series">Key for</label>
                <select id="series" name="series" onchange="this.form.submit()">
                    <option value="default" @selected($series === 'default')>Main key (all sheets)</option>
                    @foreach (['A','B','C','D'] as $s)<option value="{{ $s }}" @selected($series === $s)>Booklet series {{ $s }}</option>@endforeach
                </select>
            </form>
            <p style="margin:0 0 6px"><strong id="count">0</strong> of {{ $exam->total_questions }} questions marked</p>
            <div class="bar" style="margin-bottom:10px"><i id="countbar"></i></div>
            <p class="small muted" style="margin:0 0 12px">Unmarked: <span id="missing">—</span></p>
            <form method="post" action="{{ route('admin.coe.omr.exams.designer.key', $exam) }}" id="keyform">
                @csrf
                <input type="hidden" name="series" value="{{ $series }}">
                <input type="hidden" name="key" id="keyinput">
                <div class="actions">
                    <button class="btn" type="submit">Save answer key</button>
                    <button class="btn ghost" type="button" id="clear">Clear all</button>
                </div>
                <p class="small muted" id="dirty" style="margin:8px 0 0;visibility:hidden">Unsaved changes</p>
            </form>
        </div>

        <div class="panel">
            <h2 style="margin-bottom:10px">Print sheets</h2>
            <form method="get" action="{{ route('admin.coe.omr.exams.designer.print', $exam) }}" target="_blank" id="printform">
                <div class="field"><label for="ptitle">Line printed under “OMR answer sheet”</label>
                    <input id="ptitle" type="text" name="title" maxlength="90" value="{{ $title }}">
                    <div class="hint">Leave empty to keep the standard line.</div></div>
                <div class="field"><label for="pcourse">Batch / course box</label>
                    <input id="pcourse" type="text" name="course" maxlength="30" value="{{ $exam->course }}"></div>
                <div class="field"><label for="copies">Copies of the blank sheet</label>
                    <input id="copies" type="number" name="copies" min="1" max="200" value="1"></div>
                <input type="hidden" name="series" value="{{ $series }}">
                <div class="actions">
                    <button class="btn" type="submit" name="mode" value="blank">Print blank sheets</button>
                    <button class="btn ghost" type="submit" name="mode" value="key">Print answer key sheet</button>
                </div>
                <p class="hint" style="margin-top:10px">In the print dialog choose A4, margins <strong>None</strong> and scale <strong>100%</strong>. Save the key first; the key sheet prints the saved key.</p>
            </form>
        </div>
    </aside>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const total = {{ (int) $exam->total_questions }};
    const key = {};
    const circles = [...document.querySelectorAll('#sheet-svg .kb')];
    circles.filter(c => c.classList.contains('on')).forEach(c => key[c.dataset.q] = c.dataset.o);
    const input = document.getElementById('keyinput');
    const count = document.getElementById('count');
    const bar = document.getElementById('countbar');
    const missing = document.getElementById('missing');
    const dirty = document.getElementById('dirty');
    let changed = false;

    function render() {
        let s = '', miss = [];
        for (let q = 1; q <= total; q++) {
            s += key[q] || '-';
            if (!key[q]) miss.push(q);
        }
        input.value = s;
        const n = total - miss.length;
        count.textContent = n;
        bar.style.width = (n / total * 100) + '%';
        missing.textContent = miss.length ? (miss.length > 25 ? miss.slice(0, 25).join(', ') + ' …' : miss.join(', ')) : 'none';
        dirty.style.visibility = changed ? 'visible' : 'hidden';
    }

    function pick(c) {
        const q = c.dataset.q, o = c.dataset.o;
        const same = key[q] === o;
        circles.filter(x => x.dataset.q === q).forEach(x => { x.classList.remove('on'); x.setAttribute('aria-pressed', 'false'); });
        if (same) { delete key[q]; } else { key[q] = o; c.classList.add('on'); c.setAttribute('aria-pressed', 'true'); }
        changed = true;
        render();
    }

    circles.forEach(c => {
        c.addEventListener('click', () => pick(c));
        c.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(c); } });
    });
    document.getElementById('clear').addEventListener('click', () => {
        if (!confirm('Clear every marked answer on this key?')) return;
        Object.keys(key).forEach(k => delete key[k]);
        circles.forEach(c => { c.classList.remove('on'); c.setAttribute('aria-pressed', 'false'); });
        changed = true; render();
    });
    document.getElementById('keyform').addEventListener('submit', () => { changed = false; });
    window.addEventListener('beforeunload', e => { if (changed) { e.preventDefault(); e.returnValue = ''; } });

    // live preview of the printed header text
    const t = document.getElementById('ptitle'), cr = document.getElementById('pcourse');
    function header() {
        document.getElementById('hdr').style.display = t.value.trim() ? '' : 'none';
        document.getElementById('hdr-title').textContent = t.value.trim().toUpperCase();
        document.getElementById('crs').style.display = cr.value.trim() ? '' : 'none';
        document.getElementById('crs-text').textContent = 'Batch / Course: ' + cr.value.trim();
    }
    t.addEventListener('input', header); cr.addEventListener('input', header);
    header(); render();
})();
</script>
@endpush
