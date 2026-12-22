{{--
    Gyan (Moodle) panel of the faculty setup page — only for components whose
    Evaluation Through is "Gyan" (GyanMarksController / GyanMarksService).
    Outside the setup table's read-only fieldset on purpose: marks are fetched after
    the CC has approved the drive, when the setup itself is view only.
    Needs: $drive (driveViewModel), $subjectPk, $gyanComponents, $readOnly.
--}}
@php $gyanBase = url('admin/coe/faculty-examination-drive/'.(int) $drive['id'].'/gyan/'.(int) $subjectPk); @endphp

<style>
.gyan-panel        { background:#fff;border-radius:12px;padding:22px 26px;margin-top:22px; }
.gyan-panel h2     { font-size:17px;font-weight:700;margin:0 0 4px; }
.gyan-sub          { font-size:13px;color:var(--ds-ink-muted);margin-bottom:14px; }
.gyan-table        { width:100%;border-collapse:collapse;font-size:13px; }
.gyan-table th     { background:var(--ds-surface-2);font-weight:600;color:var(--ds-ink-muted);padding:9px 12px;border-bottom:1px solid var(--ds-line);white-space:nowrap; }
.gyan-table td     { padding:10px 12px;border-bottom:1px solid var(--ds-line);vertical-align:middle; }
.gyan-muted        { color:var(--ds-ink-muted); }
/* "Marks can be fetched once …": must not be missed, so a strong amber banner, not a pale alert. */
.gyan-blocked      { display:flex; align-items:center; gap:.6rem; margin:.5rem 0 1rem; padding:.85rem 1rem;
                     background:#fff3cd; border:1px solid #f0ad4e; border-left:6px solid #d97706; border-radius:8px;
                     color:#7a4100; font-size:.95rem; font-weight:600; }
.gyan-blocked.d-none { display:none !important; }
.gyan-blocked i    { font-size:1.35rem; color:#d97706; flex:none; }
.gyan-acts         { display:flex;gap:8px;flex-wrap:wrap; }
.gyan-tabs         { display:flex;gap:8px;margin:14px 0 10px; }
.gyan-tabs .btn.is-active { background:var(--ds-primary);color:#fff;border-color:var(--ds-primary); }
.gyan-list         { max-height:280px;overflow-y:auto;border:1px solid var(--ds-line);border-radius:8px; }
.gyan-item         { display:flex;align-items:center;gap:10px;padding:9px 12px;border-bottom:1px solid var(--ds-line);font-size:13px; }
.gyan-item:last-child { border-bottom:none; }
.gyan-item input   { width:16px;height:16px;accent-color:var(--ds-primary); }
.gyan-count        { font-size:12px;color:var(--ds-ink-muted);margin-top:8px; }
.gyan-status       { display:flex;flex-wrap:wrap;gap:8px;margin:6px 0 12px;font-size:12px; }
.gyan-status span  { border-radius:10px;padding:3px 10px;font-weight:600;background:var(--ds-surface-2); }
.gyan-status .ok   { background:#dcfce7;color:#15803d; }
.gyan-status .warn { background:#fef3c7;color:#b45309; }
.gyan-status .bad  { background:#fee2e2;color:#b91c1c; }
.gyan-marks        { width:100%;border-collapse:collapse;font-size:12px; }
.gyan-marks th     { background:var(--ds-surface-2);padding:7px 8px;border-bottom:1px solid var(--ds-line);white-space:nowrap;text-align:center; }
.gyan-marks td     { padding:7px 8px;border-bottom:1px solid var(--ds-line);text-align:center;white-space:nowrap; }
.gyan-marks td:first-child, .gyan-marks th:first-child { text-align:left; }
.gyan-cell-miss    { color:#b45309;font-style:italic; }
.gyan-flag         { display:inline-block;font-size:10px;font-weight:700;border-radius:6px;padding:0 5px;margin-left:3px;background:#e0e7ff;color:#3730a3; }
.gyan-final        { font-weight:700;color:var(--ds-primary); }
.gyan-row-btn      { display:inline-flex;align-items:center;gap:4px;margin-top:6px;padding:3px 9px;font-size:12px;font-weight:600;
                     border:1px solid var(--ds-primary);border-radius:6px;background:#fff;color:var(--ds-primary); }
.gyan-row-btn:disabled { opacity:.55; }
</style>

<div class="gyan-panel" id="gyanPanel">
    <h2><i class="bi bi-mortarboard me-1" aria-hidden="true"></i>Gyan (Moodle) marks</h2>
    <div class="gyan-sub">
        Components evaluated through <strong>Gyan</strong>: choose the Gyan course and its assignments / quizzes,
        then fetch the OTs' marks after the exam and use them as draft marks.
        @unless ($readOnly) To add one, set a component's <em>Evaluation Through</em> to Gyan and Save. @endunless
    </div>

    @if ($gyanComponents === [])
        <div class="gyan-muted">No component of this subject is evaluated through Gyan.</div>
    @else
        <div class="table-responsive">
            <table class="gyan-table">
                <thead>
                    <tr><th>Component</th><th>Gyan Course</th><th>Activities</th><th>Last Fetch</th><th>Action</th></tr>
                </thead>
                <tbody>
                    @foreach ($gyanComponents as $g)
                        <tr data-component="{{ $g['component_pk'] }}" data-name="{{ $g['component'] }}" data-max="{{ $g['max'] }}">
                            <td class="fw-semibold">{{ $g['component'] }}</td>
                            <td>{!! $g['course'] ? e($g['course']) : '<span class="gyan-muted">Not set up</span>' !!}</td>
                            <td>{{ $g['activities'] ?: '—' }}</td>
                            <td>{!! $g['last'] ? e($g['last']) : '<span class="gyan-muted">Never</span>' !!}</td>
                            <td>
                                <div class="gyan-acts">
                                    <button type="button" class="btn btn-sm btn-outline-primary gyan-open-config">
                                        <i class="bi bi-gear" aria-hidden="true"></i> {{ $g['course'] ? 'Gyan Setup' : 'Set up Gyan' }}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-primary gyan-open-marks" @disabled(! $g['course'])>
                                        <i class="bi bi-cloud-download" aria-hidden="true"></i> Marks
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

{{-- ── Gyan Setup: course + assignments / quizzes ─────────────────────────── --}}
<div class="modal fade" id="gyanConfigModal" tabindex="-1" aria-labelledby="gyanConfigLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content coe-modal border-0 shadow">
            <div class="modal-header coe-modal-header coe-modal-header--rule">
                <h5 class="modal-title" id="gyanConfigLabel">Gyan Setup — <span id="gyanConfigComponent"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body coe-modal-body">
                <div class="alert alert-info small d-none" id="gyanConfigReadOnly">
                    <i class="bi bi-lock me-1"></i>This drive has been approved by the Course Coordinator. The Gyan setup is view only.
                </div>
                <label class="coe-form-label" for="gyanCourse">Gyan Course<span class="coe-req">*</span></label>
                <select id="gyanCourse" class="form-select coe-control"><option value="">Loading courses…</option></select>

                <div class="gyan-tabs">
                    <button type="button" class="btn btn-outline-primary btn-sm gyan-tab is-active" data-type="assign" disabled>
                        <i class="bi bi-file-earmark-text"></i> Assignments <span class="badge text-bg-light ms-1" id="gyanCountAssign">0</span>
                    </button>
                    <button type="button" class="btn btn-outline-primary btn-sm gyan-tab" data-type="quiz" disabled>
                        <i class="bi bi-ui-checks"></i> Quizzes <span class="badge text-bg-light ms-1" id="gyanCountQuiz">0</span>
                    </button>
                </div>
                <div class="gyan-list" id="gyanList"><div class="gyan-item gyan-muted">Select a Gyan course.</div></div>
                <div class="gyan-count">Selected: <span id="gyanSelectedSummary">none</span>. The component mark is the total obtained ÷ total maximum of the selected activities, scaled to the component's max marks.</div>
            </div>
            <div class="modal-footer coe-modal-footer">
                <button type="button" class="btn coe-btn coe-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn coe-btn coe-btn-primary coe-btn--narrow" id="gyanConfigSave">Save</button>
            </div>
        </div>
    </div>
</div>

{{-- ── Gyan Marks: fetch, review, use as draft ────────────────────────────── --}}
<div class="modal fade" id="gyanMarksModal" tabindex="-1" aria-labelledby="gyanMarksLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content coe-modal border-0 shadow">
            <div class="modal-header coe-modal-header coe-modal-header--rule">
                <h5 class="modal-title" id="gyanMarksLabel">Gyan Marks — <span id="gyanMarksComponent"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body coe-modal-body">
                <div class="small mb-1"><strong>Gyan course:</strong> <span id="gyanMarksCourse">—</span></div>
                <div class="gyan-status" id="gyanMarksStatus"></div>
                <div class="gyan-blocked d-none" id="gyanMarksBlocked" role="alert"><i class="bi bi-exclamation-triangle-fill"></i><span id="gyanMarksBlockedText"></span></div>
                <div class="table-responsive" id="gyanMarksTableWrap"></div>
            </div>
            <div class="modal-footer coe-modal-footer">
                <button type="button" class="btn coe-btn coe-btn-cancel" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-outline-primary" id="gyanFetchBtn"><i class="bi bi-arrow-repeat"></i> Fetch Marks from Gyan</button>
                <button type="button" class="btn coe-btn coe-btn-primary" id="gyanApplyBtn"><i class="bi bi-check2-square"></i> Use as Draft Marks</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
$(function () {
    'use strict';
    var BASE = @json($gyanBase);
    var CSRF = @json(csrf_token());
    var current = null;             // { component, name, max }
    var acts = { assign: [], quiz: [] };
    var picked = { assign: {}, quiz: {} };
    var tab = 'assign';
    var canEdit = false;
    var fromRow = false;            // opened by choosing Gyan in the setup table (row may be unsaved)
    var COMPONENT_PKS = @json($gyanComponentPks ?? []);

    function esc(v) { return $('<div>').text(v == null ? '' : v).html(); }
    function url(path) { return BASE + '/' + current.component + '/' + path; }
    function api(method, path, data) {
        return $.ajax({ url: url(path), method: method, data: data, headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' } });
    }
    function fail(xhr, fallback) {
        var r = xhr.responseJSON || {};
        var msg = r.errors ? Object.values(r.errors)[0][0] : (r.message || fallback);
        Swal.fire({ icon: 'error', title: 'Gyan', text: msg });
    }
    function rowOf(btn) {
        var $tr = $(btn).closest('tr');
        return { component: $tr.data('component'), name: $tr.data('name'), max: $tr.data('max') };
    }

    /* ── Setup modal ───────────────────────────────────────────── */
    $('#gyanPanel').on('click', '.gyan-open-config', function () {
        openConfig(rowOf(this), false);
    });

    function openConfig(target, viaRow) {
        current = target;
        fromRow = viaRow;
        $('#gyanConfigComponent').text(current.name);
        acts = { assign: [], quiz: [] }; picked = { assign: {}, quiz: {} };
        $('#gyanCourse').html('<option value="">Loading courses…</option>').prop('disabled', true);
        $('#gyanList').html('<div class="gyan-item gyan-muted">Select a Gyan course.</div>');
        $('.gyan-tab').prop('disabled', true);
        updateSummary();
        bootstrap.Modal.getOrCreateInstance($('#gyanConfigModal')[0]).show();

        $.when(api('GET', 'config'), api('GET', 'courses')).done(function (cfg, crs) {
            cfg = cfg[0]; crs = crs[0];
            canEdit = cfg.canEdit;
            $('#gyanConfigReadOnly').toggleClass('d-none', canEdit);
            $('#gyanConfigSave').toggleClass('d-none', !canEdit);
            (cfg.selected || []).forEach(function (s) { picked[s.type][s.id] = true; });
            var opts = '<option value="">Select Gyan course</option>' + (crs.courses || []).map(function (c) {
                return '<option value="' + c.id + '">' + esc(c.fullname) + '</option>';
            }).join('');
            $('#gyanCourse').html(opts).prop('disabled', !canEdit);
            if (!(crs.courses || []).length) {
                $('#gyanList').html('<div class="gyan-item gyan-muted">No Gyan courses found for the subject\'s faculty.</div>');
            }
            if (cfg.course) { $('#gyanCourse').val(String(cfg.course.id)); loadActivities(cfg.course.id, true); }
        }).fail(function (xhr) {
            bootstrap.Modal.getOrCreateInstance($('#gyanConfigModal')[0]).hide();
            fail(xhr, 'Could not load the Gyan setup.');
        });
    }

    /* ── Choosing Gyan in the setup table opens Gyan Setup for that row ── */
    function rowTarget($row) {
        var name = $.trim($row.find('.fedc-sel-component').val() || '');
        return name && COMPONENT_PKS[name] ? { component: COMPONENT_PKS[name], name: name, max: $row.find('.fedc-max-marks').val() } : null;
    }
    function syncRowButton($row) {
        var isGyan = $row.find('.fedc-source').val() === 'Gyan';
        var $btn = $row.find('.gyan-row-btn');
        if (isGyan && !$btn.length) {
            $row.find('.fedc-source').after('<button type="button" class="gyan-row-btn"><i class="bi bi-gear"></i> Gyan setup</button>');
        } else if (!isGyan) {
            $btn.remove();
        }
    }
    $('#fedcMapBody .fedc-map-row').each(function () { syncRowButton($(this)); });

    $(document).on('change', '#fedcMapBody .fedc-source', function () {
        var $row = $(this).closest('.fedc-map-row');
        syncRowButton($row);
        if (this.value !== 'Gyan') { return; }
        var target = rowTarget($row);
        if (!target) {
            Swal.fire({ icon: 'warning', title: 'Pick a component first', text: 'Choose the component for this row, then set up its Gyan course and activities.' });
            return;
        }
        openConfig(target, true);
    });
    $(document).on('click', '#fedcMapBody .gyan-row-btn', function () {
        var target = rowTarget($(this).closest('.fedc-map-row'));
        if (!target) {
            Swal.fire({ icon: 'warning', title: 'Pick a component first' });
            return;
        }
        openConfig(target, true);
    });

    $('#gyanCourse').on('change', function () {
        picked = { assign: {}, quiz: {} };          // a new course: nothing selected yet
        if (this.value) { loadActivities(this.value, false); } else { $('#gyanList').html('<div class="gyan-item gyan-muted">Select a Gyan course.</div>'); }
        updateSummary();
    });

    function loadActivities(courseId, keepPicked) {
        $('#gyanList').html('<div class="gyan-item gyan-muted">Loading assignments and quizzes…</div>');
        api('GET', 'activities', { course: courseId }).done(function (res) {
            acts = { assign: res.assign || [], quiz: res.quiz || [] };
            $('#gyanCountAssign').text(acts.assign.length);
            $('#gyanCountQuiz').text(acts.quiz.length);
            $('.gyan-tab').prop('disabled', false);
            renderList();
            updateSummary();
        }).fail(function (xhr) {
            $('#gyanList').html('<div class="gyan-item text-danger">' + esc((xhr.responseJSON || {}).message || 'Could not load activities.') + '</div>');
        });
    }

    $('.gyan-tab').on('click', function () {
        tab = $(this).data('type');
        $('.gyan-tab').removeClass('is-active');
        $(this).addClass('is-active');
        renderList();
    });

    function renderList() {
        var list = acts[tab];
        if (!list.length) {
            $('#gyanList').html('<div class="gyan-item gyan-muted">No ' + (tab === 'assign' ? 'assignments' : 'quizzes') + ' in this course.</div>');
            return;
        }
        $('#gyanList').html(list.map(function (a) {
            // No maximum marks (scale or "no grade" in Gyan): shown, but cannot be picked.
            var points = a.grade !== null && a.grade !== undefined;
            return '<label class="gyan-item' + (points ? '' : ' gyan-muted') + '"><input type="checkbox" class="gyan-pick" value="' + a.id + '"' +
                (points && picked[tab][a.id] ? ' checked' : '') + (canEdit && points ? '' : ' disabled') + '>' +
                '<span>' + esc(a.name) + ' <span class="gyan-muted">(' + (points ? 'max ' + esc(a.grade) : 'not graded in points') + ')</span></span></label>';
        }).join(''));
    }

    $('#gyanList').on('change', '.gyan-pick', function () {
        if (this.checked) { picked[tab][this.value] = true; } else { delete picked[tab][this.value]; }
        updateSummary();
    });

    function updateSummary() {
        var a = Object.keys(picked.assign).length, q = Object.keys(picked.quiz).length;
        $('#gyanSelectedSummary').text(a || q ? a + ' assignment(s), ' + q + ' quiz(zes)' : 'none');
    }

    $('#gyanConfigSave').on('click', function () {
        var course = $('#gyanCourse').val();
        if (!course) { Swal.fire({ icon: 'warning', title: 'Select a Gyan course' }); return; }
        if (!Object.keys(picked.assign).length && !Object.keys(picked.quiz).length) {
            Swal.fire({ icon: 'warning', title: 'Select at least one assignment or quiz' }); return;
        }
        var $btn = $(this).prop('disabled', true);
        api('POST', 'config', { course: course, assign: Object.keys(picked.assign), quiz: Object.keys(picked.quiz) })
            .done(function (res) {
                bootstrap.Modal.getOrCreateInstance($('#gyanConfigModal')[0]).hide();
                if (fromRow) {
                    // The setup table may hold unsaved edits: no reload, just say what is left to do.
                    Swal.fire({ icon: 'success', title: 'Gyan setup saved',
                        text: res.message + ' Click Save at the bottom of the setup to keep Evaluation Through = Gyan for this component.' });
                    return;
                }
                Swal.fire({ icon: 'success', title: 'Saved', text: res.message, timer: 1800, showConfirmButton: false })
                    .then(function () { window.location.reload(); });
            })
            .fail(function (xhr) { fail(xhr, 'Could not save the Gyan setup.'); })
            .always(function () { $btn.prop('disabled', false); });
    });

    /* ── Marks modal ───────────────────────────────────────────── */
    $('#gyanPanel').on('click', '.gyan-open-marks', function () {
        current = rowOf(this);
        $('#gyanMarksComponent').text(current.name);
        $('#gyanMarksTableWrap').html('<div class="gyan-muted">Loading…</div>');
        bootstrap.Modal.getOrCreateInstance($('#gyanMarksModal')[0]).show();
        loadMarks();
    });

    function loadMarks() {
        api('GET', 'marks').done(renderMarks).fail(function (xhr) { fail(xhr, 'Could not load Gyan marks.'); });
    }

    function renderMarks(d) {
        $('#gyanMarksCourse').text(d.course ? d.course.name : '—');
        var r = d.run, s = [];
        if (!r) { s.push('<span>Not fetched yet</span>'); }
        else {
            s.push('<span class="' + (r.status === 'completed' ? 'ok' : (r.status === 'failed' ? 'bad' : 'warn')) + '">' + esc(r.status.charAt(0).toUpperCase() + r.status.slice(1)) + ' · ' + esc(r.at) + '</span>');
            if (r.status === 'failed' && r.error) { s.push('<span class="bad">' + esc(r.error) + '</span>'); }
            s.push('<span>OTs: ' + r.students + '</span>', '<span class="ok">Graded: ' + r.graded + '</span>',
                   '<span class="warn">Not graded: ' + r.not_graded + '</span>', '<span class="bad">No Gyan account: ' + r.unmapped + '</span>');
        }
        s.push('<span class="ok">Ready to use: ' + d.ready + '</span>');
        $('#gyanMarksStatus').html(s.join(''));
        $('#gyanMarksBlocked').toggleClass('d-none', !d.fetchBlocked);
        $('#gyanMarksBlockedText').text(d.fetchBlocked || '');
        $('#gyanFetchBtn, #gyanApplyBtn').prop('disabled', !!d.fetchBlocked);
        $('#gyanApplyBtn').prop('disabled', !!d.fetchBlocked || !d.ready);

        var head = '<tr><th>OT Code</th>' + d.activities.map(function (a) {
            return '<th>' + esc(a.name) + '<br><span class="gyan-muted">' + esc(a.type) + ' · /' + esc(a.max) + '</span>' +
                (a.missing ? '<br><span class="gyan-cell-miss">Not found in Gyan</span>' : '') + '</th>';
        }).join('') + '<th>Average Mark<br><span class="gyan-muted">/' + esc(d.componentMax) + '</span></th><th>In Sargam</th></tr>';

        var body = d.rows.map(function (row) {
            var cells = d.activities.map(function (a) {
                var c = row.cells[a.id];
                if (!c) { return '<td class="gyan-muted">—</td>'; }
                if (c.state !== 'graded') { return '<td class="gyan-cell-miss" title="' + esc(c.label) + '">' + esc(c.label) + '</td>'; }
                return '<td>' + esc(c.grade) + (c.overridden ? '<span class="gyan-flag" title="Overridden in the Gyan gradebook">OVR</span>' : '') +
                    (c.hidden ? '<span class="gyan-flag" title="Hidden from the OT in Gyan">HID</span>' : '') + '</td>';
            }).join('');
            var sargam = row.sargam ? esc(row.sargam.value) + (row.sargam.approved ? ' <span class="gyan-flag" style="background:#dcfce7;color:#15803d">Approved</span>' : ' <span class="gyan-muted">(draft)</span>') : '<span class="gyan-muted">—</span>';
            return '<tr><td>' + esc(row.code) + '</td>' + cells + '<td class="' + (row.mark === null ? 'gyan-cell-miss' : 'gyan-final') + '">' +
                (row.mark === null ? 'Incomplete' : esc(row.mark)) + '</td><td>' + sargam + '</td></tr>';
        }).join('');

        $('#gyanMarksTableWrap').html(d.rows.length
            ? '<table class="gyan-marks"><thead>' + head + '</thead><tbody>' + body + '</tbody></table>'
            : '<div class="gyan-muted">No OTs on this drive\'s course yet (roll numbers / unique codes not generated).</div>');
    }

    $('#gyanFetchBtn').on('click', function () {
        var $btn = $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Fetching…');
        api('POST', 'fetch').done(function (res) {
            Swal.fire({ toast: true, position: 'top-end', icon: res.status === 'failed' ? 'error' : 'success', title: res.message, timer: 3500, showConfirmButton: false });
            loadMarks();
        }).fail(function (xhr) { fail(xhr, 'Could not fetch marks.'); })
          .always(function () { $btn.prop('disabled', false).html('<i class="bi bi-arrow-repeat"></i> Fetch Marks from Gyan'); });
    });

    $('#gyanApplyBtn').on('click', function () {
        Swal.fire({
            icon: 'question', title: 'Use Gyan marks?',
            text: 'Complete component marks are saved as DRAFT marks in Sargam for the OTs you evaluate. Approved marks are never changed.',
            showCancelButton: true, confirmButtonText: 'Yes, use them'
        }).then(function (r) {
            if (!r.isConfirmed) { return; }
            api('POST', 'apply').done(function (res) {
                Swal.fire({ icon: 'success', title: 'Saved', text: res.message });
                loadMarks();
            }).fail(function (xhr) { fail(xhr, 'Could not use the Gyan marks.'); });
        });
    });
});
</script>
@endpush
