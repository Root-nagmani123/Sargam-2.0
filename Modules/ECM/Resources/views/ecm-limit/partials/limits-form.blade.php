{{-- Expects: $groups (selected GroupTypeMasterCourseMasterMap rows, one group type),
     $ecms (objects: id, ecm_name, value = the limit all groups share or null for unlimited,
            mixed = the groups' saved limits differ).
     A mixed box left untouched is not sent, so each group keeps its own limit. --}}
@if ($ecms->isEmpty())
    <div class="alert alert-info mb-0">
        No active activity found for this group type. Add or activate activities of this group type in Activity Master first.
    </div>
@else
    <form id="ecmLimitForm" action="{{ route('ecm.limit.update') }}" novalidate>
        @csrf
        @method('PUT')
        @foreach ($groups as $group)
            <input type="hidden" name="groups[]" value="{{ $group->pk }}">
        @endforeach

        @php($groupLabel = fn ($g) => $g->group_name . ($g->courseGroup ? ' (' . $g->courseGroup->course_name . ')' : ''))
        <p class="text-muted small mb-2">
            Limits for
            @if ($groups->count() === 1)
                <strong>{{ $groupLabel($groups->first()) }}</strong>.
            @else
                <strong>{{ $groups->count() }} groups</strong>:
                <span class="text-body">{{ $groups->map($groupLabel)->implode(', ') }}</span>.
                The limits you save apply to every selected group.
            @endif
            Leave a box empty for no limit.
        </p>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width:5.5rem">S. No.</th>
                        <th>Activity Name</th>
                        <th style="width:16rem">Limit</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($ecms as $ecm)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td><label for="limit_{{ $ecm->id }}" class="mb-0">{{ $ecm->ecm_name }}</label></td>
                            <td>
                                <input type="number" min="0" step="1" class="form-control"
                                       id="limit_{{ $ecm->id }}"
                                       name="limits[{{ $ecm->id }}]"
                                       value="{{ $ecm->value ?? '' }}"
                                       @if ($ecm->mixed)
                                           data-mixed="1" placeholder="Different limits – kept"
                                       @else
                                           placeholder="Unlimited"
                                       @endif>
                                @if ($ecm->mixed)
                                    <div class="form-text small js-mixed-note">
                                        The selected groups have different limits; left empty, each keeps its own.
                                        <a href="#" class="js-set-unlimited">Set unlimited</a>
                                    </div>
                                @endif
                                <div class="invalid-feedback" data-error-for="limits.{{ $ecm->id }}"></div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="invalid-feedback d-block" data-error-for="limits"></div>
        <div class="invalid-feedback d-block" data-error-for="groups"></div>

        <div class="d-flex justify-content-end mt-3">
            <button type="submit" class="btn btn-primary px-4" id="ecmLimitSubmit">Save Limits</button>
        </div>
    </form>
@endif
