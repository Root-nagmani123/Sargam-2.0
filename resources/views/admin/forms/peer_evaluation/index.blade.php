@extends('admin.layouts.master')
@section('title', 'Peer Evaluation Form | Sargam Admin')

{{-- The OT-facing evaluation form, in the module's new design.

     Laid out like the admin's Form Preview (reflection_fields/preview.blade.php)
     so what an admin previews is what an OT gets, and it reuses that page's
     classes from peer-evaluation-admin.css (.pe-preview-page). Everything else is
     sargam-app.css: --ds-* tokens, .ds-card, .ds-form-label/.ds-control,
     .ds-form-footer, .ds-btn-cancel/.ds-btn-submit. Page-only rules below. --}}
@push('styles')
<link rel="stylesheet"
      href="{{ asset('css/peer-evaluation-admin.css') }}?v={{ @filemtime(public_path('css/peer-evaluation-admin.css')) ?: time() }}">
<style>
    .pe-form-page .pe-scope-chip {
        display: inline-flex;
        align-items: center;
        gap: var(--ds-space-1);
        padding: var(--ds-space-1) 0.75rem;
        border: 1px solid var(--ds-line);
        border-radius: var(--ds-radius-1);
        background: var(--ds-surface);
        font-size: 0.8125rem;
        color: var(--ds-ink-muted);
    }
    .pe-form-page .pe-scope-chip strong { color: var(--ds-ink); font-weight: 600; }

    .pe-form-page .pe-form-card .card-body { padding: var(--ds-space-4); }
    @media (max-width: 575.98px) {
        .pe-form-page .pe-form-card .card-body { padding: var(--ds-space-3); }
    }

    .pe-form-page .pe-form-alert {
        display: flex;
        align-items: flex-start;
        gap: var(--ds-space-2);
        border-radius: var(--ds-radius-1);
    }
    .pe-form-page .pe-form-alert > .bi { font-size: 1.1rem; line-height: 1.4; }

    /* Criterion header: name over its range. */
    .pe-form-page .pe-crit-range {
        display: block;
        font-weight: 400;
        color: var(--ds-ink-muted);
    }

    /* Score box. Wide enough for two digits and a decimal; Bootstrap's valid/
       invalid tick is dropped because it took ~46px of padding and hid the
       second digit of 10, 11, 12. The border colour carries the state. */
    .pe-form-page .score-input.form-control,
    .pe-form-page .score-input.form-control.is-valid,
    .pe-form-page .score-input.form-control.is-invalid {
        width: 96px;
        min-height: var(--ds-control-h);
        padding: 0.4rem 0.5rem;
        border: 1px solid #d0d5dd;
        border-radius: var(--ds-radius-1);
        background-image: none;
        font-size: 0.875rem;
        font-weight: 600;
        text-align: center;
        color: var(--ds-ink);
    }
    .pe-form-page .score-input.form-control:focus {
        border-color: var(--ds-primary);
        box-shadow: var(--ds-focus-ring);
    }
    .pe-form-page .score-input.form-control.is-invalid { border-color: #dc2626; }
    /* This peer's Distribute Marks add up to more than the per-peer pool. */
    .pe-form-page .score-input.form-control.pe-over { border-color: #dc2626; background-color: #fef2f2; }

    /* custom.css lets column 2 wrap freely; among fixed-width score boxes it was
       squeezed until every name broke over two or three lines. */
    .pe-form-page .programme-dt-table tbody td:nth-child(2) { min-width: 200px; }

    .pe-form-page .pe-remarks-col { min-width: 220px; }
    /* textarea.ds-control is 5rem tall - right for a form field, too tall for a row. */
    .pe-form-page .pe-remarks-col textarea.ds-control { min-height: var(--ds-control-h); }

    .pe-form-page .pe-btn-reset {
        min-width: 132px;
        min-height: var(--ds-control-h);
        border: 1px solid #fcd34d;
        border-radius: var(--ds-radius-1);
        background: var(--ds-surface);
        color: #b45309;
        font-weight: 500;
    }
    .pe-form-page .pe-btn-reset:hover { background: #fffbeb; border-color: #f59e0b; color: #92400e; }

    .pe-form-page .pe-spin { display: inline-block; animation: pe-spin 1s linear infinite; }
    @keyframes pe-spin { to { transform: rotate(360deg); } }
</style>
@endpush

@section('setup_content')
<div class="container-fluid pe-page pe-preview-page pe-form-page">
    <x-breadcrum :title="'Peer Evaluation Form'"
                 :items="[
                     ['label' => 'Home', 'url' => route('admin.dashboard')],
                     ['label' => 'My Peer Evaluation', 'url' => route('peer.user_groups')],
                     ['label' => 'Evaluation Form', 'url' => null],
                 ]" />

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show pe-form-alert mb-3" role="alert">
            <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
            <div class="flex-grow-1">{{ session('success') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    {{-- store() refuses a submission by redirecting back with 'error'
         (not in the group, form closed, score over the column's max,
         Distribute Marks over the group's pool). Without this the
         rejection was silent and the OT saw an unchanged form. --}}
    @if (session('error'))
        <div class="alert alert-danger alert-dismissible fade show pe-form-alert mb-3" role="alert">
            <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
            <div class="flex-grow-1"><strong>Not saved.</strong> {{ session('error') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    {{-- Which evaluation this is. The OT picks the group on My Peer Evaluation;
         this row only says which one they are in. --}}
    @if ($selectedGroup)
        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
            <span class="pe-scope-chip"><i class="bi bi-people" aria-hidden="true"></i> Group <strong>{{ $selectedGroup->group_name }}</strong></span>
            @if ($selectedGroup->event_name ?? null)
                <span class="pe-scope-chip"><i class="bi bi-calendar-event" aria-hidden="true"></i> Event <strong>{{ $selectedGroup->event_name }}</strong></span>
            @endif
            @if (empty($closedReason) && count($members) > 0)
                <span class="pe-scope-chip"><i class="bi bi-person-check" aria-hidden="true"></i> Peers to evaluate <strong>{{ count($members) }}</strong></span>
            @endif
            <a href="{{ route('peer.user_report', ['groupId' => $selectedGroup->id]) }}"
               class="btn btn-outline-primary btn-sm ms-md-auto d-inline-flex align-items-center gap-1">
                <i class="bi bi-bar-chart-line" aria-hidden="true"></i> My Peer Ratings
            </a>
        </div>
    @endif

    {{-- A locked evaluation shows NO FORM.

         It used to render the whole grid disabled, on the reasoning
         that an OT could still read back what they had submitted. On
         screen that reads as a form: the criteria, the peers, the
         reflection questions and a Submit button, all greyed out -
         and when the criteria behind it had been switched off it was
         a form of names with nothing to score. An evaluation that
         cannot be filled should not be presented as one.

         What they get instead is the reason, in the same sentence
         store() would refuse them with, and the way on to their own
         report. --}}
    @if (!empty($closedReason))
        <div class="card ds-card">
            <div class="card-body">
                <div class="ds-empty-state">
                    <i class="bi bi-lock fs-2 d-block mb-2" aria-hidden="true"></i>
                    <h2 class="h6 fw-semibold text-body mb-1">This evaluation is not open</h2>
                    <p class="mb-3">{{ $closedReason }}</p>
                    <div class="d-flex flex-wrap justify-content-center gap-2">
                        <a href="{{ route('peer.user_groups') }}" class="btn ds-btn-cancel">Back to my evaluations</a>
                        @if ($selectedGroupId)
                            <a href="{{ route('peer.user_report', ['groupId' => $selectedGroupId]) }}" class="btn ds-btn-submit">My Peer Ratings</a>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @elseif ($selectedGroupId && count($members) > 0)
        @php
            // The cap on one box, per criterion, from the same call store()
            // validates with: Rate Peers caps on the column's own Max Marks,
            // Distribute Marks on the group's pool - there the marks come out of
            // one shared budget, so a box held to the column max stopped an OT
            // giving a bigger share to one peer while the pool still had marks.
            $cellMax = $columns->mapWithKeys(fn ($column) => [
                $column->id => \App\Support\PeerEvaluationForm::cellMax($column, $selectedGroup),
            ]);
            $pool = \App\Support\PeerEvaluationForm::poolFor($selectedGroup);
            $distributeColumns = $columns->where(
                'evaluation_type',
                \App\Models\PeerColumn::TYPE_DISTRIBUTE_MARKS
            );
            // "10.00" -> "10", "7.50" -> "7.5". Marks are decimals but read as counts.
            $trim = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
        @endphp
        <form method="POST" action="{{ route('peer.store') }}" id="evaluationForm">
            @csrf
            <input type="hidden" name="group_id" value="{{ $selectedGroupId }}">

            <div class="card ds-card pe-form-card">
                <div class="card-body">
                    <h2 class="pe-preview-heading mb-3">Evaluation Form</h2>

                    {{-- Distribute Marks: the pool is PER PEER - for each peer, the
                         marks given across the Distribute Marks criteria add up to
                         at most the pool. store() checks the same per-peer total. --}}
                    @if ($distributeColumns->isNotEmpty() && $pool > 0)
                        <div class="alert alert-info pe-form-alert flex-wrap align-items-center mb-3"
                             id="peerPoolBanner" data-pool="{{ $trim($pool) }}" role="status">
                            <i class="bi bi-info-circle" aria-hidden="true"></i>
                            <span>
                                @if ($distributeColumns->count() > 1)
                                    For each peer, your marks for {{ $distributeColumns->pluck('column_name')->join(', ', ' and ') }}
                                    can add up to at most <strong>{{ $trim($pool) }}</strong>.
                                @else
                                    {{ $distributeColumns->first()->column_name }}: give each peer up to <strong>{{ $trim($pool) }}</strong> marks.
                                @endif
                            </span>
                            <span class="ms-auto d-none" id="peerPoolOver"></span>
                        </div>
                    @endif

                    <div class="programme-dt-panel mb-4">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 w-100 programme-dt-table" data-ds-stack="false">
                                <thead>
                                    <tr>
                                        <th scope="col">S. No.</th>
                                        <th scope="col">Name &amp; OT Code</th>
                                        @foreach ($columns as $column)
                                            <th scope="col" class="text-center">
                                                {{ $column->column_name }}
                                                <span class="pe-crit-range">(0-{{ $trim($cellMax[$column->id]) }}{{ $column->evaluation_type === \App\Models\PeerColumn::TYPE_DISTRIBUTE_MARKS && $distributeColumns->count() > 1 ? ' per peer, shared' : '' }})</span>
                                            </th>
                                        @endforeach
                                        {{-- Remarks: one free-text note per evaluated OT, stored in
                                             peer_evaluation_remarks. Shown whenever a criterion asks
                                             for one (peer_columns.has_remarks); store() applies the
                                             same gate, so the column always has somewhere to save to. --}}
                                        @if ($allowsRemarks)
                                            <th scope="col" class="pe-remarks-col">Remarks</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($members as $index => $member)
                                        <tr class="evaluation-row">
                                            <td>{{ str_pad($index + 1, 2, '0', STR_PAD_LEFT) }}</td>
                                            <td>
                                                <div class="pe-preview-member">{{ $member->first_name }}</div>
                                                <div class="pe-preview-otcode">- {{ $member->ot_code ?: 'No OT code' }}</div>
                                            </td>
                                            @foreach ($columns as $column)
                                                <td class="text-center">
                                                    {{-- Rate Peers caps on the COLUMN's own Max Marks;
                                                         Distribute Marks caps on the group's pool -
                                                         PeerEvaluationForm::cellMax() decides which, and
                                                         store() validates the box with the same call.
                                                         min="0": store() accepts 0..max and the box
                                                         defaults to 0. --}}
                                                    <input type="number"
                                                        min="0"
                                                        max="{{ $trim($cellMax[$column->id]) }}"
                                                        step="any"
                                                        name="scores[{{ $member->id }}][{{ $column->id }}]"
                                                        data-evaluation-type="{{ $column->evaluation_type }}"
                                                        class="form-control score-input mx-auto"
                                                        value="{{ old("scores.{$member->id}.{$column->id}", $answers['scores'][$member->id][$column->id] ?? 0) }}"
                                                        required
                                                        onchange="validateScore(this)"
                                                        aria-label="{{ $column->column_name }} for {{ $member->first_name }}">
                                                </td>
                                            @endforeach
                                            @if ($allowsRemarks)
                                                <td class="pe-remarks-col">
                                                    <textarea name="remarks[{{ $member->id }}]"
                                                              class="form-control ds-control"
                                                              rows="2"
                                                              maxlength="2000"
                                                              placeholder="Optional note about {{ $member->first_name }}"
                                                              aria-label="Remarks for {{ $member->first_name }}">{{ old("remarks.{$member->id}", $answers['remarks'][$member->id] ?? '') }}</textarea>
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    @if (count($reflectionFields) > 0)
                        <h2 class="pe-preview-heading mb-3">Reflection &amp; Feedback</h2>
                        @foreach ($reflectionFields as $field)
                            @include('admin.forms.peer_evaluation._reflection_input', ['answer' => $answers['reflections'][$field->id] ?? null])
                        @endforeach
                    @endif

                    {{-- No closed-state guard here: the whole form is behind
                         @if(empty($closedReason)), and store() re-checks the same
                         rule regardless - the route is reachable without this page. --}}
                    <div class="ds-form-footer">
                        <a href="{{ route('peer.user_groups') }}" class="btn ds-btn-cancel">Cancel</a>
                        <button type="button" class="btn pe-btn-reset" onclick="resetScores()">Reset Scores</button>
                        @unless ($hasSubmitted)
                            <button type="submit" class="btn btn-outline-primary" name="save_as" value="draft" formnovalidate>Save Draft</button>
                        @endunless
                        <button type="submit" class="btn ds-btn-submit">Submit Evaluation</button>
                    </div>
                </div>
            </div>
        </form>
    @elseif ($selectedGroupId)
        <div class="card ds-card">
            <div class="card-body">
                <div class="ds-empty-state">
                    <i class="bi bi-people fs-2 d-block mb-2" aria-hidden="true"></i>
                    <h2 class="h6 fw-semibold text-body mb-1">No peers to evaluate</h2>
                    <p class="mb-0">This group has no other members yet. Please contact the administrator.</p>
                </div>
            </div>
        </div>
    @else
        <div class="card ds-card">
            <div class="card-body">
                <div class="ds-empty-state">
                    <i class="bi bi-clipboard-check fs-2 d-block mb-2" aria-hidden="true"></i>
                    <h2 class="h6 fw-semibold text-body mb-1">No evaluation assigned</h2>
                    <p class="mb-0">You are not in any peer evaluation group yet.</p>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    // 0 is a score, and marks are decimals.
    //
    // This read the box with parseInt and forced anything under 1 back up to
    // 1, so an OT could not give a peer nothing and 7.5 silently became 7.
    // Under Distribute Marks that made the form unfillable: the pool only
    // stretches so far, so most peers legitimately get 0.
    function validateScore(input) {
        const parsedMax = parseFloat(input.getAttribute('max'));
        const maxMarks = isNaN(parsedMax) ? 10 : parsedMax;
        const raw = String(input.value).trim();

        if (raw === '') {
            // Left empty rather than filled in for them: the value must not
            // jump back under the cursor of someone retyping a score. The
            // submit handler is what reports a box still blank at the end.
            setScoreState(input, false);
        } else {
            const value = parseFloat(raw);

            if (isNaN(value) || value < 0) {
                input.value = 0;
                setScoreState(input, false);
            } else if (value > maxMarks) {
                input.value = maxMarks;
                setScoreState(input, false);
            } else {
                setScoreState(input, true);
            }
        }

        updatePool();
    }

    function setScoreState(input, ok) {
        input.classList.toggle('is-invalid', !ok);
        input.classList.toggle('is-valid', ok);
    }

    /**
     * The Distribute Marks pool is PER PEER: in each row, the distribute boxes
     * may add up to at most the pool. Flags every row over it and returns the
     * first such row (null when all are within). store() checks the same total.
     */
    function updatePool() {
        const banner = document.getElementById('peerPoolBanner');
        if (!banner) { return null; }

        const pool = parseFloat(banner.dataset.pool) || 0;
        // Rounded to the 2dp scores are stored at (0.1 + 0.2 float noise).
        const round = (n) => Math.round(n * 100) / 100;
        const overRows = [];

        document.querySelectorAll('#evaluationForm tr.evaluation-row').forEach(row => {
            const boxes = row.querySelectorAll('.score-input[data-evaluation-type="distribute_marks"]');
            let given = 0;
            boxes.forEach(input => { const v = parseFloat(input.value); if (!isNaN(v)) { given += v; } });
            const over = pool > 0 && round(given) > pool;
            boxes.forEach(input => input.classList.toggle('pe-over', over));
            if (over) { overRows.push(row); }
        });

        const status = document.getElementById('peerPoolOver');
        status.textContent = overRows.length === 1 ? '1 peer is over the limit' : `${overRows.length} peers are over the limit`;
        status.classList.toggle('d-none', overRows.length === 0);
        banner.classList.toggle('alert-danger', overRows.length > 0);
        banner.classList.toggle('alert-info', overRows.length === 0);

        return overRows[0] || null;
    }

    function resetScores() {
        const form = document.getElementById('evaluationForm');
        if (!form) return;

        if (confirm('Reset all scores to 0? Nothing is saved until you submit.')) {
            form.querySelectorAll('.score-input').forEach(input => {
                input.value = 0;
                input.classList.remove('is-valid', 'is-invalid');
            });
            updatePool();
            showNotification('All scores have been reset', 'info');
        }
    }

    function showNotification(message, type = 'success') {
        const toast = document.createElement('div');
        toast.className = `alert alert-${type} alert-dismissible fade show position-fixed top-0 end-0 m-3 shadow`;
        toast.style.zIndex = '9999';
        toast.style.minWidth = '300px';
        toast.setAttribute('role', 'status');
        toast.textContent = message;
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'btn-close';
        close.setAttribute('data-bs-dismiss', 'alert');
        close.setAttribute('aria-label', 'Close');
        toast.appendChild(close);
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 3000);
    }

    /** Why one reflection question cannot be submitted yet, or '' when it can. */
    function reflectionProblem(block) {
        const other = block.querySelector('.pe-choice-other');
        const otherText = block.querySelector('.pe-choice-other-text');
        if (other && other.checked && !otherText.value.trim()) { return 'Please write your "Other" answer.'; }

        const textarea = block.querySelector('textarea');
        const count = textarea
            ? (textarea.value.trim() ? 1 : 0)
            : block.querySelectorAll('.pe-choice input:checked').length;
        const min = parseInt(block.dataset.min, 10) || 0;
        const max = parseInt(block.dataset.max, 10) || 0;

        if (count === 0) { return block.dataset.required === '1' ? 'This question is required.' : ''; }
        if (count < min) { return `Select at least ${min}.`; }
        if (max && count > max) { return `Select at most ${max}.`; }
        return '';
    }

    function syncReflection(block) {
        const other = block.querySelector('.pe-choice-other');
        if (other) { block.querySelector('.pe-choice-other-text').classList.toggle('d-none', !other.checked); }

        // At the maximum, the remaining boxes are disabled rather than refused later.
        const max = parseInt(block.dataset.max, 10) || 0;
        if (max) {
            const boxes = Array.from(block.querySelectorAll('.pe-choice input'));
            const full = boxes.filter(box => box.checked).length >= max;
            boxes.forEach(box => { box.disabled = full && !box.checked; });
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.pe-reflection').forEach(block => {
            syncReflection(block);
            block.addEventListener('change', () => {
                syncReflection(block);
                block.querySelector('.pe-error').classList.remove('is-shown');
            });
        });

        document.querySelectorAll('.score-input').forEach(input => {
            input.addEventListener('input', function () { validateScore(this); });
            input.addEventListener('blur', function () { validateScore(this); });
        });

        // The pool starts out reflecting whatever was saved last time, not 0 -
        // the boxes reopen filled in with the previous submission.
        updatePool();

        const evaluationForm = document.getElementById('evaluationForm');
        if (!evaluationForm) return;

        evaluationForm.addEventListener('submit', function (e) {
            const isDraft = e.submitter?.value === 'draft';

            // EMPTY, not "under 1": 0 is a score an OT is entitled to give.
            const emptyScores = Array.from(this.querySelectorAll('.score-input')).filter(input =>
                String(input.value).trim() === '' || isNaN(parseFloat(input.value))
            );

            if (!isDraft && emptyScores.length > 0) {
                e.preventDefault();
                showNotification(`Please fill all ${emptyScores.length} empty score field(s) before submitting.`, 'warning');
                emptyScores.forEach(input => input.classList.add('is-invalid'));
                emptyScores[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
                return false;
            }

            // A peer over the Distribute Marks limit: store() refuses this and
            // sends the whole form back, so catch it while the boxes are in view.
            const overRow = updatePool();

            if (overRow) {
                e.preventDefault();
                const name = overRow.querySelector('.pe-preview-member')?.textContent.trim() || 'a peer';
                const pool = document.getElementById('peerPoolBanner').dataset.pool;
                showNotification(`Distribute Marks for ${name} add up to more than ${pool}. Lower them before saving.`, 'warning');
                overRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return false;
            }

            if (isDraft) { return true; }

            let firstProblem = null;
            this.querySelectorAll('.pe-reflection').forEach(block => {
                const problem = reflectionProblem(block);
                const slot = block.querySelector('.pe-error');
                slot.textContent = problem;
                slot.classList.toggle('is-shown', problem !== '');
                if (problem && !firstProblem) { firstProblem = block; }
            });

            if (firstProblem) {
                e.preventDefault();
                showNotification('Please check the highlighted reflection questions.', 'warning');
                firstProblem.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return false;
            }

            if (!confirm('Submit your evaluation? You can reopen it and resubmit while the evaluation is open.')) {
                e.preventDefault();
                return false;
            }

            const submitBtn = this.querySelector('.ds-btn-submit');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="bi bi-arrow-repeat pe-spin me-1" aria-hidden="true"></i> Submitting...';
            }
        });
    });
</script>
@endpush
