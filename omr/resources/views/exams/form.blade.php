@extends('omr::layout')
@section('title', $exam->exists ? 'Edit exam' : 'New exam')
@push('styles')
@include('admin.layouts.partials.select2-assets')
@endpush
@section('omr_content')
<div class="head">
    <div><h1>{{ $exam->exists ? 'Edit '.$exam->name : 'New exam' }}</h1>
        <p class="muted">Changing the key or marks rescores every sheet of this exam.</p></div>
    @if ($exam->exists)
        <div class="actions">
            <a class="btn ghost" href="{{ route('admin.coe.omr.exams.designer', $exam) }}">Mark key on OMR sheet</a>
            <a class="btn ghost" href="{{ route('admin.coe.omr.exams.show', $exam) }}">Back to results</a>
        </div>
    @endif
</div>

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

    <div class="panel">
        <h2 style="margin-bottom:6px">Answer key</h2>

        <div class="field" style="background:var(--ink-soft);border-radius:8px;padding:14px 16px">
            <label for="key_scan">Upload the answer key sheet (scanned OMR sheet filled with the correct answers)</label>
            <div class="row" style="align-items:end">
                <div><input id="key_scan" type="file" name="key_scan" accept=".jpg,.jpeg,.png"></div>
                <div><select name="key_scan_series" aria-label="Key sheet is for">
                    <option value="default">Main key (all sheets)</option>
                    @foreach ($exam->exists ? $exam->seriesList() : ['A','B','C','D'] as $s)<option value="{{ $s }}">Series {{ $s }} only</option>@endforeach
                </select></div>
            </div>
            <div class="hint">The marks are read straight into the key below. Questions with no mark or two marks are listed so you can type them in. A new key sheet replaces the old one and rescores every sheet.</div>
            @if ($exam->key_scan_path)
                <div class="hint" style="margin-top:6px"><a href="{{ route('admin.coe.omr.exams.key-scan', $exam) }}" target="_blank" rel="noopener">View the key sheet used</a></div>
            @endif
        </div>

        <p class="muted small" style="margin:0 0 14px">Or type the answers as letters in order (spaces are ignored; use <strong>-</strong> for a question that has no answer or is dropped), or paste lines like <code>1,A</code>, or upload a key CSV.</p>

        <div class="field">
            <label for="key_default">Main key (used for every sheet unless its booklet series has its own key)</label>
            <textarea id="key_default" name="key[default]" placeholder="AAAAABBBBB CCCCCDDDDD …">{{ old('key.default', $exam->keyString('default')) }}</textarea>
        </div>

        @php $formSeries = $exam->exists ? $exam->seriesList() : ['A','B','C','D']; @endphp
        <details @if (collect($formSeries)->contains(fn ($s) => ! empty($exam->answer_key[$s] ?? null))) open @endif>
            <summary>Separate keys for each booklet series ({{ implode(', ', $formSeries) }})</summary>
            @foreach ($formSeries as $s)
                <div class="field" style="margin-top:12px"><label for="key_{{ $s }}">Series {{ $s }}</label>
                    <textarea id="key_{{ $s }}" name="key[{{ $s }}]">{{ old('key.'.$s, $exam->keyString($s)) }}</textarea></div>
            @endforeach
        </details>

        <div class="row">
            <div class="field"><label for="key_file">Or upload a key CSV</label>
                <input id="key_file" type="file" name="key_file" accept=".csv,.txt">
                <div class="hint">Format: Question,Answer per line (e.g. LBSNAA_Answer_Key.csv). Replaces the key of the chosen series.</div></div>
            <div class="field"><label for="key_file_series">CSV is for</label>
                <select id="key_file_series" name="key_file_series">
                    <option value="default">Main key</option>
                    @foreach ($formSeries as $s)<option value="{{ $s }}">Series {{ $s }}</option>@endforeach
                </select></div>
        </div>
    </div>

    @unless ($exam->exists)
        <div class="panel">
            <label class="check" style="font-weight:600"><input type="checkbox" name="open_designer" value="1" @checked(old('open_designer'))>
                Optional: after creating, open the OMR sheet so I can design it, click the correct answers and print sheets</label>
        </div>
    @endunless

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
            info.textContent = 'Linked to ' + ((M.drives || {})[r.drive] || ('drive ' + r.drive)) + ' · ' + (r.type || 'type not set') + ' · max ' + r.max + ' · pass ' + r.pass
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
