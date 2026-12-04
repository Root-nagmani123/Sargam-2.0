{{-- Expects: $group (GroupTypeMasterCourseMasterMap), $ecms (active EcmMaster rows), $limits (ecm_master_id => saved limit_value) --}}
@if ($ecms->isEmpty())
    <div class="alert alert-info mb-0">
        No active ECM found. Add or activate ECMs in ECM Master first.
    </div>
@else
    <form id="ecmLimitForm" action="{{ route('ecm.limit.update', ['group' => $group->pk]) }}" novalidate>
        @csrf
        @method('PUT')

        <p class="text-muted small mb-2">
            Limits for <strong>{{ $group->group_name }}</strong>
            @if ($group->courseGroup) in <strong>{{ $group->courseGroup->course_name }}</strong>@endif.
            Leave a box empty for no limit.
        </p>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width:5.5rem">S. No.</th>
                        <th>ECM Name</th>
                        <th style="width:14rem">Limit</th>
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
                                       value="{{ $limits[$ecm->id] ?? '' }}"
                                       placeholder="Enter limit">
                                <div class="invalid-feedback" data-error-for="limits.{{ $ecm->id }}"></div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="invalid-feedback d-block" data-error-for="limits"></div>

        <div class="d-flex justify-content-end mt-3">
            <button type="submit" class="btn btn-primary px-4" id="ecmLimitSubmit">Save Limits</button>
        </div>
    </form>
@endif
