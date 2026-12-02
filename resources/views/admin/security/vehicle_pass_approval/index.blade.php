@extends('admin.layouts.master')
@section('title', 'Requested Vehicle Pass')
@section('setup_content')
@php $vehTab = $activeTab ?? 'new'; @endphp
<div class="container-fluid">
    <x-breadcrum title="Requested Vehicle Pass"></x-breadcrum>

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

    <ul class="nav nav-pills gap-2 p-1 rounded-1 programme-status-tabs bg-white mb-2 flex-wrap" id="vehicleApprovalTabs" role="tablist" aria-label="Vehicle pass requests by stage">
        <li class="nav-item" role="presentation">
            <button type="button" class="nav-link rounded-1 px-3 py-2 fw-semibold programme-status-pill {{ $vehTab === 'new' ? 'active' : '' }}" id="veh-new-tab" data-bs-toggle="tab" data-bs-target="#veh-new-panel"
                    role="tab" data-tab-key="new" aria-selected="{{ $vehTab === 'new' ? 'true' : 'false' }}"
                    title="Passes waiting for your approve or reject action at this stage.">
                Pending — your action <span class="ms-1">({{ $newApplications->total() }})</span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button type="button" class="nav-link rounded-1 px-3 py-2 fw-semibold programme-status-pill {{ $vehTab === 'for_approval' ? 'active' : '' }}" id="veh-for-tab" data-bs-toggle="tab" data-bs-target="#veh-for-panel"
                    role="tab" data-tab-key="for_approval" aria-selected="{{ $vehTab === 'for_approval' ? 'true' : 'false' }}"
                    title="Only after Level 1 is approved. Waiting for final approval or view-only here.">
                Pending — other stage <span class="ms-1">({{ $processedApplications->total() }})</span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button type="button" class="nav-link rounded-1 px-3 py-2 fw-semibold programme-status-pill {{ $vehTab === 'issued' ? 'active' : '' }}" id="veh-issued-tab" data-bs-toggle="tab" data-bs-target="#veh-issued-panel"
                    role="tab" data-tab-key="issued" aria-selected="{{ $vehTab === 'issued' ? 'true' : 'false' }}"
                    title="Fully approved vehicle passes.">
                Approved <span class="ms-1">({{ $issuedApplications->total() }})</span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button type="button" class="nav-link rounded-1 px-3 py-2 fw-semibold programme-status-pill {{ $vehTab === 'rejected' ? 'active' : '' }}" id="veh-rejected-tab" data-bs-toggle="tab" data-bs-target="#veh-rejected-panel"
                    role="tab" data-tab-key="rejected" aria-selected="{{ $vehTab === 'rejected' ? 'true' : 'false' }}"
                    title="Applications rejected at any stage.">
                Rejected <span class="ms-1">({{ $rejectedApplications->total() }})</span>
            </button>
        </li>
    </ul>
    <p class="small text-muted mb-3 border-start border-3 border-primary ps-2">
        <strong>Pending — your action</strong> = you can approve or reject now at your level.
        <strong>Pending — other stage</strong> = Level 1 is already done; waiting for final approval or view-only here (plain Level 1 queue does not appear here).
        <strong>Approved</strong> and <strong>Rejected</strong> are final outcomes.
    </p>

    <div class="card border-0 shadow-sm rounded-2">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.security.vehicle_pass_approval.index') }}" id="vehicleFilterForm"
                  class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <input type="hidden" id="vehicleActiveTabInput" name="tab" value="{{ $vehTab }}">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="programme-dt-filters-label">Filters</span>
                    <div class="programme-dt-filter-select">
                        @php $wh = $wheeler ?? request('wheeler', 'tw'); @endphp
                        <select name="wheeler" id="wheeler" class="form-select" aria-label="Vehicle Type">
                            <option value="tw" {{ $wh === 'tw' ? 'selected' : '' }}>Two Wheeler</option>
                            <option value="fw" {{ $wh === 'fw' ? 'selected' : '' }}>Four Wheeler</option>
                            <option value="all" {{ $wh === 'all' ? 'selected' : '' }}>Both</option>
                        </select>
                    </div>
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
                    <a href="{{ route('admin.security.vehicle_pass_approval.index') }}" class="btn programme-dt-btn-reset">Reset Filters</a>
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
                                       placeholder="Search by Employee / Vehicle" aria-label="Search by Employee / Vehicle"
                                       value="{{ $search ?? request('search', '') }}">
                            </label>
                        </div>
                    </div>
                </div>
            </form>

            <div class="tab-content">
                @foreach([
                    'new' => ['veh-new-panel', $newApplications, null],
                    'for_approval' => ['veh-for-panel', $processedApplications, null],
                    'issued' => ['veh-issued-panel', $issuedApplications, 'No approved passes in this tab.'],
                    'rejected' => ['veh-rejected-panel', $rejectedApplications, 'No rejected records found.'],
                ] as $paneKey => [$paneId, $paneRows, $paneEmpty])
                    <div class="tab-pane {{ $vehTab === $paneKey ? 'show active' : '' }}" id="{{ $paneId }}" role="tabpanel"
                         style="{{ $vehTab === $paneKey ? 'display:block;' : 'display:none;' }}">
                        @if($paneEmpty && $paneRows->total() === 0)
                            <div class="ds-empty-state">
                                <i class="bi {{ $paneKey === 'issued' ? 'bi-patch-check' : 'bi-x-circle' }}" aria-hidden="true"></i>
                                <p class="mb-0">{{ $paneEmpty }}</p>
                            </div>
                        @else
                            @include('admin.security.vehicle_pass_approval._vehicle_pass_table', ['applications' => $paneRows])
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

<!-- Approve Modal -->
<div class="modal fade" id="approveModal" tabindex="-1" aria-labelledby="approveModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content ds-modal border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title" id="approveModalTitle">Approve Application</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="approveForm" method="POST">
                @csrf
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="approve_remarks" class="form-label">Remarks (Optional)</label>
                        <textarea class="form-control" id="approve_remarks" name="veh_approval_remarks" rows="3"></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="forward_status" class="form-label">Status</label>
                        <select class="form-select" id="forward_status" name="forward_status">
                            <option value="">Select Status (Optional)</option>
                            <option value="1">Forwarded</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn ds-btn-submit">Approve</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Reject Modal -->
<div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content ds-modal border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title" id="rejectModalTitle">Reject Application</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="rejectForm" method="POST">
                @csrf
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="reject_remarks" class="form-label">Rejection Reason <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="reject_remarks" name="veh_approval_remarks" rows="3" required></textarea>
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
(function () {
    var approveUrlTemplate = "{{ route('admin.security.vehicle_pass_approval.approve', ['id' => '__ID__']) }}";
    var rejectUrlTemplate = "{{ route('admin.security.vehicle_pass_approval.reject', ['id' => '__ID__']) }}";

    $(document).on('click', '.btn-veh-approve', function () {
        var encryptedId = this.getAttribute('data-encrypted-id');
        if (!encryptedId) return;
        var safeId = encodeURIComponent(encryptedId);
        var url = approveUrlTemplate.replace('__ID__', safeId);
        $('#approveForm').attr('action', url);
        $('#approveModal').modal('show');
    });

    $(document).on('click', '.btn-veh-reject', function () {
        var encryptedId = this.getAttribute('data-encrypted-id');
        if (!encryptedId) return;
        var safeId = encodeURIComponent(encryptedId);
        var url = rejectUrlTemplate.replace('__ID__', safeId);
        $('#rejectForm').attr('action', url);
        $('#rejectModal').modal('show');
    });

    $('#per_page, #wheeler').on('change', function () {
        document.getElementById('vehicleFilterForm').submit();
    });

    document.addEventListener('DOMContentLoaded', function () {
        try {
            var url = new URL(window.location.href);
            var tab = url.searchParams.get('tab');
            var validTabs = ['new', 'for_approval', 'issued', 'rejected'];
            if (tab === 'archive') { tab = 'issued'; }
            var tabKey = validTabs.indexOf(tab) !== -1 ? tab : 'new';
            var tabInput = document.getElementById('vehicleActiveTabInput');
            if (tabInput) tabInput.value = tabKey;

            var tabBtns = {
                new: document.getElementById('veh-new-tab'),
                for_approval: document.getElementById('veh-for-tab'),
                issued: document.getElementById('veh-issued-tab'),
                rejected: document.getElementById('veh-rejected-tab'),
            };
            var panels = {
                new: document.getElementById('veh-new-panel'),
                for_approval: document.getElementById('veh-for-panel'),
                issued: document.getElementById('veh-issued-panel'),
                rejected: document.getElementById('veh-rejected-panel'),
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

    document.querySelectorAll('#vehicleApprovalTabs .nav-link').forEach(function (btn) {
        btn.addEventListener('shown.bs.tab', function () {
            var tabKey = this.dataset.tabKey || 'new';
            var tabInput = document.getElementById('vehicleActiveTabInput');
            if (tabInput) tabInput.value = tabKey;
            var panels = {
                new: document.getElementById('veh-new-panel'),
                for_approval: document.getElementById('veh-for-panel'),
                issued: document.getElementById('veh-issued-panel'),
                rejected: document.getElementById('veh-rejected-panel'),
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
})();
</script>
@endpush
