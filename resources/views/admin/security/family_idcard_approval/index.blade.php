@extends('admin.layouts.master')
@section('title', 'Requested Family ID')
@section('setup_content')
@php
    $familyApprovalReturn = in_array(request('return'), ['approval2', 'approval3'], true) ? request('return') : null;
    $familyMembersQs = ['from' => 'family_approval'];
    if ($familyApprovalReturn) {
        $familyMembersQs['return'] = $familyApprovalReturn;
    }
    $familyMembersQueryString = '?' . http_build_query($familyMembersQs);
@endphp
@php $famTab = $activeTab ?? 'new'; @endphp
<div class="container-fluid">
    <x-breadcrum title="Requested Family ID"></x-breadcrum>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <ul class="nav nav-pills gap-2 p-1 rounded-1 programme-status-tabs bg-white mb-2 flex-wrap" id="familyApprovalTabs" role="tablist" aria-label="Family ID requests by stage">
        <li class="nav-item" role="presentation">
            <button type="button" class="nav-link rounded-1 px-3 py-2 fw-semibold programme-status-pill {{ $famTab === 'new' ? 'active' : '' }}" id="fam-new-tab" data-bs-toggle="tab" data-bs-target="#fam-new-panel"
                    role="tab" data-tab-key="new" aria-selected="{{ $famTab === 'new' ? 'true' : 'false' }}"
                    title="Applications waiting for your approve or reject action at this stage.">
                Pending — your action <span class="ms-1">({{ $newFamilyGroups->total() }})</span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button type="button" class="nav-link rounded-1 px-3 py-2 fw-semibold programme-status-pill {{ $famTab === 'for_approval' ? 'active' : '' }}" id="fam-for-tab" data-bs-toggle="tab" data-bs-target="#fam-for-panel"
                    role="tab" data-tab-key="for_approval" aria-selected="{{ $famTab === 'for_approval' ? 'true' : 'false' }}"
                    title="Shows only requests where Level 1 is already approved. Waiting for final approval, or view-only until the other officer acts.">
                Pending — other stage <span class="ms-1">({{ $processedFamilyGroups->total() }})</span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button type="button" class="nav-link rounded-1 px-3 py-2 fw-semibold programme-status-pill {{ $famTab === 'issued' ? 'active' : '' }}" id="fam-issued-tab" data-bs-toggle="tab" data-bs-target="#fam-issued-panel"
                    role="tab" data-tab-key="issued" aria-selected="{{ $famTab === 'issued' ? 'true' : 'false' }}"
                    title="Fully approved / issued family ID requests.">
                Approved <span class="ms-1">({{ $issuedFamilyGroups->total() }})</span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button type="button" class="nav-link rounded-1 px-3 py-2 fw-semibold programme-status-pill {{ $famTab === 'rejected' ? 'active' : '' }}" id="fam-rejected-tab" data-bs-toggle="tab" data-bs-target="#fam-rejected-panel"
                    role="tab" data-tab-key="rejected" aria-selected="{{ $famTab === 'rejected' ? 'true' : 'false' }}"
                    title="Applications rejected at any stage.">
                Rejected <span class="ms-1">({{ $rejectedFamilyGroups->total() }})</span>
            </button>
        </li>
    </ul>
    <p class="small text-muted mb-3 border-start border-3 border-primary ps-2">
        <strong>Pending — your action</strong> = you can approve or reject now at your level.
        <strong>Pending — other stage</strong> = Level 1 is already done; application is waiting for final approval or is read-only here (no plain Level 1 queue in this tab).
        <strong>Approved</strong> and <strong>Rejected</strong> are final outcomes.
    </p>

    <div class="card border-0 shadow-sm rounded-2">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.security.family_idcard_approval.index') }}" id="filterForm"
                  class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <input type="hidden" id="activeTabInput" name="tab" value="{{ $famTab }}">
                @if($familyApprovalReturn)
                    <input type="hidden" name="return" value="{{ $familyApprovalReturn }}">
                @endif
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="programme-dt-filters-label">Filters</span>
                    <label class="d-flex align-items-center gap-2 mb-0" for="date_from">
                        <span class="programme-dt-filters-label">From</span>
                        <input type="date" name="date_from" id="date_from" class="form-control"
                               value="{{ $dateFrom ?? request('date_from') }}">
                    </label>
                    <label class="d-flex align-items-center gap-2 mb-0" for="date_to">
                        <span class="programme-dt-filters-label">To</span>
                        <input type="date" name="date_to" id="date_to" class="form-control"
                               value="{{ $dateTo ?? request('date_to') }}">
                    </label>
                    <button type="submit" class="btn btn-primary rounded-1 d-inline-flex align-items-center gap-2">
                        <i class="bi bi-funnel" aria-hidden="true"></i>
                        <span>Apply</span>
                    </button>
                    <a href="{{ route('admin.security.family_idcard_approval.index', array_filter(['return' => $familyApprovalReturn])) }}" class="btn programme-dt-btn-reset">Reset Filters</a>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <div class="programme-dt-filter-select">
                        <select name="per_page" id="per_page" class="form-select" aria-label="Rows per page">
                            @foreach([10, 25, 50, 100] as $n)
                                <option value="{{ $n }}" {{ (int) request('per_page', 10) === $n ? 'selected' : '' }}>Show {{ $n }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="programme-dt-search">
                        <div class="dataTables_filter">
                            <label class="mb-0" for="search">
                                <input type="search" name="search" id="search" class="form-control"
                                       placeholder="Search by Submitted By / Employee ID" aria-label="Search by Submitted By / Employee ID"
                                       value="{{ $search ?? request('search', '') }}">
                            </label>
                        </div>
                    </div>
                </div>
            </form>

            <div class="tab-content">
                @foreach([
                    'new' => ['fam-new-panel', $newFamilyGroups, null],
                    'for_approval' => ['fam-for-panel', $processedFamilyGroups, null],
                    'issued' => ['fam-issued-panel', $issuedFamilyGroups, 'No approved records in this tab.'],
                    'rejected' => ['fam-rejected-panel', $rejectedFamilyGroups, 'No rejected records found.'],
                ] as $paneKey => [$paneId, $paneRows, $paneEmpty])
                    <div class="tab-pane {{ $famTab === $paneKey ? 'show active' : '' }}" id="{{ $paneId }}" role="tabpanel"
                         style="{{ $famTab === $paneKey ? 'display:block;' : 'display:none;' }}">
                        @if($paneEmpty && $paneRows->total() === 0)
                            <div class="ds-empty-state">
                                <i class="bi {{ $paneKey === 'issued' ? 'bi-patch-check' : 'bi-x-circle' }}" aria-hidden="true"></i>
                                <p class="mb-0">{{ $paneEmpty }}</p>
                            </div>
                        @else
                            @include('admin.security.family_idcard_approval._family_approval_table', ['groups' => $paneRows, 'familyMembersQueryString' => $familyMembersQueryString])
                            <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3">
                                <div class="programme-dt-pagination">{{ $paneRows->appends(array_merge(request()->query(), ['tab' => $paneKey]))->links('vendor.pagination.custom') }}</div>
                                @if($paneRows->total())
                                    <div class="ds-footer-count ms-lg-auto">Showing {{ $paneRows->firstItem() }}–{{ $paneRows->lastItem() }} of {{ number_format($paneRows->total()) }} entries</div>
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>

<!-- Reject Modal -->
<div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content ds-modal border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title" id="rejectModalTitle">Reject Family ID Card Application</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="rejectForm" method="POST">
                @csrf
                <div class="modal-body">
                    <p class="text-muted mb-2" id="rejectMemberInfo"></p>
                    <div class="mb-3">
                        <label for="reject_remarks" class="form-label">Rejection Reason <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="reject_remarks" name="approval_remarks" rows="3" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-danger rounded-1">Reject</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function openRejectModal(btn) {
    var encryptedId = btn.getAttribute('data-encrypted-id');
    var memberCount = btn.getAttribute('data-member-count') || 'all';
    var url = "{{ route('admin.security.family_idcard_approval.reject_group', ':id') }}".replace(':id', encryptedId);
    document.getElementById('rejectForm').action = url;
    document.getElementById('reject_remarks').value = '';
    document.getElementById('rejectMemberInfo').textContent = 'This will reject ' + memberCount + ' family member(s) in this application.';
    new bootstrap.Modal(document.getElementById('rejectModal')).show();
}

document.addEventListener('DOMContentLoaded', function () {
    var perPage = document.getElementById('per_page');
    if (perPage) {
        perPage.addEventListener('change', function () {
            document.getElementById('filterForm').submit();
        });
    }

    try {
        var url = new URL(window.location.href);
        var tab = url.searchParams.get('tab');
        var validTabs = ['new', 'for_approval', 'issued', 'rejected'];
        if (tab === 'archive') { tab = 'issued'; }
        var tabKey = validTabs.indexOf(tab) !== -1 ? tab : 'new';
        var tabInput = document.getElementById('activeTabInput');
        if (tabInput) tabInput.value = tabKey;

        var tabBtns = {
            new: document.getElementById('fam-new-tab'),
            for_approval: document.getElementById('fam-for-tab'),
            issued: document.getElementById('fam-issued-tab'),
            rejected: document.getElementById('fam-rejected-tab'),
        };
        var panels = {
            new: document.getElementById('fam-new-panel'),
            for_approval: document.getElementById('fam-for-panel'),
            issued: document.getElementById('fam-issued-panel'),
            rejected: document.getElementById('fam-rejected-panel'),
        };
        validTabs.forEach(function (key) {
            var isActive = key === tabKey;
            if (tabBtns[key]) {
                tabBtns[key].classList.toggle('active', isActive);
                tabBtns[key].setAttribute('aria-selected', isActive ? 'true' : 'false');
            }
            if (panels[key]) {
                panels[key].classList.toggle('show', isActive);
                panels[key].classList.toggle('active', isActive);
                panels[key].style.display = isActive ? 'block' : 'none';
            }
        });
    } catch (e) {}
});

document.querySelectorAll('#familyApprovalTabs .nav-link').forEach(function (btn) {
    btn.addEventListener('shown.bs.tab', function () {
        var tabKey = this.dataset.tabKey || 'new';
        var tabInput = document.getElementById('activeTabInput');
        if (tabInput) tabInput.value = tabKey;
        var panels = {
            new: document.getElementById('fam-new-panel'),
            for_approval: document.getElementById('fam-for-panel'),
            issued: document.getElementById('fam-issued-panel'),
            rejected: document.getElementById('fam-rejected-panel'),
        };
        ['new', 'for_approval', 'issued', 'rejected'].forEach(function (key) {
            if (panels[key]) {
                var isActive = key === tabKey;
                panels[key].style.display = isActive ? 'block' : 'none';
                panels[key].classList.toggle('show', isActive);
                panels[key].classList.toggle('active', isActive);
            }
        });
        try {
            var url = new URL(window.location.href);
            url.searchParams.set('tab', tabKey);
            window.history.replaceState({}, '', url.toString());
        } catch (e) {}
    });
});
</script>
@endpush
