{{-- params: claims, actions? (view name rendered per row with $claim, shown only with showActions), empty? --}}
@php($fmt = \Modules\GuestTaClaim\Support\Format::class)
@php($showActions = ($showActions ?? false) && isset($actions))
@if ($claims->isEmpty())
    <div class="gtc-empty">{{ $empty ?? 'No claims here yet.' }}</div>
@else
    <div class="gtc-table-wrap">
        <table class="table gtc-table table-hover">
            <thead><tr>
                @if ($selectable ?? false)
                    <th class="text-center"><input type="checkbox" class="form-check-input" id="gtc-select-all-claims" aria-label="Select claims from one course on this page" aria-describedby="gtc-course-selection-message"></th>
                @endif
                <th>Claim no.</th><th>Guest faculty</th><th>Course</th><th>Period</th>
                <th class="text-end">Sessions</th><th class="text-end">Amount</th><th>Status</th><th>Last update</th>
                @if ($showActions)<th class="no-print"><span class="visually-hidden">Actions</span></th>@endif
            </tr></thead>
            <tbody>
            @foreach ($claims as $claim)
                <tr class="gtc-click" data-href="{{ route('guest-ta-claim.claims.show', $claim) }}">
                    @if ($selectable ?? false)
                        <td class="text-center">
                            @if ($claim->status->canGoOnTaBill())
                                <input type="checkbox" class="form-check-input gtc-claim-selector" name="claim_ids[]"
                                    value="{{ $claim->getKey() }}" data-course-id="{{ $claim->course_id }}"
                                    aria-label="Select claim {{ $claim->claim_no }}" aria-describedby="gtc-course-selection-message">
                            @endif
                        </td>
                    @endif
                    <td><a href="{{ route('guest-ta-claim.claims.show', $claim) }}" class="fw-semibold text-decoration-none">{{ $claim->claim_no }}</a></td>
                    <td>{{ $claim->faculty_name }}</td>
                    <td>{{ $claim->course_name }}</td>
                    <td class="text-nowrap">{{ $fmt::date($claim->period_from) }} to {{ $fmt::date($claim->period_to) }}</td>
                    <td class="text-end">{{ $claim->sessions_taken }}</td>
                    <td class="text-end">{{ $fmt::money($claim->amountPaidOrClaimed()) }}</td>
                    <td>@include('guesttaclaim::partials.status', ['status' => $claim->status])</td>
                    <td class="text-nowrap">{{ $fmt::dateTime($claim->updated_at) }}</td>
                    @if ($showActions)
                        <td class="no-print text-end text-nowrap">@include($actions, ['claim' => $claim])</td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @if (method_exists($claims, 'links'))
        <div class="mt-3 no-print">{{ $claims->links('pagination::bootstrap-5') }}</div>
    @endif
@endif

@if (($selectable ?? false) && ! $claims->isEmpty())
    <div id="gtc-course-selection-message" class="small text-danger mt-2" role="status" aria-live="polite"></div>
    <script>
        (function () {
            var selectAll = document.getElementById('gtc-select-all-claims');
            var selectors = Array.prototype.slice.call(document.querySelectorAll('.gtc-claim-selector'));
            var message = document.getElementById('gtc-course-selection-message');

            function selectedCourseId() {
                var selected = selectors.find(function (selector) {
                    return selector.checked;
                });

                return selected ? selected.dataset.courseId : null;
            }

            function syncSelectAll() {
                var courseId = selectedCourseId();
                var eligible = courseId
                    ? selectors.filter(function (selector) {
                        return selector.dataset.courseId === courseId;
                    })
                    : selectors;
                var selectedCount = selectors.filter(function (selector) {
                    return selector.checked;
                }).length;
                var eligibleSelectedCount = eligible.filter(function (selector) {
                    return selector.checked;
                }).length;

                selectors.forEach(function (selector) {
                    selector.disabled = Boolean(courseId && selector.dataset.courseId !== courseId);
                });
                selectAll.checked = eligible.length > 0 && eligibleSelectedCount === eligible.length;
                selectAll.indeterminate = eligibleSelectedCount > 0 && eligibleSelectedCount < eligible.length;
                if (! selectedCount) {
                    message.textContent = '';
                }
            }

            selectAll.addEventListener('change', function () {
                var courseId = selectedCourseId() || (selectors[0] && selectors[0].dataset.courseId);
                selectors.forEach(function (selector) {
                    if (selector.dataset.courseId === courseId) {
                        selector.checked = selectAll.checked;
                    }
                });
                if (selectAll.checked && selectors.some(function (selector) {
                    return selector.dataset.courseId !== courseId;
                })) {
                    message.textContent = 'Only claims from one course can be included in a TA Bill.';
                }
                syncSelectAll();
            });
            selectors.forEach(function (selector) {
                selector.addEventListener('change', function () {
                    var courseId = selectedCourseId();
                    var hasOtherCourseSelected = selectors.some(function (item) {
                        return item.checked && item.dataset.courseId !== courseId;
                    });
                    message.textContent = hasOtherCourseSelected
                        ? 'Only claims from one course can be included in a TA Bill.'
                        : '';
                    syncSelectAll();
                });
            });
        }());
    </script>
@endif
