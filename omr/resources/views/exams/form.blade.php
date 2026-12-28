@extends('omr::layout')
@section('title', $exam->exists ? 'Edit exam' : 'New exam')
@push('styles')
@include('admin.layouts.partials.select2-assets')
<style>
    .omr-app .key-source { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px; }
    @media (max-width: 900px) { .omr-app .key-source { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .omr-app .key-source__opt { display: flex; gap: 10px; align-items: flex-start; border: 1px solid var(--line, #d8dee8); border-radius: 8px; padding: 10px 12px; cursor: pointer; font-weight: 400; margin: 0; }
    .omr-app .key-source__opt:has(input:checked) { border-color: var(--accent, #1d4ed8); background: var(--ink-soft, #eef2fb); }
    .omr-app .key-source__opt input { margin-top: 3px; }
    .omr-app .key-source__opt strong { display: block; }
    .omr-app .key-source__opt small { color: var(--muted, #667085); }
    .omr-app .key-section { border: 0; padding: 0; margin: 0; min-width: 0; }
    .omr-app .key-section[hidden] { display: none; }
    .omr-app #markKeyBtn[hidden] { display: none; }
</style>
@endpush
@section('omr_content')
<div class="head">
    <div><h1>{{ $exam->exists ? 'Edit '.$exam->name : 'New exam' }}</h1>
        <p class="muted">Changing the key or marks rescores every sheet of this exam.</p></div>
    @if ($exam->exists)
        <div class="actions">
            {{-- only with Answer key type = System (clicked on the OMR sheet); shown / hidden by the radios below --}}
            <a class="btn ghost" id="markKeyBtn" href="{{ route('admin.coe.omr.exams.designer', $exam) }}" @if (old('key_source', 'scan') !== 'system') hidden @endif>Mark key on OMR sheet</a>
            <a class="btn ghost" href="{{ route('admin.coe.omr.exams.show', $exam) }}">Back to results</a>
        </div>
    @endif
</div>

{{-- The key sheet just uploaded was printed from another sheet design: offer to switch this exam to it. --}}
@if ($exam->exists && ($other = session('key_other_layout')))
    @php
        $otherExam = $other['from'] === 'standard' ? null : \Omr\Models\Exam::find($other['from']);
        $fromLabel = $other['from'] === 'standard' ? 'the standard LBSNAA sheet' : 'the sheet design of “'.($other['name'] ?? '').'”';
    @endphp
    @if ($other['from'] === 'standard' || $otherExam)
        <form method="post" action="{{ route('admin.coe.omr.exams.adopt-design', $exam) }}" class="flash err" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"
              onsubmit="return confirm(@js('Use '.$fromLabel.' for this exam? The question count becomes that sheet\'s. Then upload the answer key sheet again.'))">
            @csrf
            <input type="hidden" name="from" value="{{ $other['from'] }}">
            <input type="hidden" name="back" value="edit">
            <span>The key sheet was printed from {{ $fromLabel }}.</span>
            <button class="btn" type="submit">Use {{ $fromLabel }} for this exam</button>
            @if ($otherExam)
                <a class="btn ghost" href="{{ route('admin.coe.omr.exams.show', $otherExam) }}">Open “{{ $otherExam->name }}”</a>
            @endif
        </form>
    @endif
@endif

<form method="post" enctype="multipart/form-data" action="{{ $exam->exists ? route('admin.coe.omr.exams.update', $exam) : route('admin.coe.omr.exams.store') }}">
    @csrf
    @if ($exam->exists) @method('PUT') @endif

    <div class="panel">
        <h2 style="margin-bottom:6px">LBSNAA records</h2>
        @if (! $master)
            <p class="muted small" style="margin:0">The tables course_master, subject_master, component_master and examination_drive_component_maps were not found in <code>{{ config('omr.master.database') }}</code>, so they can’t be listed. You can still fill in the exam by hand.</p>
        @else
            <p class="muted small" style="margin:0 0 14px">Pick the examination drive component this OMR paper belongs to. Subject, component, date and marks fill in from it; you can still change them.</p>
            @php
                $mapRows = $maps->map(fn ($m) => [
                    'id' => $m->id,
                    'drive' => $m->examination_drive_id,
                    'subject' => $m->subject_master_pk,
                    'component' => $m->component_master_pk,
                    'topic' => trim((string) $m->topic),
                    'max' => $m->max_marks,
                    'pass' => $m->passing_marks,
                    'date' => $m->exam_date?->format('Y-m-d'),
                    'end' => $m->exam_end_date?->format('Y-m-d'),
                    'type' => $m->exam_type,
                    'omr' => $m->isOmrSuitable(),
                ])->values();
                $subjectNames = $subjects->mapWithKeys(fn ($x) => [$x->pk => $x->label()]);
                $componentNames = $components->mapWithKeys(fn ($x) => [$x->pk => $x->name()]);
                $driveIds = $maps->pluck('examination_drive_id')->unique()->sortDesc()->values();
                $driveNames = $driveIds->mapWithKeys(fn ($d) => [$d => ($drives[$d]['name'] ?? null) ?: 'Drive '.$d]);
                $driveCourses = $driveIds->mapWithKeys(fn ($d) => [$d => $drives[$d]['course'] ?? null])->filter();
                $curMap = $maps->firstWhere('id', (int) old('drive_component_map_id', $exam->drive_component_map_id));
            @endphp
            <input type="hidden" name="drive_component_map_id" id="drive_component_map_id" value="{{ old('drive_component_map_id', $exam->drive_component_map_id) }}">
            <div class="row">
                <div class="field"><label for="drive_pick">1 · Examination drive</label>
                    <select id="drive_pick" data-placeholder="Select Drive" data-allow-clear="true">
                        <option value="">Select Drive</option>
                        @foreach ($driveIds as $d)
                            <option value="{{ $d }}" @selected((string) ($curMap?->examination_drive_id) === (string) $d)>{{ $driveNames[$d] }}</option>
                        @endforeach
                    </select></div>
                <div class="field"><label for="subject_master_pk">2 · Subject</label>
                    <select id="subject_master_pk" name="subject_master_pk" data-placeholder="Select Subject" data-allow-clear="true">
                        <option value="">Select Subject</option>
                        @foreach ($subjects as $sub)
                            <option value="{{ $sub->pk }}" @selected((string) old('subject_master_pk', $exam->subject_master_pk) === (string) $sub->pk)>{{ $sub->label() }}</option>
                        @endforeach
                    </select></div>
                <div class="field"><label for="component_master_pk">3 · Component</label>
                    <select id="component_master_pk" name="component_master_pk" data-placeholder="Select Component" data-allow-clear="true">
                        <option value="">Select Component</option>
                        @foreach ($components as $cm)
                            <option value="{{ $cm->pk }}" @selected((string) old('component_master_pk', $exam->component_master_pk) === (string) $cm->pk)>{{ $cm->name() }}</option>
                        @endforeach
                    </select></div>
            </div>
            <label class="check" style="margin:-6px 0 10px"><input type="checkbox" id="omr_only"> Only offline objective papers (OMR)</label>
            <div class="hint" id="link_info" style="margin:-4px 0 14px"></div>
            <div class="row">
                <div class="field"><label for="course_master_pk">Course <span class="muted small">(sets the course name below)</span></label>
                    <select id="course_master_pk" name="course_master_pk" data-placeholder="Select Course" data-allow-clear="true">
                        <option value="">Select Course</option>
                        @foreach ($courses as $c)
                            <option value="{{ $c->pk }}" data-short="{{ $c->shortName() }}" @selected((string) old('course_master_pk', $exam->course_master_pk) === (string) $c->pk)>{{ $c->label() }}</option>
                        @endforeach
                    </select></div>
            </div>
            <script type="application/json" id="master_json">{!! json_encode(['maps' => $mapRows, 'subjects' => $subjectNames, 'components' => $componentNames, 'drives' => $driveNames, 'driveCourses' => $driveCourses, 'extraCourses' => $extraCourses->mapWithKeys(fn ($c) => [$c->pk => [$c->label(), $c->shortName()]])], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
            <div class="row">
                <div class="field"><label for="max_marks">Maximum marks of the component</label>
                    <input id="max_marks" type="number" step="0.01" min="0" name="max_marks" value="{{ old('max_marks', $exam->max_marks) }}">
                    <div class="hint">Results also show marks on this scale (percentage × maximum).</div></div>
                <div class="field"><label for="passing_marks">Passing marks</label>
                    <input id="passing_marks" type="number" step="0.01" min="0" name="passing_marks" value="{{ old('passing_marks', $exam->passing_marks) }}">
                    <div class="hint">If larger than the maximum, it is treated as a percentage.</div></div>
            </div>
        @endif
    </div>

    <div class="panel">
        <h2 style="margin-bottom:14px">Exam details</h2>
        <div class="row">
            <div class="field"><label for="course">Course</label>
                <input id="course" type="text" name="course" value="{{ old('course', $exam->course) }}" placeholder="Foundation Course"></div>
            <div class="field"><label for="name">Exam name</label>
                <input id="name" type="text" name="name" value="{{ old('name', $exam->name) }}" required placeholder="Mock Test 1"></div>
            <div class="field"><label for="exam_date">Date</label>
                <input id="exam_date" type="date" name="exam_date" value="{{ old('exam_date', $exam->exam_date?->format('Y-m-d')) }}"></div>
        </div>
        <div class="row">
            <div class="field"><label for="total_questions">Questions on the sheet</label>
                <input id="total_questions" type="number" name="total_questions" min="1" max="{{ $exam->exists && $exam->hasCustomSheet() ? 200 : 150 }}" value="{{ old('total_questions', $exam->total_questions) }}">
                <div class="hint">The standard sheet holds 150. A custom sheet (OMR sheet designer) shows only this many questions, up to what fits.</div></div>
            <div class="field"><label for="marks_correct">Marks per correct answer</label>
                <input id="marks_correct" type="number" step="0.01" name="marks_correct" value="{{ old('marks_correct', $exam->marks_correct) }}"></div>
            <div class="field"><label for="marks_wrong">Negative marks per wrong answer</label>
                <input id="marks_wrong" type="number" step="0.01" name="marks_wrong" value="{{ old('marks_wrong', $exam->marks_wrong) }}">
                <div class="hint">0 for no negative marking; 0.66 for one-third of 2 marks.</div></div>
        </div>
        <div class="field"><label for="notes">Notes</label>
            <textarea id="notes" name="notes" style="min-height:60px;letter-spacing:0">{{ old('notes', $exam->notes) }}</textarea></div>
    </div>

    @php
        $formSeries = $exam->exists ? $exam->seriesList() : ['A','B','C','D'];
        // Which way the key is given (key_source): only that section is shown and sent.
        // To hide a type, comment out its line; its section below stays (ExamController::saveKey reads all four).
        $keySources = [
            'scan' => ['Manual upload', 'Scanned OMR key sheet'],
            'input' => ['Input', 'Type the answers'],
            'csv' => ['CSV', 'Upload a key CSV'],
            'system' => ['System', 'Click the answers on the OMR sheet'],
        ];
        $keySource = old('key_source', 'scan');
        $keySource = isset($keySources[$keySource]) ? $keySource : 'scan';
        $mainKey = array_filter((array) ($exam->answer_key['default'] ?? []), fn ($a) => $a !== '');
    @endphp
    <div class="panel">
        <h2 style="margin-bottom:6px">Answer key</h2>
        @if ($exam->exists)
            <p class="muted small" style="margin:0 0 12px">Main key (all sheets):
                <strong>{{ $mainKey ? count($mainKey).' of '.$exam->total_questions.' answers set' : 'not set' }}</strong>.
                Only the answer key type picked below changes the key; the rest of it is kept.</p>
        @endif

        <div class="field">
            <label>Answer key type</label>
            <div class="key-source" role="radiogroup" aria-label="Answer key type">
                @foreach ($keySources as $value => [$title, $sub])
                    <label class="key-source__opt">
                        <input type="radio" name="key_source" value="{{ $value }}" @checked($keySource === $value)>
                        <span><strong>{{ $title }}</strong><small>{{ $sub }}</small></span>
                    </label>
                @endforeach
            </div>
        </div>

        <fieldset class="key-section" data-key-section="scan" @if ($keySource !== 'scan') hidden disabled @endif>
            <div class="field" style="background:var(--ink-soft);border-radius:8px;padding:14px 16px">
                <label for="key_scan">Upload the answer key sheet (scanned OMR sheet filled with the correct answers)</label>
                <div class="row" style="align-items:end">
                    <div><input id="key_scan" type="file" name="key_scan" accept=".jpg,.jpeg,.png"></div>
                    <div><select name="key_scan_series" aria-label="Key sheet is for">
                        <option value="default">Main key (all sheets)</option>
                        @foreach ($formSeries as $s)<option value="{{ $s }}">Series {{ $s }} only</option>@endforeach
                    </select></div>
                </div>
                <div class="hint">The marks are read straight into the key. Questions with no mark or two marks are listed so you can set them. A new key sheet replaces the old one and rescores every sheet.</div>
                @if ($exam->key_scan_path)
                    <div class="hint" style="margin-top:6px"><a href="{{ route('admin.coe.omr.exams.key-scan', $exam) }}" target="_blank" rel="noopener">View the key sheet used</a></div>
                @endif
            </div>
        </fieldset>

        <fieldset class="key-section" data-key-section="input" @if ($keySource !== 'input') hidden disabled @endif>
            <p class="muted small" style="margin:0 0 14px">Type the answers as letters in order (spaces are ignored; use <strong>-</strong> for a question that has no answer or is dropped), or paste lines like <code>1,A</code>.</p>
            <div class="field">
                <label for="key_default">Main key (used for every sheet unless its booklet series has its own key)</label>
                <textarea id="key_default" name="key[default]" placeholder="AAAAABBBBB CCCCCDDDDD …">{{ old('key.default', $exam->keyString('default')) }}</textarea>
            </div>
            <details @if (collect($formSeries)->contains(fn ($s) => ! empty($exam->answer_key[$s] ?? null))) open @endif>
                <summary>Separate keys for each booklet series ({{ implode(', ', $formSeries) }})</summary>
                @foreach ($formSeries as $s)
                    <div class="field" style="margin-top:12px"><label for="key_{{ $s }}">Series {{ $s }}</label>
                        <textarea id="key_{{ $s }}" name="key[{{ $s }}]">{{ old('key.'.$s, $exam->keyString($s)) }}</textarea></div>
                @endforeach
            </details>
        </fieldset>

        <fieldset class="key-section" data-key-section="csv" @if ($keySource !== 'csv') hidden disabled @endif>
            <div class="row">
                <div class="field"><label for="key_file">Upload a key CSV</label>
                    <input id="key_file" type="file" name="key_file" accept=".csv,.txt">
                    <div class="hint">Format: Question,Answer per line (e.g. LBSNAA_Answer_Key.csv). Replaces the key of the chosen series.</div></div>
                <div class="field"><label for="key_file_series">CSV is for</label>
                    <select id="key_file_series" name="key_file_series">
                        <option value="default">Main key</option>
                        @foreach ($formSeries as $s)<option value="{{ $s }}">Series {{ $s }}</option>@endforeach
                    </select></div>
            </div>
        </fieldset>

        <fieldset class="key-section" data-key-section="system" @if ($keySource !== 'system') hidden disabled @endif>
            @if ($exam->exists)
                <p class="muted small" style="margin:0">Click the correct answers on the exam's OMR sheet:
                    <a href="{{ route('admin.coe.omr.exams.designer', $exam) }}">Mark key on OMR sheet</a>. Saving here keeps the key as it is.</p>
            @else
                <input type="hidden" name="open_designer" value="1">
                <p class="muted small" style="margin:0">After <strong>Create exam</strong>, the exam's OMR sheet opens: click the correct answers on it (you can also design and print the sheet there).</p>
            @endif
        </fieldset>
    </div>

    <div class="actions" style="margin-top:18px">
        <button class="btn" type="submit">{{ $exam->exists ? 'Save and rescore' : 'Create exam' }}</button>
        <a class="btn ghost" href="{{ $exam->exists ? route('admin.coe.omr.exams.show', $exam) : route('admin.coe.omr.exams.index') }}">Cancel</a>
    </div>
</form>

@if ($exam->exists)
    <form method="post" action="{{ route('admin.coe.omr.exams.destroy', $exam) }}" style="margin-top:28px" onsubmit="return confirm('Delete this exam, all its sheets and scans? This cannot be undone.')">
        @csrf @method('DELETE')
        <button class="btn danger" type="submit">Delete exam and all its sheets</button>
    </form>
@endif
@endsection

@push('scripts')
<script>
// Answer key type: only the picked section is shown, and only its fields are sent (a disabled fieldset sends nothing).
(function () {
    var radios = document.querySelectorAll('input[name="key_source"]');
    function show() {
        var picked = (document.querySelector('input[name="key_source"]:checked') || {}).value;
        document.querySelectorAll('[data-key-section]').forEach(function (sec) {
            var on = sec.getAttribute('data-key-section') === picked;
            sec.hidden = !on;
            sec.disabled = !on;
        });
        var mark = document.getElementById('markKeyBtn');
        if (mark) mark.hidden = picked !== 'system';
    }
    radios.forEach(function (r) { r.addEventListener('change', show); });
    show();
})();
(function () {
    const data = document.getElementById('master_json');
    if (!data) return;
    const M = JSON.parse(data.textContent);
    const $ = id => document.getElementById(id);
    const drive = $('drive_pick'), subject = $('subject_master_pk'), component = $('component_master_pk');
    const mapId = $('drive_component_map_id'), info = $('link_info'), omrOnly = $('omr_only');
    const courseSel = $('course_master_pk'), courseText = $('course'), nameInput = $('name');
    const allSubjects = [...subject.options].map(o => [o.value, o.text]);
    const allComponents = [...component.options].map(o => [o.value, o.text]);
    const allCourses = [...courseSel.options].map(o => [o.value, o.text]);
    const courseShort = Object.fromEntries([...courseSel.options].map(o => [o.value, o.dataset.short || '']));

    const rows = () => M.maps.filter(r => !omrOnly.checked || r.omr);
    const fill = (sel, list, keep) => {
        const cur = keep ? sel.value : '';
        sel.innerHTML = '';
        list.forEach(([v, t]) => { const o = new Option(t, v); sel.add(o); });
        sel.value = list.some(([v]) => String(v) === String(cur)) ? cur : '';
        const real = list.filter(([v]) => v !== '');
        if (!sel.value && real.length === 1 && drive.value) sel.value = real[0][0];   // only one choice: take it
        if (window.jQuery) window.jQuery(sel).trigger('change.select2');              // searchable dropdown shows the new value
    };
    // the dropdowns are Select2 (searchable): a pick fires a jQuery change, which addEventListener never hears
    const onChange = (el, fn) => window.jQuery ? window.jQuery(el).on('change', fn) : el.addEventListener('change', fn);

    // 1 → 2: subjects of the chosen drive
    function refreshSubjects(keep) {
        if (!drive.value) { fill(subject, allSubjects, keep); return; }
        const ids = [...new Set(rows().filter(r => String(r.drive) === drive.value).map(r => String(r.subject)))];
        fill(subject, [['', 'Select Subject'], ...ids.map(id => [id, M.subjects[id] || 'Subject ' + id])], keep);
    }

    // 2 → 3: components of the chosen drive + subject
    function refreshComponents(keep) {
        if (!drive.value) { fill(component, allComponents, keep); return; }
        const ids = [...new Set(rows().filter(r => String(r.drive) === drive.value && (!subject.value || String(r.subject) === subject.value)).map(r => String(r.component)))];
        fill(component, [['', 'Select Component'], ...ids.map(id => [id, M.components[id] || 'Component ' + id])], keep);
    }

    // 1 → course: a drive belongs to one course, so its course fills in (no drive: the active courses)
    const extra = M.extraCourses || {};                              // drives' courses that are not active
    Object.keys(extra).forEach(pk => { courseShort[pk] = extra[pk][1]; });
    function refreshCourse(keep) {
        const pk = drive.value ? String((M.driveCourses || {})[drive.value] || '') : '';
        const one = pk && (allCourses.find(([v]) => v === pk) || (extra[pk] ? [pk, extra[pk][0]] : null));
        if (!one) { fill(courseSel, allCourses, keep); return; }
        fill(courseSel, [allCourses[0], one], false);                 // placeholder + the drive's course, picked
        if (courseShort[pk]) courseText.value = courseShort[pk];
    }

    // 3 → record: drive + subject + component is one row of examination_drive_component_maps
    function applyRecord() {
        const r = drive.value && subject.value && component.value
            ? M.maps.find(x => String(x.drive) === drive.value && String(x.subject) === subject.value && String(x.component) === component.value)
            : null;
        mapId.value = r ? r.id : '';
        if (r) {
            if (r.max !== null) $('max_marks').value = r.max;
            if (r.pass !== null) $('passing_marks').value = r.pass;
            if (r.date) $('exam_date').value = r.date;
            info.textContent = 'Linked to ' + ((M.drives || {})[r.drive] || ('drive ' + r.drive)) + (r.topic ? ' · Topic: ' + r.topic : '') + ' · ' + (r.type || 'type not set') + ' · max ' + r.max + ' · pass ' + r.pass
                + (r.date ? ' · ' + r.date.split('-').reverse().join('/') + (r.end && r.end !== r.date ? '–' + r.end.split('-').reverse().join('/') : '') : '');
        } else {
            info.textContent = drive.value ? 'Select the subject and component of this drive.' : 'Select the drive, subject and component of this OMR paper.';
        }
        updateName();
    }

    // exam name follows subject + component until you type your own name
    const autoText = () => {
        const sn = subject.value ? subject.selectedOptions[0].text.replace(/\s*\([^)]*\)\s*$/, '') : '';
        const cn = component.value ? component.selectedOptions[0].text : '';
        return [sn, cn].filter(Boolean).join(' — ');
    };
    let manualName = false;
    function updateName() {
        const auto = autoText();
        if (!manualName && auto) nameInput.value = auto;
    }
    nameInput.addEventListener('input', () => { manualName = nameInput.value.trim() !== '' && nameInput.value !== autoText(); });

    onChange(drive, () => { refreshCourse(false); refreshSubjects(false); refreshComponents(false); applyRecord(); });
    onChange(subject, () => { refreshComponents(true); applyRecord(); });
    onChange(component, applyRecord);
    omrOnly.addEventListener('change', () => { refreshSubjects(true); refreshComponents(true); applyRecord(); });
    onChange(courseSel, () => { const v = courseSel.value; if (v && courseShort[v]) courseText.value = courseShort[v]; });

    refreshCourse(true); refreshSubjects(true); refreshComponents(true);
    manualName = nameInput.value.trim() !== '' && nameInput.value !== autoText();   // editing: keep a name you typed before
    applyRecord();

    // Searchable dropdowns, started here and not by the global data-searchable hook: that one runs
    // before admin_assets/js/custom.js, whose $(".select2").select2() then wraps Select2's own box
    // (class "select2") in a second, empty one ("No results found"). This ready handler runs after
    // custom.js's (as CoeGrid's filters do).
    if (window.jQuery && window.jQuery.fn.select2) {
        window.jQuery(function () {
            [drive, subject, component, courseSel].forEach(el => window.jQuery(el).select2({
                width: '100%', placeholder: el.dataset.placeholder, allowClear: true,
            }));
        });
    }
})();
</script>
@endpush
