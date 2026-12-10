{{-- Figma 05 / 09: venue, date and time, who runs the draw and the DN/ADN present. --}}
@php
    $venue  = old('venue', $board->stage1->venue ?? $board->venue);
    // From the published house meeting when there is one.
    $runAt  = old('run_at', $board->scheduledAt ?? \App\Services\ClubSociety\NominationService::now()->format('Y-m-d\TH:i'));
    $runPk  = old('run_by', $board->stage1->run_by_employee_pk ?? ($runBy->pk ?? null));
    $runTxt = $runPk ? ($board->employees[(int) $runPk] ?? ($runBy && (int) $runBy->pk === (int) $runPk ? \App\Services\ClubSociety\NominationService::fullName($runBy) : 'Employee #' . $runPk)) : null;
    $chosen = old('witness', $board->stage1->witness_employee_pk ?? null);
@endphp
<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}Title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form method="POST" action="{{ $action }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h2 class="modal-title h5" id="{{ $id }}Title">{{ $title }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label for="{{ $id }}Venue" class="form-label fw-semibold">Venue (house meeting) <span class="text-danger">*</span></label>
                        <input type="text" id="{{ $id }}Venue" name="venue" class="form-control" maxlength="255" required value="{{ $venue }}">
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="{{ $id }}At" class="form-label fw-semibold">Date &amp; Time <span class="text-danger">*</span></label>
                        <input type="datetime-local" id="{{ $id }}At" name="run_at" class="form-control" required value="{{ $runAt }}">
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="{{ $id }}RunBy" class="form-label fw-semibold">Run by (IT Technical Assistant) <span class="text-danger">*</span></label>
                        <select id="{{ $id }}RunBy" name="run_by" class="form-select nd-employee" required data-placeholder="Search an employee">
                            <option value=""></option>
                            @if ($runPk)
                                <option value="{{ $runPk }}" selected>{{ $runTxt }}</option>
                            @endif
                        </select>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="{{ $id }}Witness" class="form-label fw-semibold">In presence of (DN/ADN)@if ($board->rule->dn_must_attend) <span class="text-danger">*</span>@endif</label>
                        <select id="{{ $id }}Witness" name="witness" class="form-select" @if ($board->rule->dn_must_attend) required @endif>
                            <option value="">Choose the DN or ADN</option>
                            @foreach ($board->staff as $s)
                                <option value="{{ $s->pk }}" @selected((int) $chosen === $s->pk)>{{ $s->label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12">
                        <label for="{{ $id }}Remarks" class="form-label fw-semibold">Remarks</label>
                        <textarea id="{{ $id }}Remarks" name="remarks" class="form-control" rows="2" maxlength="500">{{ old('remarks') }}</textarea>
                    </div>
                </div>
                @if (! empty($posts))
                    <div class="table-responsive mt-3">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light"><tr><th scope="col">Post</th><th scope="col">Seats</th><th scope="col">Eligible</th><th scope="col">Rule applied</th></tr></thead>
                            <tbody>
                                @foreach ($posts as $p)
                                    <tr><td>{{ $p->title }}</td><td>{{ $p->seats }}</td><td>{{ $p->eligible }}</td><td>{{ $p->applied }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                <p class="nd-sub mt-3 mb-0"><i class="bi bi-lock" aria-hidden="true"></i> Once run, the shuffled order is locked and saved with a Run ID.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">{{ $button }}</button>
            </div>
        </form>
    </div>
</div>
